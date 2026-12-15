<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LdapRecord\Models\ActiveDirectory\Computer;

/**
 * Cruza los equipos del Active Directory de un dominio contra el inventario.
 *
 * El cruce es por DOMINIO, no por GLPI: el AD de verfrut.cl se compara con
 * los equipos cuyo agente informa verfrut.cl, estén en el GLPI que estén
 * (InventarioUnificado). Así un equipo no cambia de estado por migrarse de
 * glpi.verfrut.cl a Helpdesk, y uno de unifrutti.com registrado en el GLPI
 * equivocado cae solo en el cruce que le toca.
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

    private function claveAd(): string { return "cruce_ad_{$this->dominio->clave}"; }

    /** Papelera de un GLPI: es la misma para los dos cruces. */
    private static function clavePapelera(FuenteGlpi $f): string { return "cruce_papelera_{$f->clave}"; }

    /** Vacía la caché del AD de este dominio y la de los GLPI (botón "Actualizar"). */
    public function olvidarCache(): void
    {
        Cache::forget($this->claveAd());
        foreach (FuenteGlpi::todas() as $f) Cache::forget(self::clavePapelera($f));
        InventarioUnificado::olvidar();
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
        // $mapaGlpi: los equipos de ESTE dominio (de ahí salen los huérfanos).
        // $todosGlpi: todos, para saber si un equipo del AD está inventariado
        // aunque su agente informe otro dominio.
        [$mapaGlpi, $todosGlpi] = $this->traerMapasGlpi();
        $papelera  = $this->traerPapeleraGlpi();

        $ahora = now();
        $vistos = [];   // nombres normalizados encontrados en AD (para huérfanos GLPI)

        $equipos = $equiposAd->map(function (array $eq) use ($mapaGlpi, $todosGlpi, $papelera, $ahora, &$vistos) {
            $clave         = $eq['clave'];
            $vistos[$clave] = true;

            $glpi        = $mapaGlpi->get($clave) ?? $todosGlpi->get($clave);
            $enGlpi      = $glpi !== null;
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
                'glpi_fuente'     => $glpi['fuente'] ?? null,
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
                    'glpi_fuente'     => $g['fuente'],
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

    /**
     * Equipos del inventario por nombre normalizado: [los de este dominio, todos].
     *
     * Son de este dominio los que su agente informa con él y, si no informa
     * uno configurado, los que vienen de su GLPI (ver InventarioUnificado).
     * Incluye a los del usuario excluido: así salen como «No usa el dominio»
     * en vez de quedar como huérfanos.
     *
     * @return array{0: Collection, 1: Collection}
     */
    private function traerMapasGlpi(): array
    {
        $propios = collect();
        $todos   = collect();

        // Con un GLPI caído el cruce mentiría: sus equipos saldrían como
        // «falta en GLPI». Mejor avisar que mostrar eso.
        $inv = app(InventarioUnificado::class);
        if ($errores = $inv->errores()) {
            throw new \RuntimeException('No se pudo leer ' . implode(', ', array_keys($errores)) . ': ' . implode('; ', $errores));
        }

        foreach ($inv->todos(conExcluidos: true) as $e) {
            $clave = $this->normalizar($e->nombre_equipo);
            if ($clave === '') continue;

            $item = [
                'id'           => $e->id,
                'fuente'       => $e->fuente,
                'name'         => $e->nombre_equipo,
                'so'           => $e->sistema_operativo ?: null,
                'last_contact' => $e->last_contact ? Carbon::parse($e->last_contact) : null,
                'sin_dominio'  => $this->motivoSinDominio($e),
            ];

            $this->ponerMasReciente($todos, $clave, $item);
            if ($e->dominio_permiso === $this->dominio->clave) {
                $this->ponerMasReciente($propios, $clave, $item);
            }
        }

        return [$propios, $todos];
    }

    /** Si un nombre aparece más de una vez, se queda el reporte más reciente. */
    private function ponerMasReciente(Collection $mapa, string $clave, array $item): void
    {
        $prev = $mapa->get($clave);
        if ($prev && $prev['last_contact'] && $item['last_contact'] && $prev['last_contact']->gte($item['last_contact'])) {
            return;
        }
        if ($prev && $prev['last_contact'] && !$item['last_contact']) return;

        $mapa->put($clave, $item);
    }

    /**
     * Por qué un equipo del inventario nunca va a tener cuenta en el AD de este
     * dominio, o null si debería tenerla. Solo se usa con los que no cruzan:
     * en vez de quedar como «En GLPI sin AD» pasan a «No usa el dominio».
     */
    private function motivoSinDominio(object $e): ?string
    {
        // Equipos de etiquetado (usuario «etiquetas» y variantes): funcionan
        // como un PLC, sin red, y no se unen al dominio.
        if ($e->excluido
            || str_contains(strtolower((string) $e->usuario_login), 'etiqueta')
            || str_contains(strtolower((string) $e->usuario_alternativo), 'etiqueta')) {
            return 'Equipo de etiquetado, sin red';
        }

        // Solo Windows se une al dominio: macOS y Linux no.
        $so = strtolower((string) $e->sistema_operativo);
        if ($so !== '' && !str_contains($so, 'windows') && $so !== 'microsoft') {
            return str_contains($so, 'macos') ? 'macOS, sin dominio' : 'Linux, sin dominio';
        }

        if ($e->dominio === $this->dominio->clave) return null;

        // Unido a otro dominio (los VFTSPE son de grupoverfrut.local): no
        // aparecerá nunca en este AD. «local», «DW2019»… no son dominios.
        $propio = strtolower($this->dominio->dominio());
        $otro   = strtolower((string) $e->dominio_nombre);
        if (str_contains($otro, '.') && $otro !== $propio) {
            return 'Unido a ' . $e->dominio_nombre;
        }
        if (str_starts_with(strtoupper((string) $e->nombre_equipo), 'VFTSPE')) {
            return 'Unido a grupoverfrut.local';
        }

        return null;
    }

    /**
     * Equipos en la papelera de los GLPI («eliminados», is_deleted = 1), por
     * nombre normalizado, con la fecha en que se borraron (date_mod: borrar es
     * la última modificación). Si un nombre se borró varias veces, la más
     * reciente. Solo cuenta para los equipos que no están vivos en ningún GLPI
     * (eso lo decide analizar()): al migrar, el registro viejo va a la papelera
     * y el equipo sigue vivo en Helpdesk.
     *
     * @return Collection<string,array{id:int,eliminado_at:?Carbon}>
     */
    private function traerPapeleraGlpi(): Collection
    {
        $papelera = collect();

        foreach (FuenteGlpi::todas() as $f) {
            try {
                $filas = Cache::remember(self::clavePapelera($f), self::CACHE_TTL, fn() =>
                    DB::connection($f->conexion())->table('glpi_computers')
                        ->where('is_deleted', 1)->where('is_template', 0)
                        ->orderBy('date_mod')->get(['id', 'name', 'date_mod'])
                        ->map(fn($x) => (array) $x)->all());
            } catch (\Throwable $e) {
                report($e);
                continue;   // sin la papelera de un GLPI, el cruce se muestra igual
            }

            foreach ($filas as $x) {
                $clave = $this->normalizar($x['name']);
                if ($clave === '') continue;
                $fecha = $x['date_mod'] ? Carbon::parse($x['date_mod']) : null;
                $prev  = $papelera->get($clave);
                if ($prev && $prev['eliminado_at'] && $fecha && $prev['eliminado_at']->gte($fecha)) continue;
                $papelera->put($clave, ['id' => $x['id'], 'eliminado_at' => $fecha]);
            }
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
