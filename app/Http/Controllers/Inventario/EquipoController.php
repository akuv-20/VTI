<?php

namespace App\Http\Controllers\Inventario;

use App\Models\ActaEntregaEquipo;
use App\Models\Configuracion;
use App\Models\InventarioExcepcion;
use App\Services\CruceAdGlpi;
use App\Services\DominioInventario;
use App\Services\FuenteGlpi;
use App\Services\InventarioGlpi;
use App\Services\InventarioUnificado;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Listado y ficha de equipos del inventario único (todos los GLPI), filtrado
 * por dominio. Ver InventarioUnificado.
 */
class EquipoController extends BaseController
{
    public function index(Request $request, InventarioUnificado $inv)
    {
        $dominioSel = $this->filtroDominio($request);
        $dom        = DominioInventario::de($dominioSel);   // null con «Todos» o «Sin dominio»

        $search        = trim((string) $request->input('q', ''));
        $filtro        = (string) $request->input('filtro', 'todos');
        $versionAgente = trim((string) $request->input('version_agente', '')) ?: null;
        $so            = trim((string) $request->input('so', '')) ?: null;
        $ubicacion     = trim((string) $request->input('ubicacion', '')) ?: null;
        // Desde el panel de FortiClient del dashboard: «Producto|versión» o «sin».
        $forticlient   = trim((string) $request->input('forticlient', '')) ?: null;

        // Drill-downs booleanos que llegan de los KPI del dashboard.
        $boolDrills = [];
        foreach (['sin_agente', 'agente_inactivo', 'duplicados'] as $d) {
            if ($request->boolean($d)) $boolDrills[$d] = 1;
        }

        $diasAgente = (int) (Configuracion::get('cruce_dias_agente', 90) ?: 90);

        $visibles    = $inv->visibles();
        $delDominio  = InventarioUnificado::delDominio($visibles, $dominioSel);
        $excepciones = InventarioExcepcion::activas()
            ->when($dom, fn($q) => $q->delDominio($dom->clave))
            ->orderBy('campo')->orderBy('valor')->get();
        $filtros     = $inv->indicadores($dom, $excepciones->isNotEmpty());

        if (!array_key_exists($filtro, $filtros)) $filtro = 'todos';

        // Los indicadores cuentan sobre el dominio y la búsqueda, no sobre la página.
        $buscados = InventarioUnificado::buscar($delDominio, $search);
        $conteos  = collect(array_keys($filtros))
            ->mapWithKeys(fn($k) => [$k => InventarioUnificado::indicador($buscados, $k)->count()])
            ->all();

        $drills = array_filter([
            'version_agente' => $versionAgente, 'so' => $so, 'ubicacion' => $ubicacion, 'forticlient' => $forticlient,
        ]) + $boolDrills;

        $lista = InventarioUnificado::drills(InventarioUnificado::indicador($buscados, $filtro), $drills, $diasAgente);

        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $computadores = new LengthAwarePaginator(
            $lista->forPage($pagina, 25)->values(), $lista->count(), 25, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        [$logonAd, $erroresAd] = $this->logonAd($computadores->getCollection());

        return view('inventario.equipos', [
            'dom'            => $dom,
            'dominioSel'     => $dominioSel,
            'conteosDominio' => $this->conteosDominio($visibles),
            'computadores'   => $computadores,
            'logonAd'        => $logonAd,
            'erroresAd'      => $erroresAd,
            'erroresGlpi'    => $inv->errores(),
            'fortiMaximas'   => InventarioGlpi::versionesFortiMaximas(InventarioGlpi::porVersionForti($visibles)),
            'filtros'        => $filtros,
            'conteos'        => $conteos,
            'search'         => $search,
            'filtro'         => $filtro,
            'versionAgente'  => $versionAgente,
            'so'             => $so,
            'ubicacion'      => $ubicacion,
            'forticlient'    => $forticlient,
            'boolDrills'     => $boolDrills,
            'diasAgente'     => $diasAgente,
            'enRetiro'       => FuenteGlpi::enRetiro(),
        ]);
    }

    /** Fuerza la relectura de todos los GLPI. */
    public function refrescar()
    {
        InventarioUnificado::olvidar();

        return back()->with('success', 'Inventario actualizado desde GLPI.');
    }

    /**
     * Cuántos equipos hay por dominio, para el filtro: clave => n, más '' (todos)
     * y 'sin' (sin dominio configurado).
     */
    private function conteosDominio($visibles): array
    {
        $c = ['' => $visibles->count(), InventarioUnificado::SIN_DOMINIO => 0];
        foreach ($visibles as $e) {
            $k = $e->dominio ?? InventarioUnificado::SIN_DOMINIO;
            $c[$k] = ($c[$k] ?? 0) + 1;
        }
        return $c;
    }

    /**
     * Último logon en el AD de los equipos de la página: cada uno en el AD de
     * su dominio. Si un AD no responde, la columna queda vacía para esos
     * equipos y se avisa: un AD caído no debe tumbar el inventario.
     *
     * @return array{0: array<string,?array>, 1: array<string,string>} [fuente-id => logon], [dominio => error]
     */
    private function logonAd($equipos): array
    {
        $logons  = [];
        $errores = [];

        foreach ($equipos->groupBy('dominio') as $clave => $grupo) {
            $dom = DominioInventario::de($clave ?: null);
            if (!$dom) continue;   // sin dominio: no hay AD donde buscarlo

            try {
                $cruce = new CruceAdGlpi($dom);
                $porNombre = $cruce->logonsAd();
                foreach ($grupo as $eq) {
                    $logons["{$eq->fuente}-{$eq->id}"] = $porNombre->get($cruce->claveDe($eq->nombre_equipo));
                }
            } catch (\Throwable $e) {
                report($e);
                $errores[$dom->label()] = $e->getMessage();
            }
        }

        return [$logons, $errores];
    }

    public function show(string $fuente, $id, InventarioUnificado $inv)
    {
        $glpiFuente = FuenteGlpi::oFalla($fuente);
        $glpi       = new InventarioGlpi($glpiFuente);

        $equipo = $glpi->equipo((int) $id);
        abort_if(!$equipo, 404);

        // Dominio del equipo según el inventario (lo informa el agente). Un
        // equipo que ya está en el principal sigue abriéndose desde su GLPI
        // viejo, pero se avisa dónde vive ahora.
        $fila = $inv->todos(conExcluidos: true)->first(fn($e) => $e->fuente === $glpiFuente->clave && $e->id === (int) $id);
        $migradoA = null;
        if (!$fila && ($idPrincipal = $inv->migradosDe($glpiFuente)[(int) $id] ?? null)) {
            $migradoA = $idPrincipal;
            $fila = $inv->todos(conExcluidos: true)->first(fn($e) => $e->fuente === FuenteGlpi::principal()->clave && $e->id === $idPrincipal);
        }

        $dom = DominioInventario::de($fila?->dominio_permiso ?? $glpiFuente->clave)
            ?? DominioInventario::todos()->first();
        abort_unless($dom->permitido(), 403);

        // Las actas se filtran por GLPI: sin eso, el id 45 de un GLPI traería
        // las actas del 45 del otro.
        $actas = ActaEntregaEquipo::where('dominio', $glpiFuente->clave)
            ->where('glpi_computer_id', $id)
            ->latest()
            ->get();

        $avLista = DominioInventario::de($fila?->dominio)?->antivirusLista() ?? DominioInventario::antivirusDeTodos();

        return view('inventario.equipo', [
            'dom'         => $dom,
            'fuente'      => $glpiFuente,
            'fila'        => $fila,
            'migradoA'    => $migradoA,
            'avLista'     => $avLista,
            'equipo'      => $equipo,
            'hardware'    => $glpi->hardwareDe((int) $equipo->id),
            'agente'      => $glpi->agenteDe((int) $equipo->id),
            'antivirus'   => $glpi->antivirusDe((int) $equipo->id),
            'avSoftware'  => $glpi->antivirusSoftwareDe((int) $equipo->id, $avLista),
            'actas'       => $actas,
            'diasAgente'  => (int) (Configuracion::get('cruce_dias_agente', 90) ?: 90),
        ]);
    }
}
