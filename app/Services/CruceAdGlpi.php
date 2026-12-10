<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LdapRecord\Models\ActiveDirectory\Computer;

/**
 * Cruza los equipos del Active Directory de un dominio contra el inventario
 * de su GLPI. Ambas conexiones salen del DominioInventario, así que el mismo
 * servicio sirve a Verfrut y a Unifrutti.
 *
 * El AD es la lista maestra: se recorren TODOS sus equipos y a cada uno se le
 * asigna un estado según si está inventariado, si el agente reporta y hace
 * cuánto que la máquina no se conecta al dominio.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  Detalles de AD que hay que respetar o el resultado miente:
 *
 *  1. Para "última conexión" se usa `lastLogonTimestamp`, NO `lastLogon`:
 *     lastLogon no se replica entre controladores. lastLogonTimestamp sí, pero
 *     tiene un desfase de hasta ~14 días por diseño. Para un umbral de 90 días
 *     eso es irrelevante.
 *
 *  2. `lastLogonTimestamp` viene como FILETIME de Windows (100 ns desde 1601).
 *     Valores 0 o 0x7FFFFFFFFFFFFFFF significan "nunca".
 * ─────────────────────────────────────────────────────────────────────────────
 */
class CruceAdGlpi
{
    private const CACHE_TTL = 300; // segundos

    /** Bandera de userAccountControl: cuenta deshabilitada. */
    private const UAC_DESHABILITADA = 0x0002;

    private int $diasBaja;
    private int $diasAgente;

    public function __construct(private DominioInventario $dominio)
    {
        $this->diasBaja   = (int) (Configuracion::get('cruce_dias_baja', 90)   ?: 90);
        $this->diasAgente = (int) (Configuracion::get('cruce_dias_agente', 90) ?: 90);
    }

    public function diasBaja(): int   { return $this->diasBaja; }
    public function diasAgente(): int { return $this->diasAgente; }

    /* ── Caché, separada por dominio ─────────────────────────────────────── */
    //
    // Las claves llevan el dominio: si fueran fijas, entrar al cruce de un
    // dominio serviría los equipos del otro desde la caché.

    private function claveAd(): string       { return "cruce_ad_{$this->dominio->clave}"; }
    private function claveGlpi(): string     { return "cruce_glpi_{$this->dominio->clave}"; }
    private function clavePapelera(): string { return "cruce_glpi_papelera_{$this->dominio->clave}"; }

    /** Vacía la caché de ambos lados para este dominio (botón "Actualizar"). */
    public function olvidarCache(): void
    {
        Cache::forget($this->claveAd());
        Cache::forget($this->claveGlpi());
        Cache::forget($this->clavePapelera());
    }

