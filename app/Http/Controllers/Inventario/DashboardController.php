<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Services\DominioInventario;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Dashboard de salud del inventario, para cualquier dominio.
 *
 * El usuario excluido ya no es una constante: cada dominio declara el suyo en
 * config/inventario.php, porque ese id pertenece a una base de GLPI concreta
 * y en la otra corresponde a otra persona.
 */
class DashboardController extends BaseController
{
    public function index()
    {
        $dom = $this->dominio();

        try {
            return $this->tablero($dom);
        } catch (\Throwable $e) {
            // Sin GLPI no hay tablero que mostrar: son todas consultas a su base.
            return $this->vistaError($e, $dom, 'dashboard', 'Dashboard de inventario', 'bi-speedometer2');
        }
    }

    private function tablero(DominioInventario $dom)
    {
        $glpi    = DB::connection($dom->glpi());
        $excluir = $dom->excluirUser() ?? -1;   // -1 = ningun id real, no excluye a nadie
        $hoy     = Carbon::now();
        $hace90  = $hoy->copy()->subDays(90)->toDateTimeString();
        $hace30  = $hoy->copy()->subDays(30)->toDateTimeString();

        // ── KPIs principales ────────────────────────────────────────────────
        $totalEquipos = $glpi->table('glpi_computers')
            ->where('is_deleted', 0)->where('is_template', 0)
            ->where('users_id', '!=', $excluir)->count();

        $sinUsuario = $glpi->table('glpi_computers')
            ->where('is_deleted', 0)->where('is_template', 0)
            ->where('users_id', 0)->count();

        $sinUbicacion = $glpi->table('glpi_computers')
            ->where('is_deleted', 0)->where('is_template', 0)
            ->where('users_id', '!=', $excluir)
            ->where('locations_id', 0)->count();

        $conAgente = $glpi->table('glpi_agents as a')
            ->join('glpi_computers as c', 'c.id', '=', 'a.items_id')
            ->where('a.itemtype', 'Computer')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->distinct()->count('a.items_id');

        $sinAgente = $totalEquipos - $conAgente;

        $agenteInactivo = $glpi->table('glpi_agents as a')
            ->join('glpi_computers as c', 'c.id', '=', 'a.items_id')
            ->where('a.itemtype', 'Computer')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->where('a.last_contact', '<', $hace90)->count();

        // Duplicados: mismos serial (no vacíos)
        $duplicados = $glpi->table('glpi_computers')
            ->where('is_deleted', 0)->where('is_template', 0)
            ->where('users_id', '!=', $excluir)
            ->whereNotNull('serial')->where('serial', '!=', '')
            ->select('serial', DB::raw('COUNT(*) as total'))
            ->groupBy('serial')
            ->having('total', '>', 1)
            ->get();
        $cantDuplicados = $duplicados->count();

        // Misma definición que el listado de equipos: "sin el antivirus
        // corporativo del dominio activo", respetando las excepciones. Antes
        // esto contaba "sin ningún registro de antivirus", que daba por bueno
        // a Windows Defender y hacía que las dos pantallas mostraran cifras
        // distintas para lo que el usuario lee como la misma pregunta.
        $inv = new \App\Services\InventarioGlpi($dom);

        $sinAntivirusQuery = $inv->baseEquipos()
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->select('c.name as equipo',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"),
                'loc.completename as ubicacion');

        $inv->sinAntivirusCorporativo($sinAntivirusQuery);
        \App\Models\InventarioExcepcion::aplicarA($sinAntivirusQuery, $inv->excepciones(), negar: true);

        $sinAntivirus      = (clone $sinAntivirusQuery)->distinct()->count('c.id');
        $sinAntivirusLista = (clone $sinAntivirusQuery)->orderBy('c.name')->limit(20)->get();
        $antivirusNombre   = $dom->antivirus();

        // ── Distribución por Sistema Operativo ──────────────────────────────
        $porSO = $glpi->table('glpi_items_operatingsystems as ios')
            ->join('glpi_operatingsystems as os', 'os.id', '=', 'ios.operatingsystems_id')
            ->join('glpi_computers as c', function($j) {
                $j->on('c.id', '=', 'ios.items_id')
                  ->where('ios.itemtype', 'Computer')
                  ->where('ios.is_deleted', 0);
            })
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->select('os.name', DB::raw('COUNT(*) as total'))
            ->groupBy('os.id', 'os.name')
            ->orderByDesc('total')
            ->get();

        $totalConSO = $porSO->sum('total');

        // Equipos activos sin sistema operativo registrado, para que el total de
        // la distribución por SO cuadre con "Equipos activos".
        $conSO = $glpi->table('glpi_computers as c')
            ->join('glpi_items_operatingsystems as ios', function ($j) {
                $j->on('ios.items_id', '=', 'c.id')
                  ->where('ios.itemtype', 'Computer')
                  ->where('ios.is_deleted', 0);
            })
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->distinct()->count('c.id');
        $sinSO = $totalEquipos - $conSO;

        // ── Distribución por versión de agente ──────────────────────────────
        $porVersionAgente = $glpi->table('glpi_agents as a')
            ->join('glpi_computers as c', 'c.id', '=', 'a.items_id')
            ->where('a.itemtype', 'Computer')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->select('a.version', DB::raw('COUNT(*) as total'))
            ->groupBy('a.version')
            ->orderByDesc('total')
            ->get();

        // Versión más reciente, comparando por base: las distros agregan un
        // sufijo de build ("-N") al mismo release del agente, así que 1.21 y
        // 1.21-1 son la misma versión y ambas deben figurar como "última".
        $baseDe = fn($v) => preg_replace('/-.*/', '', (string) $v);
        $bases  = $porVersionAgente->pluck('version')->map($baseDe)->unique()->values()->all();
        usort($bases, 'version_compare');
        $baseLatest = end($bases) ?: null;

        // Todas las cadenas de versión cuya base es la más reciente (1.21, 1.21-1…).
        $versionesUltimas = $porVersionAgente->pluck('version')
            ->filter(fn($v) => $baseDe($v) === $baseLatest)
            ->values()->all();

        $versionLatest = $baseLatest;

        // ── Versiones de FortiClient ─────────────────────────────────────────
        // Un equipo con FortiClient completo y VPN cuenta en ambas filas.
        $porVersionForti = $inv->porVersionForti();
        $fortiMaximas    = $inv->versionesFortiMaximas($porVersionForti);
        $sinForti        = $totalEquipos - $inv->conForti();

        // ── Equipos sin comunicación > 90 días ──────────────────────────────
        $inactivos = $glpi->table('glpi_agents as a')
            ->join('glpi_computers as c', 'c.id', '=', 'a.items_id')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->where('a.itemtype', 'Computer')
            ->where('a.last_contact', '<', $hace90)
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->select('c.name as equipo', 'a.last_contact', 'a.version',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"),
                'loc.completename as ubicacion')
            ->orderBy('a.last_contact')
            ->limit(20)->get();

        // ── Equipos sin usuario ──────────────────────────────────────────────
        $sinUsuarioLista = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', 0)
            ->select('c.name as equipo', 'c.serial', 'loc.completename as ubicacion', 'c.date_mod')
            ->orderBy('c.name')->limit(20)->get();

        // ── Equipos sin ubicación ────────────────────────────────────────────
        $sinUbicacionLista = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->where('c.locations_id', 0)
            ->select('c.name as equipo', 'c.serial',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"))
            ->orderBy('c.name')->limit(20)->get();

        // ── Duplicados detalle ───────────────────────────────────────────────
        $duplicadosDetalle = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->whereIn('c.serial', $duplicados->pluck('serial'))
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->whereNotNull('c.serial')->where('c.serial', '!=', '')
            ->select('c.name as equipo', 'c.serial',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"))
            ->orderBy('c.serial')->orderBy('c.name')->limit(40)->get();

        // ── Correcciones: otros criterios de duplicados ──────────────────────
        // GROUP_CONCAT recorta a 1024 por defecto; se sube para no truncar la
        // lista de equipos de cada grupo.
        $glpi->statement('SET SESSION group_concat_max_len = 1000000');

        // Duplicados por usuario asignado
        $dupUsuario = $glpi->table('glpi_computers as c')
            ->join('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '<>', 0)
            ->where('c.users_id', '!=', $excluir)
            ->select(
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"),
                DB::raw('COUNT(*) as total'),
                DB::raw("GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR '  |  ') as equipos")
            )
            ->groupBy('c.users_id', 'usuario')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('total')->limit(30)->get();

        // Duplicados por usuario alternativo (contact)
        $dupContact = $glpi->table('glpi_computers as c')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->whereNotNull('c.contact')->where('c.contact', '<>', '')
            ->select('c.contact',
                DB::raw('COUNT(*) as total'),
                DB::raw("GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR '  |  ') as equipos"))
            ->groupBy('c.contact')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('total')->limit(30)->get();

        // Duplicados por nombre de equipo exacto
        $dupNombre = $glpi->table('glpi_computers as c')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->select('c.name', DB::raw('COUNT(*) as total'))
            ->groupBy('c.name')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('total')->limit(30)->get();

        // Duplicados por prefijo antes del guion (recambios: VPL156-2303 y VPL156-2603)
        $dupPrefijo = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->select(
                DB::raw("SUBSTRING_INDEX(c.name, '-', 1) as prefijo"),
                DB::raw('COUNT(*) as total'),
                DB::raw("GROUP_CONCAT(
                    CONCAT(c.name, ' → ', COALESCE(NULLIF(TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))), ''), '(sin usuario)'))
                    ORDER BY c.name SEPARATOR '  |  ') as equipos")
            )
            ->groupBy('prefijo')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('total')->limit(40)->get();

        // ── Equipos sin agente ───────────────────────────────────────────────
        $idsConAgente = $glpi->table('glpi_agents')
            ->where('itemtype', 'Computer')->pluck('items_id');

        $sinAgenteLista = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->whereNotIn('c.id', $idsConAgente)
            ->select('c.name as equipo', 'c.serial',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"),
                'loc.completename as ubicacion')
            ->orderBy('c.name')->limit(20)->get();

        // ── Top 10 equipos más antiguos ──────────────────────────────────────
        $masAntiguos = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_manufacturers as man', 'man.id', '=', 'c.manufacturers_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->whereNotNull('c.date_creation')
            ->select('c.name as equipo', 'c.date_creation', 'man.name as marca',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"))
            ->orderBy('c.date_creation')->limit(10)->get();

        // ── Equipos recientes (último mes) ────────────────────────────────
        $recientes = $glpi->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_manufacturers as man', 'man.id', '=', 'c.manufacturers_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->where('c.date_creation', '>=', $hace30)
            ->select('c.name as equipo', 'c.date_creation', 'man.name as marca',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''),' ',IFNULL(u.realname,''))) as usuario"))
            ->orderByDesc('c.date_creation')->limit(10)->get();

