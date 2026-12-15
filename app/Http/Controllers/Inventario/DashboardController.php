<?php

namespace App\Http\Controllers\Inventario;

use App\Models\Configuracion;
use App\Services\DominioInventario;
use App\Services\FuenteGlpi;
use App\Services\InventarioGlpi;
use App\Services\InventarioUnificado;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Panel de salud del inventario único, filtrado por dominio.
 *
 * Todo sale de las filas de InventarioUnificado (las mismas que el listado),
 * así que cada número coincide con lo que se ve al hacer clic en él.
 */
class DashboardController extends BaseController
{
    public function index(Request $request, InventarioUnificado $inv)
    {
        $dominioSel = $this->filtroDominio($request);
        $dom        = DominioInventario::de($dominioSel);

        $visibles = $inv->visibles();
        $e        = InventarioUnificado::delDominio($visibles, $dominioSel);

        $conteosDominio = ['' => $visibles->count(), InventarioUnificado::SIN_DOMINIO => 0];
        foreach ($visibles as $x) {
            $k = $x->dominio ?? InventarioUnificado::SIN_DOMINIO;
            $conteosDominio[$k] = ($conteosDominio[$k] ?? 0) + 1;
        }

        $diasAgente = $dias = (int) (Configuracion::get('cruce_dias_agente', 90) ?: 90);
        $hace90 = Carbon::now()->subDays($dias)->toDateTimeString();
        $hace30 = Carbon::now()->subDays(30)->toDateTimeString();

        $fila = fn($x) => (object) [
            'equipo'        => $x->nombre_equipo,
            'serial'        => $x->numero_serie,
            'usuario'       => $x->nombre_usuario,
            'ubicacion'     => $x->ubicacion,
            'marca'         => $x->marca,
            'date_mod'      => $x->date_mod,
            'date_creation' => $x->date_creation,
            'last_contact'  => $x->last_contact,
            'version'       => $x->agente_version,
        ];
        $top = fn(Collection $c, int $n = 20) => $c->take($n)->map($fila)->values();

        // ── KPIs principales ────────────────────────────────────────────────
        $totalEquipos   = $e->count();
        $sinUsuario     = $e->where('users_id', 0)->count();
        $sinUbicacion   = $e->where('locations_id', 0)->count();
        $sinAgente      = $e->where('tiene_agente', false)->count();
        $inactivosTodos = $e->filter(fn($x) => $x->last_contact && $x->last_contact < $hace90)->sortBy('last_contact');
        $agenteInactivo = $inactivosTodos->count();

        $seriales       = InventarioUnificado::serialesDuplicados($e);
        $cantDuplicados = count($seriales);

        // Misma definición que el indicador del listado (antivirus del dominio
        // del equipo, respetando las excepciones).
        $sinAvTodos        = InventarioUnificado::indicador($e, 'sin_antivirus');
        $sinAntivirus      = $sinAvTodos->count();
        $sinAntivirusLista = $top($sinAvTodos);
        $antivirusNombre   = $dom?->antivirus() ?? 'antivirus corporativo';

        // ── Distribución por sistema operativo ──────────────────────────────
        $porSO = $e->filter(fn($x) => $x->sistema_operativo)
            ->countBy('sistema_operativo')->sortDesc()
            ->map(fn($n, $so) => (object) ['name' => $so, 'total' => $n])->values();
        $totalConSO = $porSO->sum('total');
        $sinSO      = $totalEquipos - $totalConSO;

        // ── Distribución por versión de agente ──────────────────────────────
        $porVersionAgente = $e->filter(fn($x) => $x->tiene_agente)
            ->countBy(fn($x) => (string) $x->agente_version)->sortDesc()
            ->map(fn($n, $v) => (object) ['version' => $v, 'total' => $n])->values();

        // Versión más reciente, comparando por base: las distros agregan un
        // sufijo de build ("-N") al mismo release del agente, así que 1.21 y
        // 1.21-1 son la misma versión y ambas deben figurar como "última".
        $baseDe = fn($v) => preg_replace('/-.*/', '', (string) $v);
        $bases  = $porVersionAgente->pluck('version')->map($baseDe)->unique()->values()->all();
        usort($bases, 'version_compare');
        $versionLatest    = end($bases) ?: null;
        $versionesUltimas = $porVersionAgente->pluck('version')
            ->filter(fn($v) => $baseDe($v) === $versionLatest)->values()->all();

        // ── FortiClient ─────────────────────────────────────────────────────
        // Un equipo con FortiClient completo y VPN cuenta en ambas filas. La
        // versión de referencia es la más alta de todo lo visible, no solo del
        // dominio elegido: filtrar no debe volver «última» una versión vieja.
        $porVersionForti = InventarioGlpi::porVersionForti($e);
        $fortiMaximas    = InventarioGlpi::versionesFortiMaximas(InventarioGlpi::porVersionForti($visibles));
        $sinForti        = $e->filter(fn($x) => !$x->forti_lista)->count();

        // ── Listas de alerta ────────────────────────────────────────────────
        $inactivos         = $top($inactivosTodos);
        $sinUsuarioLista   = $top($e->where('users_id', 0));
        $sinUbicacionLista = $top($e->where('locations_id', 0));
        $sinAgenteLista    = $top($e->where('tiene_agente', false));
        $duplicadosDetalle = $e->filter(fn($x) => isset($seriales[strtoupper(trim($x->numero_serie))]))
            ->sortBy(fn($x) => strtoupper(trim($x->numero_serie)) . ' ' . $x->nombre_equipo)
            ->take(40)->map($fila)->values();

        $masAntiguos = $top($e->filter(fn($x) => $x->date_creation)->sortBy('date_creation'), 10);
        $recientes   = $top($e->filter(fn($x) => $x->date_creation >= $hace30)->sortByDesc('date_creation'), 10);

        $porUbicacion = $e->filter(fn($x) => $x->ubicacion)
            ->countBy('ubicacion')->sortDesc()->take(10)
            ->map(fn($n, $u) => (object) ['ubicacion' => $u, 'total' => $n])->values();

        // ── Correcciones: otros criterios de duplicados ─────────────────────
        $unir = fn(Collection $g) => $g->pluck('nombre_equipo')->sort(SORT_NATURAL)->implode('  |  ');

        $dupUsuario = $e->where('users_id', '<>', 0)
            ->groupBy(fn($x) => "{$x->fuente}-{$x->users_id}")
            ->filter(fn($g) => $g->count() > 1)
            ->map(fn($g) => (object) ['usuario' => $g->first()->nombre_usuario, 'total' => $g->count(), 'equipos' => $unir($g)])
            ->sortByDesc('total')->take(30)->values();

        $dupContact = $e->filter(fn($x) => trim((string) $x->usuario_alternativo) !== '')
            ->groupBy('usuario_alternativo')
            ->filter(fn($g) => $g->count() > 1)
            ->map(fn($g, $c) => (object) ['contact' => $c, 'total' => $g->count(), 'equipos' => $unir($g)])
            ->sortByDesc('total')->take(30)->values();

        $dupNombre = $e->countBy('nombre_equipo')->filter(fn($n) => $n > 1)->sortDesc()->take(30)
            ->map(fn($n, $nombre) => (object) ['name' => $nombre, 'total' => $n])->values();

        // Por prefijo antes del guion (recambios: VPL156-2303 y VPL156-2603).
        $dupPrefijo = $e->groupBy(fn($x) => explode('-', $x->nombre_equipo, 2)[0])
            ->filter(fn($g) => $g->count() > 1)
            ->map(fn($g, $p) => (object) [
                'prefijo' => $p,
                'total'   => $g->count(),
                'equipos' => $g->sortBy('nombre_equipo', SORT_NATURAL)
                    ->map(fn($x) => $x->nombre_equipo . ' → ' . ($x->nombre_usuario ?: '(sin usuario)'))
                    ->implode('  |  '),
            ])
            ->sortByDesc('total')->take(40)->values();

        $erroresGlpi = $inv->errores();
        $porMigrar   = $e->where('por_migrar', true)->count();
        $enRetiro    = FuenteGlpi::enRetiro();

        return view('inventario.dashboard', compact(
            'dom', 'dominioSel', 'conteosDominio', 'erroresGlpi', 'porMigrar', 'enRetiro', 'antivirusNombre', 'diasAgente',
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