    /**
     * Ejecuta el cruce completo.
     *
     * La tabla que devuelve son los equipos del AD MÁS los huérfanos: los que
     * están inventariados en GLPI y ya no tienen cuenta de dominio, con estado
     * `huerfano_glpi` (o `sin_dominio`, si nunca podrían unirse a este AD: ver
     * motivoSinDominio()). Por eso `resumen['total']` (el AD) y `resumen['filas']`
     * (lo que se ve en pantalla) no son el mismo número.
     *
     * @return array{
     *   equipos: Collection,
     *   resumen: array,
     *   generado: Carbon
     * }
     */
    public function analizar(): array
    {
        $equiposAd = Cache::remember($this->claveAd(), self::CACHE_TTL, fn() => $this->traerEquiposAd());
        $mapaGlpi  = Cache::remember($this->claveGlpi(), self::CACHE_TTL, fn() => $this->traerMapaGlpi());
        $papelera  = Cache::remember($this->clavePapelera(), self::CACHE_TTL, fn() => $this->traerPapeleraGlpi());

        $ahora = now();
        $vistos = [];   // nombres normalizados encontrados en AD (para huérfanos GLPI)

        $equipos = $equiposAd->map(function (array $eq) use ($mapaGlpi, $papelera, $ahora, &$vistos) {
            $clave         = $eq['clave'];
            $vistos[$clave] = true;

            $enGlpi      = $mapaGlpi->has($clave);
            $glpi        = $enGlpi ? $mapaGlpi->get($clave) : null;
            $ultimoLogin = $eq['ultimo_login'];      // Carbon|null
            $lastContact = $glpi['last_contact'] ?? null; // Carbon|null
            // Solo cuenta si no hay otro registro vivo con el mismo nombre (un
            // equipo reinventariado deja el viejo en la papelera).
            $eliminadoGlpi = !$enGlpi ? ($papelera->get($clave)['eliminado_at'] ?? null) : null;

            $diasSinLogin   = $ultimoLogin ? (int) floor($ultimoLogin->diffInDays($ahora)) : null;
            $diasSinReporte = $lastContact ? (int) floor($lastContact->diffInDays($ahora)) : null;

            $estado = $this->clasificar($eq['deshabilitada'], $diasSinLogin, $enGlpi, $diasSinReporte, $ultimoLogin, $eliminadoGlpi);

            return [
                'nombre'          => $eq['nombre'],
                'ou'              => $eq['ou'],
                'so'              => $eq['so'],
                'deshabilitada'   => $eq['deshabilitada'],
                'ultimo_login'    => $ultimoLogin,
                'dias_sin_login'  => $diasSinLogin,
                'en_glpi'         => $enGlpi,
                'glpi_id'         => $glpi['id'] ?? null,
                'glpi_nombre'     => $glpi['name'] ?? null,
                'last_contact'    => $lastContact,
                'dias_sin_reporte'=> $diasSinReporte,
                'eliminado_glpi'  => $eliminadoGlpi,
                'sin_dominio'     => null,
                'estado'          => $estado,
            ];
        });

        // Se miden antes de sumar los huérfanos: son propiedades del lado AD.
        $totalAd  = $equiposAd->count();
        $enGlpiAd = $equipos->where('en_glpi', true)->count();

        // Huérfanos: están en el inventario de GLPI pero ya no tienen cuenta en
        // el AD. Entran como filas más a la tabla —con las columnas del lado AD
        // vacías, porque ese lado no existe— para que se puedan filtrar y abrir.
        $huerfanos = $mapaGlpi
            ->reject(fn($v, $clave) => isset($vistos[$clave]))
            ->map(function (array $g) use ($ahora) {
                $lastContact    = $g['last_contact'];
                $diasSinReporte = $lastContact ? (int) floor($lastContact->diffInDays($ahora)) : null;

                return [
                    'nombre'          => $g['name'],
                    'ou'              => null,
                    'so'              => $g['so'],
                    'deshabilitada'   => false,
                    'ultimo_login'    => null,
                    'dias_sin_login'  => null,
                    'en_glpi'         => true,
                    'glpi_id'         => $g['id'],
                    'glpi_nombre'     => $g['name'],
                    'last_contact'    => $lastContact,
                    'dias_sin_reporte'=> $diasSinReporte,
                    'eliminado_glpi'  => null,
                    // Los que nunca van a estar en el AD (etiquetado, macOS,
                    // Linux, otro dominio) no son pendientes: van aparte.
                    'sin_dominio'     => $g['sin_dominio'] ?? null,
                    'estado'          => ($g['sin_dominio'] ?? null) ? 'sin_dominio' : 'huerfano_glpi',
                ];
            })
            ->values();

        $equipos = $equipos->concat($huerfanos)->sortBy([
            // Primero lo que urge revisar; dentro de cada estado, lo más viejo arriba
            fn($a, $b) => $this->pesoEstado($a['estado']) <=> $this->pesoEstado($b['estado']),
            fn($a, $b) => ($b['dias_sin_login'] ?? -1) <=> ($a['dias_sin_login'] ?? -1),
        ])->values();

        $resumen = [
            // `total` es el AD, la lista maestra; `filas` incluye a los huérfanos,
            // que no salen de ahí. La tabla muestra `filas`.
            'total'          => $totalAd,
            'filas'          => $equipos->count(),
            'ok'             => $equipos->where('estado', 'ok')->count(),
            'falta_agente'   => $equipos->where('estado', 'falta_agente')->count(),
            'agente_mudo'    => $equipos->where('estado', 'agente_mudo')->count(),
            'posible_baja'   => $equipos->where('estado', 'posible_baja')->count(),
            'deshabilitado'  => $equipos->where('estado', 'deshabilitado')->count(),
            'eliminado_glpi' => $equipos->where('estado', 'eliminado_glpi')->count(),
            'huerfano_glpi'  => $huerfanos->where('estado', 'huerfano_glpi')->count(),
            'sin_dominio'    => $huerfanos->where('estado', 'sin_dominio')->count(),
            'en_glpi'        => $enGlpiAd,
            'total_glpi'     => $mapaGlpi->count(),
        ];

        return [
            'equipos'  => $equipos,
            'resumen'  => $resumen,
            'generado' => now(),
        ];
    }

