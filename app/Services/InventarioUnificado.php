<?php

namespace App\Services;

use App\Models\InventarioExcepcion;
use App\Models\MigracionGlpiEquipo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El inventario de equipos, uno solo, armado desde todos los GLPI.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  Cómo se arma:
 *
 *  1. Cada GLPI se lee entero una vez (crudo()) y se cachea 5 minutos. Son
 *     unos cientos de equipos: traerlos todos y filtrar en PHP es más simple
 *     y más rápido que paginar en SQL contra dos servidores distintos.
 *  2. Se juntan con el principal primero. Un equipo de otro GLPI que ya está
 *     en el principal (mismo serial o UUID) es uno MIGRADO: no se muestra dos
 *     veces. Los que todavía no llegan llevan `por_migrar`.
 *  3. El dominio de cada equipo sale del que informa su agente
 *     (glpi_domains_items), no del GLPI en que esté: al migrarse sigue siendo
 *     de verfrut.cl. Con él se elige el antivirus que se le exige, las
 *     excepciones que lo cubren y quién lo puede ver.
 *
 *  El listado, el panel, el cruce con el AD, la portada y la migración leen
 *  todos de acá: un solo criterio para «sin antivirus», «sin usuario», etc.
 * ─────────────────────────────────────────────────────────────────────────────
 */
class InventarioUnificado
{
    private const CACHE_TTL       = 300;
    private const CACHE_TTL_ERROR = 60;

    /** Seriales que los fabricantes dejan de relleno: no sirven para cruzar. */
    private const SERIALES_BASURA = [
        '', '0', 'NONE', 'N/A', 'NA', 'DEFAULT STRING', 'TO BE FILLED BY O.E.M.',
        'SYSTEM SERIAL NUMBER', '123456789', '0123456789', 'CHASSIS SERIAL NUMBER',
        'GENERIC', '00000000', 'AGREGADO MANUAL', 'VOSTRO', 'INTEL NUC',
    ];

    /** UUID de relleno que comparten muchas placas madre. */
    private const UUID_BASURA = [
        '', '00000000-0000-0000-0000-000000000000', 'FFFFFFFF-FFFF-FFFF-FFFF-FFFFFFFFFFFF',
        '03000200-0400-0500-0006-000700080009',
    ];

    /** Filtro de dominio para los equipos sin un dominio configurado. */
    public const SIN_DOMINIO = 'sin';

    /** @var array<string,string> GLPI → mensaje, de los que no se pudieron leer */
    private array $errores = [];

    /** @var array<string,array<int,int>> fuente → [id en ese GLPI => id en el principal] */
    private array $migrados = [];

    private ?Collection $filas = null;
    private ?Collection $filasConExcluidos = null;

    /* ── Caché ───────────────────────────────────────────────────────────── */

    private static function claveCache(FuenteGlpi $f): string { return "inv_glpi_{$f->clave}"; }

    /** Vacía la caché de todos los GLPI (botones «Actualizar», tras asignar…). */
    public static function olvidar(?FuenteGlpi $solo = null): void
    {
        foreach ($solo ? [$solo] : FuenteGlpi::todas() as $f) {
            Cache::forget(self::claveCache($f));
        }
    }

    /**
     * Los equipos vivos de un GLPI tal como vienen, con todo lo que usan las
     * pantallas. Si el GLPI no responde, el error también se cachea (un minuto)
     * para no esperar el timeout en cada carga.
     *
     * @return array{ok:bool, error:?string, filas:array<int,array>, leido:string}
     */
    public function crudo(FuenteGlpi $fuente): array
    {
        $clave = self::claveCache($fuente);

        if ($hit = Cache::get($clave)) return $hit;

        try {
            $r = ['ok' => true, 'error' => null, 'filas' => $this->leer($fuente), 'leido' => now()->toIso8601String()];
            Cache::put($clave, $r, self::CACHE_TTL);
        } catch (\Throwable $e) {
            report($e);   // el detalle va al log: el mensaje crudo de PDO delata host y usuario
            $r = ['ok' => false, 'error' => self::mensajeError($e), 'filas' => [], 'leido' => now()->toIso8601String()];
            Cache::put($clave, $r, self::CACHE_TTL_ERROR);
        }

        return $r;
    }