        // ── Distribución por ubicación ────────────────────────────────────
        $porUbicacion = $glpi->table('glpi_computers as c')
            ->join('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->where('c.is_deleted', 0)->where('c.is_template', 0)
            ->where('c.users_id', '!=', $excluir)
            ->where('c.locations_id', '!=', 0)
            ->select('loc.completename as ubicacion', DB::raw('COUNT(*) as total'))
            ->groupBy('loc.id', 'loc.completename')
            ->orderByDesc('total')->limit(10)->get();

        return view('inventario.dashboard', compact(
            'dom', 'antivirusNombre',
            'totalEquipos', 'sinUsuario', 'sinUbicacion', 'sinAgente',
            'agenteInactivo', 'cantDuplicados', 'sinAntivirus',
            'porSO', 'totalConSO', 'sinSO',
            'porVersionAgente', 'versionLatest', 'versionesUltimas',
            'porVersionForti', 'fortiMaximas', 'sinForti',
            'inactivos', 'sinUsuarioLista', 'sinUbicacionLista',
            'duplicadosDetalle', 'sinAgenteLista',
            'masAntiguos', 'recientes', 'porUbicacion',
            'sinAntivirusLista',
            'dupUsuario', 'dupContact', 'dupNombre', 'dupPrefijo'
        ));
    }
}