    /**
     * Último logon en el AD y si la cuenta está deshabilitada, por nombre de
     * equipo normalizado (ver claveDe()). Lo usa el listado de equipos, y
     * comparte caché con el cruce: entrar a uno deja listo al otro.
     *
     * El fallo también se cachea, un minuto: con el AD caído, el listado
     * esperaría el timeout de LDAP en cada página.
     *
     * @return Collection<string,array{ultimo_login:?Carbon,deshabilitada:bool}>
     */
    public function logonsAd(): Collection
    {
        $claveError = "cruce_ad_error_{$this->dominio->clave}";
        if ($error = Cache::get($claveError)) {
            throw new \RuntimeException($error);
        }

        try {
            $equipos = Cache::remember($this->claveAd(), self::CACHE_TTL, fn() => $this->traerEquiposAd());
        } catch (\Throwable $e) {
            Cache::put($claveError, $e->getMessage(), 60);
            throw $e;
        }

        // Si un nombre se repite en el AD, gana el logon más reciente.
        return $equipos
            ->sortBy(fn($e) => $e['ultimo_login']?->timestamp ?? 0)
            ->keyBy('clave')
            ->map(fn($e) => ['ultimo_login' => $e['ultimo_login'], 'deshabilitada' => $e['deshabilitada']]);
    }

    /** Clave con la que se busca un nombre de equipo en logonsAd(). */
    public function claveDe(mixed $nombre): string
    {
        return $this->normalizar($nombre);
    }

    /* ── Clasificación ───────────────────────────────────────────────────── */

    private function clasificar(bool $deshabilitada, ?int $diasSinLogin, bool $enGlpi, ?int $diasSinReporte,
                                ?Carbon $ultimoLogin = null, ?Carbon $eliminadoGlpi = null): string
    {
        // Dado de baja en GLPI (está en su papelera) y todavía en el AD: lo
        // único pendiente es borrar la cuenta del dominio. Salvo que haya
        // iniciado sesión DESPUÉS de que se borrara de GLPI: entonces la
        // máquina sigue en uso y se clasifica como cualquier otra.
        if ($eliminadoGlpi && !($ultimoLogin && !$deshabilitada && $ultimoLogin->gt($eliminadoGlpi)
                                && $diasSinLogin !== null && $diasSinLogin <= $this->diasBaja)) {
            return 'eliminado_glpi';
        }

        // El orden es la prioridad del mensaje que se le muestra al técnico.
        if ($deshabilitada) {
            return 'deshabilitado';
        }
        if ($diasSinLogin === null || $diasSinLogin > $this->diasBaja) {
            return 'posible_baja';
        }
        if (!$enGlpi) {
            return 'falta_agente';
        }
        if ($diasSinReporte === null || $diasSinReporte > $this->diasAgente) {
            return 'agente_mudo';
        }
        return 'ok';
    }