    private static function mensajeError(\Throwable $e): string
    {
        $msg = $e->getMessage();

        return match (true) {
            str_contains($msg, 'Access denied')                 => 'la base de GLPI rechazó el usuario o la clave',
            str_contains($msg, 'getaddrinfo'),
            str_contains($msg, 'Connection refused'),
            str_contains($msg, 'timed out')                     => 'no se pudo conectar a la base de GLPI',
            str_contains($msg, 'Base table'), str_contains($msg, '1146') => 'la base de GLPI no tiene las tablas esperadas',
            default                                             => 'error al consultar la base de GLPI (detalle en el log)',
        };
    }

    private function leer(FuenteGlpi $fuente): array
    {
        $db = DB::connection($fuente->conexion());

        $equipos = $db->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_manufacturers as man', 'man.id', '=', 'c.manufacturers_id')
            ->leftJoin('glpi_computermodels as cm', 'cm.id', '=', 'c.computermodels_id')
            ->leftJoin('glpi_computertypes as ct', 'ct.id', '=', 'c.computertypes_id')
            ->leftJoin('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->where('c.is_deleted', 0)
            ->where('c.is_template', 0)
            ->select([
                'c.id', 'c.name', 'c.serial', 'c.uuid', 'c.contact', 'c.users_id', 'c.locations_id',
                'c.date_creation', 'c.date_mod', 'c.is_dynamic',
                'u.name as u_login',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''), ' ', IFNULL(u.realname,''))) as usuario"),
                'man.name as marca', 'cm.name as modelo', 'ct.name as tipo', 'loc.completename as ubicacion',
                // Subconsulta y no join: un equipo con dos filas de SO se duplicaría.
                DB::raw("(SELECT os.name FROM glpi_items_operatingsystems ios
                            JOIN glpi_operatingsystems os ON os.id = ios.operatingsystems_id
                           WHERE ios.items_id = c.id AND ios.itemtype = 'Computer' AND ios.is_deleted = 0
                           LIMIT 1) as so"),
            ])
            ->get();

        // Agente: el que reportó último (un equipo reinstalado puede tener dos).
        $agentes = [];
        foreach ($db->table('glpi_agents')->where('itemtype', 'Computer')
                     ->get(['items_id', 'version', 'last_contact']) as $a) {
            $prev = $agentes[$a->items_id] ?? null;
            if (!$prev || (string) $a->last_contact > (string) $prev['last_contact']) {
                $agentes[$a->items_id] = ['version' => $a->version, 'last_contact' => $a->last_contact];
            }
        }

        $dominios = [];
        foreach ($db->table('glpi_domains_items as di')->join('glpi_domains as d', 'd.id', '=', 'di.domains_id')
                     ->where('di.itemtype', 'Computer')->where('di.is_deleted', 0)
                     ->get(['di.items_id', 'd.name']) as $d) {
            $dominios[$d->items_id][] = $d->name;
        }

        $antivirus = [];
        foreach ($db->table('glpi_itemantiviruses')->where('itemtype', 'Computer')->where('is_deleted', 0)
                     ->get(['items_id', 'name', 'antivirus_version', 'is_active']) as $av) {
            $antivirus[$av->items_id][] = ['nombre' => $av->name, 'version' => $av->antivirus_version, 'activo' => (bool) $av->is_active];
        }

        // Software que importa: los antivirus corporativos de todos los dominios
        // (con el mismo límite de palabra que InventarioGlpi::orNombres) y FortiClient.
        $avNombres = DominioInventario::antivirusDeTodos();
        $software  = [];
        $q = $db->table('glpi_items_softwareversions as isv')
            ->join('glpi_softwareversions as sv', 'sv.id', '=', 'isv.softwareversions_id')
            ->join('glpi_softwares as s', 's.id', '=', 'sv.softwares_id')
            ->where('isv.itemtype', 'Computer')->where('isv.is_deleted', 0)
            ->where(function ($w) use ($avNombres) {
                $w->whereIn('s.name', InventarioGlpi::FORTI_PRODUCTOS);
                foreach ($avNombres as $n) {
                    $w->orWhere('s.name', 'like', "{$n}%")->orWhere('s.name', 'like', "% {$n}%");
                }
            })
            ->distinct()
            ->get(['isv.items_id', 's.name', 'sv.name as version']);
        foreach ($q as $sw) {
            $software[$sw->items_id][] = ['nombre' => $sw->name, 'version' => $sw->version];
        }

        $excluir = $fuente->excluirUser();

        return $equipos->map(function ($c) use ($agentes, $dominios, $antivirus, $software, $excluir) {
            $sw = $software[$c->id] ?? [];

            return [
                'id'            => (int) $c->id,
                'nombre'        => (string) $c->name,
                'serial'        => (string) $c->serial,
                'uuid'          => (string) $c->uuid,
                'contact'       => (string) $c->contact,
                'users_id'      => (int) $c->users_id,
                'u_login'       => $c->u_login,
                'usuario'       => trim((string) $c->usuario),
                'locations_id'  => (int) $c->locations_id,
                'ubicacion'     => $c->ubicacion,
                'marca'         => $c->marca,
                'modelo'        => $c->modelo,
                'tipo'          => $c->tipo,
                'so'            => $c->so,
                'date_creation' => $c->date_creation,
                'date_mod'      => $c->date_mod,
                // Lo mantiene un agente; falso si la ficha se creó a mano o la cargó VTI.
                'dinamico'      => (bool) $c->is_dynamic,
                'agente'        => $agentes[$c->id] ?? null,
                'dominios'      => $dominios[$c->id] ?? [],
                'antivirus'     => $antivirus[$c->id] ?? [],
                'sw_av'         => array_values(array_map(fn($s) => $s['nombre'],
                                       array_filter($sw, fn($s) => !in_array($s['nombre'], InventarioGlpi::FORTI_PRODUCTOS, true)))),
                'forti'         => array_values(array_map(fn($s) => "{$s['nombre']}|{$s['version']}",
                                       array_filter($sw, fn($s) => in_array($s['nombre'], InventarioGlpi::FORTI_PRODUCTOS, true)))),
                'excluido'      => $excluir !== null && (int) $c->users_id === $excluir,
            ];
        })->all();
    }

    /* ── El inventario junto ─────────────────────────────────────────────── */

    /**
     * Todos los equipos de todos los GLPI, sin duplicados.
     *
     * Por defecto sin los del usuario excluido («etiquetas»), igual que antes:
     * no cuentan como equipos del parque. El cruce con el AD sí los necesita,
     * para decir que no usan el dominio en vez de darlos por huérfanos.
     */
    public function todos(bool $conExcluidos = false): Collection
    {
        if ($this->filas === null) $this->armar();

        return $conExcluidos ? $this->filasConExcluidos : $this->filas;
    }

    /** Los equipos que el usuario conectado puede ver (según su dominio). */
    public function visibles(): Collection
    {
        $permitidos = DominioInventario::permitidos()->pluck('clave')->all();

        return $this->todos()->filter(fn($e) => in_array($e->dominio_permiso, $permitidos, true))->values();
    }

    /** GLPI que no respondieron: [label => mensaje]. */
    public function errores(): array
    {
        if ($this->filas === null) $this->armar();

        return $this->errores;
    }

    /**
     * Equipos de un GLPI en retiro que ya están en el principal.
     *
     * @return array<int,int> id en ese GLPI => id en el principal
     */
    public function migradosDe(FuenteGlpi $fuente): array
    {
        if ($this->filas === null) $this->armar();

        return $this->migrados[$fuente->clave] ?? [];
    }

    /** Clave para cruzar un serial entre GLPI, o '' si no sirve. */
    public static function claveSerial(?string $serial): string
    {
        $s = strtoupper(trim((string) $serial));

        return in_array($s, self::SERIALES_BASURA, true) ? '' : $s;
    }

    /** Clave para cruzar un UUID entre GLPI, o '' si no sirve. */
    public static function claveUuid(?string $uuid): string
    {
        $u = strtoupper(trim((string) $uuid));

        return in_array($u, self::UUID_BASURA, true) ? '' : $u;
    }

    private function armar(): void
    {
        $principal = FuenteGlpi::principal();
        $enRetiro  = FuenteGlpi::enRetiro();
        $reglas    = InventarioExcepcion::activas()->get();
        $migradosBase = $this->serialesMigrados();
        $cargados     = $this->cargados();
        $cargadoDe    = $cargados->pluck('cargado_id', 'origen_id');
        $idsPrincipal = [];

        $todas  = collect();
        $porSerial = [];
        $porUuid   = [];

        foreach (FuenteGlpi::todas() as $fuente) {
            $crudo = $this->crudo($fuente);
            if (!$crudo['ok']) {
                $this->errores[$fuente->label()] = $crudo['error'];
                continue;
            }

            foreach ($crudo['filas'] as $r) {
                $ks = self::claveSerial($r['serial']);
                $ku = self::claveUuid($r['uuid']);

                if ($fuente->clave !== $principal->clave) {
                    // Ya está en el principal: es un equipo migrado.
                    $enPrincipal = ($ks !== '' ? ($porSerial[$ks] ?? null) : null)
                                ?? ($ku !== '' ? ($porUuid[$ku] ?? null) : null)
                                ?? ($enRetiro?->clave === $fuente->clave ? ($idsPrincipal[$cargadoDe[$r['id']] ?? 0] ?? null) : null);
                    if ($enPrincipal !== null) {
                        $this->migrados[$fuente->clave][$r['id']] = $enPrincipal;
                        continue;
                    }
                } else {
                    $idsPrincipal[$r['id']] = $r['id'];
                    if ($ks !== '') $porSerial[$ks] = $r['id'];
                    if ($ku !== '') $porUuid[$ku]   = $r['id'];
                }

                // De qué dominio se considera el equipo cuando su agente no
                // informa uno configurado: el del GLPI de donde vino.
                $origen = $fuente->clave;
                if ($fuente->esPrincipal() && $enRetiro && $ks !== '' && isset($migradosBase[$ks])) {
                    $origen = $enRetiro->clave;
                }

                // Cargado por VTI y sin agente todavía: su dominio y si es de
                // etiquetado se saben por el registro viejo.
                if ($fuente->esPrincipal() && $enRetiro && ($carga = $cargados->get($r['id'])) && !($r['dinamico'] ?? true)) {
                    $origen = $enRetiro->clave;
                    if (!$r['dominios'] && $carga->dominio_nombre) $r['dominios'] = [$carga->dominio_nombre];
                    $r['excluido'] = $r['excluido'] || $carga->excluido_auto;
                }

                $todas->push($this->fila($fuente, $r, $origen, $reglas));
            }
        }

        $ordenadas = $todas->sortBy(fn($e) => strtoupper($e->nombre_equipo), SORT_NATURAL)->values();

        $this->filasConExcluidos = $ordenadas;
        $this->filas = $ordenadas->reject(fn($e) => $e->excluido)->values();
    }

    /** Seriales que la migración ya vio llegar al principal (para saber su origen). */
    private function serialesMigrados(): array
    {
        try {
            if (!Schema::hasTable('migracion_glpi_equipos')) return [];

            return MigracionGlpiEquipo::whereNotNull('migrado_at')->where('serial_clave', '<>', '')
                ->pluck('serial_clave')->flip()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Lo que VTI cargó a Helpdesk desde el GLPI viejo, por su id en Helpdesk (ver CargaHelpdesk). */
    private function cargados(): Collection
    {
        try {
            return MigracionGlpiEquipo::whereNotNull('cargado_id')
                ->get(['origen_id', 'cargado_id', 'dominio_nombre', 'excluido_auto'])->keyBy('cargado_id');
        } catch (\Throwable) {
            return collect();   // sin la tabla o la columna: la migración terminó o falta migrar
        }
    }

    /** Una fila del inventario, con nombres compatibles con las vistas de siempre. */
    private function fila(FuenteGlpi $fuente, array $r, string $origen, Collection $reglas): object
    {
        $dominio = DominioInventario::porNombre($r['dominios']);
        $nombreDominio = collect($r['dominios'])->first(fn($d) => str_contains($d, '.')) ?? ($r['dominios'][0] ?? null);

        $permiso = $dominio?->clave ?? (DominioInventario::de($origen) ? $origen : null)
                ?? DominioInventario::todos()->first()->clave;

        // Antivirus: el del dominio del equipo; sin dominio, cualquiera de los corporativos.
        $lista = $dominio ? $dominio->antivirusLista() : DominioInventario::antivirusDeTodos();
        $avs = collect($r['antivirus'])->filter(fn($a) => self::coincideAv($a['nombre'], $lista))
            ->sortByDesc(fn($a) => $a['activo'])->values();
        $avActivo = $avs->contains(fn($a) => $a['activo']);
        $avSw     = collect($r['sw_av'])->first(fn($n) => self::coincideAv($n, $lista));
        $protegido = $avActivo || $avSw;
        // De una ficha sin agente no se sabe si tiene antivirus: no se da por desprotegida.
        $sinAv     = $lista && !$protegido && ($r['dinamico'] ?? true);

        $exceptuado = $sinAv && InventarioExcepcion::algunaCoincide(
            $reglas->filter(fn($x) => $x->dominio === null || $x->dominio === $permiso),
            $r['nombre'], $r['so'], $r['contact']
        );

        $agente = $r['agente'];

        return (object) [
            'fuente'              => $fuente->clave,
            'fuente_label'        => $fuente->label(),
            'id'                  => $r['id'],
            'nombre_equipo'       => $r['nombre'],
            'numero_serie'        => $r['serial'],
            'uuid'                => $r['uuid'],
            'usuario_alternativo' => $r['contact'],
            'users_id'            => $r['users_id'],
            'usuario_login'       => $r['u_login'],
            'nombre_usuario'      => $r['usuario'],
            'locations_id'        => $r['locations_id'],
            'ubicacion'           => $r['ubicacion'],
            'marca'               => $r['marca'],
            'modelo'              => $r['modelo'],
            'tipo'                => $r['tipo'],
            'sistema_operativo'   => $r['so'],
            'date_creation'       => $r['date_creation'],
            'date_mod'            => $r['date_mod'],
            'tiene_agente'        => $agente !== null,
            'agente_version'      => $agente['version'] ?? null,
            'last_contact'        => $agente['last_contact'] ?? null,
            'dominio'             => $dominio?->clave,
            'dominio_nombre'      => $nombreDominio,
            'dominio_permiso'     => $permiso,
            'por_migrar'          => $fuente->retirandose(),
            'excluido'            => $r['excluido'],
            'antivirus_lista'     => $lista,
            'av_version'          => $avs->first()['version'] ?? null,
            'av_activo'           => $avActivo ? 1 : 0,
            'av_nombre'           => $avs->first()['nombre'] ?? null,
            'av_software'         => $avSw,
            'sin_antivirus'       => $sinAv,
            'exceptuado'          => $exceptuado,
            'forticlient'         => implode(';', $r['forti']),
            'forti_lista'         => $r['forti'],
        ];
    }

    /** La marca al inicio del nombre o tras un espacio (ver InventarioGlpi::orNombres). */
    public static function coincideAv(?string $nombre, array $lista): bool
    {
        $n = mb_strtolower((string) $nombre);
        foreach ($lista as $marca) {
            $m = mb_strtolower($marca);
            if (str_starts_with($n, $m) || str_contains($n, ' ' . $m)) return true;
        }
        return false;
    }

    /* ── Filtros del listado ─────────────────────────────────────────────── */

    /**
     * Indicadores: clave => [etiqueta, icono, color]. El del antivirus se nombra
     * con el del dominio elegido; con «Todos», en genérico.
     */
    public function indicadores(?DominioInventario $dominio, bool $hayExcepciones): array
    {
        $av = $dominio?->antivirus();

        $ind = [
            'todos'         => ['Todos', 'bi-list-ul', '#3b82f6'],
            'sin_antivirus' => [$av ? "Sin {$av}" : 'Sin antivirus corporativo', 'bi-shield-exclamation', '#ef4444'],
        ];
        if ($hayExcepciones) {
            $ind['exceptuados'] = ['Exceptuados', 'bi-shield-slash', '#94a3b8'];
        }
        $ind['sin_ubicacion'] = ['Sin ubicación',        'bi-geo-alt',     '#eab308'];
        $ind['sin_usuario']   = ['Sin usuario asignado', 'bi-person-dash', '#f97316'];

        if ($retiro = FuenteGlpi::enRetiro()) {
            $ind['por_migrar'] = ["Por migrar ({$retiro->host()})", 'bi-box-arrow-right', '#7c3aed'];
        }

        return $ind;
    }

    /** Equipos del dominio pedido: '' = todos, 'sin' = sin dominio configurado. */
    public static function delDominio(Collection $equipos, string $dominio): Collection
    {
        return match ($dominio) {
            ''               => $equipos,
            self::SIN_DOMINIO => $equipos->filter(fn($e) => $e->dominio === null)->values(),
            default          => $equipos->filter(fn($e) => $e->dominio === $dominio)->values(),
        };
    }

    public static function buscar(Collection $equipos, string $q): Collection
    {
        if ($q === '') return $equipos;

        $q = mb_strtolower($q);

        return $equipos->filter(function ($e) use ($q) {
            foreach ([$e->nombre_equipo, $e->numero_serie, $e->usuario_alternativo, $e->sistema_operativo,
                      $e->usuario_login, $e->nombre_usuario, $e->dominio_nombre] as $campo) {
                if ($campo !== null && str_contains(mb_strtolower((string) $campo), $q)) return true;
            }
            return false;
        })->values();
    }

    public static function indicador(Collection $equipos, string $filtro): Collection
    {
        return match ($filtro) {
            'sin_antivirus' => $equipos->filter(fn($e) => $e->sin_antivirus && !$e->exceptuado),
            'exceptuados'   => $equipos->filter(fn($e) => $e->sin_antivirus && $e->exceptuado),
            'sin_ubicacion' => $equipos->filter(fn($e) => $e->locations_id === 0),
            'sin_usuario'   => $equipos->filter(fn($e) => $e->users_id === 0),
            'por_migrar'    => $equipos->filter(fn($e) => $e->por_migrar),
            default         => $equipos,
        };
    }

    /** Filtros que llegan desde el panel (versión de agente, SO, FortiClient…). */
    public static function drills(Collection $equipos, array $d, int $diasAgente): Collection
    {
        if (!empty($d['version_agente'])) $equipos = $equipos->filter(fn($e) => $e->agente_version === $d['version_agente']);
        if (!empty($d['so']))             $equipos = $equipos->filter(fn($e) => $e->sistema_operativo === $d['so']);
        if (!empty($d['ubicacion']))      $equipos = $equipos->filter(fn($e) => $e->ubicacion === $d['ubicacion']);

        if (!empty($d['forticlient'])) {
            $equipos = $d['forticlient'] === 'sin'
                ? $equipos->filter(fn($e) => !$e->forti_lista)
                : $equipos->filter(fn($e) => in_array($d['forticlient'], $e->forti_lista, true));
        }
        if (!empty($d['sin_agente'])) {
            $equipos = $equipos->filter(fn($e) => !$e->tiene_agente);
        }
        if (!empty($d['agente_inactivo'])) {
            $limite = now()->subDays($diasAgente)->toDateTimeString();
            $equipos = $equipos->filter(fn($e) => $e->last_contact && $e->last_contact < $limite);
        }
        if (!empty($d['duplicados'])) {
            $dup = self::serialesDuplicados($equipos);
            $equipos = $equipos->filter(fn($e) => isset($dup[strtoupper(trim($e->numero_serie))]));
        }

        return $equipos->values();
    }

    /** Seriales (no vacíos) que se repiten: serial en mayúsculas => cantidad. */
    public static function serialesDuplicados(Collection $equipos): array
    {
        return $equipos->map(fn($e) => strtoupper(trim($e->numero_serie)))
            ->filter(fn($s) => $s !== '')
            ->countBy()
            ->filter(fn($n) => $n > 1)
            ->all();
    }

    /** Fecha de un campo de GLPI como Carbon (o null). */
    public static function fecha(?string $valor): ?Carbon
    {
        return $valor ? Carbon::parse($valor) : null;
    }
}