    private function pesoEstado(string $estado): int
    {
        return match ($estado) {
            'posible_baja'  => 0,
            'huerfano_glpi' => 1,
            'falta_agente'  => 2,
            'agente_mudo'   => 3,
            'deshabilitado' => 4,
            'eliminado_glpi'=> 5,
            'ok'            => 6,
            'sin_dominio'   => 7,
            default         => 9,
        };
    }

    /* ── Lado AD ─────────────────────────────────────────────────────────── */

    private function traerEquiposAd(): Collection
    {
        // El dominio de Verfrut usa la conexión LDAP por defecto, que se pide
        // sin ::on(); los demás declaran la suya.
        $conexion = $this->dominio->ad();
        $consulta = $conexion ? Computer::on($conexion) : Computer::query();

        $computers = $consulta
            ->select([
                'cn', 'dnshostname', 'operatingsystem',
                'lastlogontimestamp', 'pwdlastset',
                'useraccountcontrol', 'distinguishedname',
            ])
            ->get();

        return collect($computers)->map(function ($c) {
            $nombre = $c->getFirstAttribute('cn')
                   ?? $c->getFirstAttribute('name')
                   ?? $c->getFirstAttribute('dnshostname')
                   ?? '';

            $uac = (int) $c->getFirstAttribute('useraccountcontrol');
            $dn  = (string) $c->getFirstAttribute('distinguishedname');

            return [
                'nombre'        => $nombre,
                'clave'         => $this->normalizar($nombre),
                'ou'            => $this->ouDesdeDn($dn),
                'so'            => $c->getFirstAttribute('operatingsystem') ?: null,
                'deshabilitada' => (bool) ($uac & self::UAC_DESHABILITADA),
                'ultimo_login'  => $this->filetimeACarbon($c->getFirstAttribute('lastlogontimestamp')),
            ];
        })->filter(fn($e) => $e['clave'] !== '')->values();
    }

    /* ── Lado GLPI ───────────────────────────────────────────────────────── */

    private function traerMapaGlpi(): Collection
    {
        $filas = DB::connection($this->dominio->glpi())
            ->table('glpi_computers as c')
            ->leftJoin('glpi_agents as a', function ($j) {
                $j->on('a.items_id', '=', 'c.id')->where('a.itemtype', 'Computer');
            })
            ->leftJoin('glpi_items_operatingsystems as ios', function ($j) {
                $j->on('ios.items_id', '=', 'c.id')
                  ->where('ios.itemtype', 'Computer')
                  ->where('ios.is_deleted', 0);
            })
            ->leftJoin('glpi_operatingsystems as os', 'os.id', '=', 'ios.operatingsystems_id')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->where('c.is_deleted', 0)
            ->where('c.is_template', 0)
            ->groupBy('c.id', 'c.name', 'os.name', 'u.name', 'c.contact')
            ->select('c.id', 'c.name', 'os.name as so', 'u.name as usuario', 'c.contact',
                DB::raw('MAX(a.last_contact) as last_contact'),
                // Un equipo puede tener varios dominios registrados.
                DB::raw("(SELECT GROUP_CONCAT(DISTINCT d.name SEPARATOR ',')
                            FROM glpi_domains_items di
                            JOIN glpi_domains d ON d.id = di.domains_id
                           WHERE di.items_id = c.id AND di.itemtype = 'Computer' AND di.is_deleted = 0) as dominios"))
            ->get();

        $mapa = collect();

        foreach ($filas as $f) {
            $clave = $this->normalizar($f->name);
            if ($clave === '') continue;

            $lastContact = $f->last_contact ? Carbon::parse($f->last_contact) : null;

            // Si un nombre aparece más de una vez, se queda el reporte más reciente
            if ($mapa->has($clave)) {
                $prev = $mapa->get($clave);
                if ($prev['last_contact'] && $lastContact && $prev['last_contact']->gte($lastContact)) {
                    continue;
                }
            }

            $mapa->put($clave, [
                'id'           => $f->id,
                'name'         => $f->name,
                'so'           => $f->so ?: null,
                'last_contact' => $lastContact,
                'sin_dominio'  => $this->motivoSinDominio($f),
            ]);
        }

        return $mapa;
    }

    /**
     * Por qué un equipo de GLPI nunca va a tener cuenta en el AD de este
     * dominio, o null si debería tenerla. Solo se usa con los que no cruzan:
     * en vez de quedar como «En GLPI sin AD» pasan a «No usa el dominio».
     */
    private function motivoSinDominio(object $f): ?string
    {
        // Equipos de etiquetado (usuario «etiquetas» y variantes): funcionan
        // como un PLC, sin red, y no se unen al dominio.
        if (str_contains(strtolower((string) $f->usuario), 'etiqueta')
            || str_contains(strtolower((string) $f->contact), 'etiqueta')) {
            return 'Equipo de etiquetado, sin red';
        }

        // Solo Windows se une al dominio: macOS y Linux no.
        $so = strtolower((string) $f->so);
        if ($so !== '' && !str_contains($so, 'windows') && $so !== 'microsoft') {
            return str_contains($so, 'macos') ? 'macOS, sin dominio' : 'Linux, sin dominio';
        }

        // Unido a otro dominio (los VFTSPE son de grupoverfrut.local): no
        // aparecerá nunca en este AD.
        $propio   = strtolower($this->dominio->dominio());
        $dominios = collect(explode(',', strtolower((string) $f->dominios)))
            ->map(fn($d) => trim($d))
            ->filter(fn($d) => str_contains($d, '.'));   // «local», «DW2019»… no son dominios
        if ($dominios->isNotEmpty() && !$dominios->contains($propio)) {
            return 'Unido a ' . $dominios->first();
        }
        if (str_starts_with(strtoupper((string) $f->name), 'VFTSPE')) {
            return 'Unido a grupoverfrut.local';
        }

        return null;
    }

    /**
     * Equipos en la papelera de GLPI («eliminados», is_deleted = 1), por nombre
     * normalizado, con la fecha en que se borraron (date_mod: borrar es la
     * última modificación). Si un nombre se borró varias veces, la más reciente.
     *
     * @return Collection<string,array{id:int,eliminado_at:?Carbon}>
     */
    private function traerPapeleraGlpi(): Collection
    {
        $filas = DB::connection($this->dominio->glpi())
            ->table('glpi_computers')
            ->where('is_deleted', 1)
            ->where('is_template', 0)
            ->orderBy('date_mod')
            ->get(['id', 'name', 'date_mod']);

        $papelera = collect();
        foreach ($filas as $f) {
            $clave = $this->normalizar($f->name);
            if ($clave === '') continue;
            $papelera->put($clave, [
                'id'           => $f->id,
                'eliminado_at' => $f->date_mod ? Carbon::parse($f->date_mod) : null,
            ]);
        }

        return $papelera;
    }

    /* ── Utilidades ──────────────────────────────────────────────────────── */

    /** Nombre comparable: mayúsculas, sin `$` final, sin sufijo de dominio. */
    private function normalizar(mixed $nombre): string
    {
        $n = strtoupper(trim((string) $nombre));
        $n = rtrim($n, '$');
        $n = explode('.', $n)[0];   // por si viniera un FQDN
        return trim($n);
    }

    /** OU inmediata (y su ruta) a partir del distinguishedName. */
    private function ouDesdeDn(string $dn): ?string
    {
        if ($dn === '') return null;

        preg_match_all('/OU=([^,]+)/i', $dn, $m);
        if (empty($m[1])) return null;

        // De más específica a más general, unidas con " / "
        return collect($m[1])
            ->map(fn($ou) => trim(str_replace('\\,', ',', $ou)))
            ->join(' / ');
    }

    /** FILETIME de Windows → Carbon, o null si es "nunca". */
    private function filetimeACarbon(mixed $ft): ?Carbon
    {
        $ft = (int) $ft;
        if ($ft <= 0 || $ft === 9223372036854775807) return null;

        $unix = intdiv($ft, 10_000_000) - 11_644_473_600;
        if ($unix <= 0) return null;

        return Carbon::createFromTimestamp($unix);
    }
}
