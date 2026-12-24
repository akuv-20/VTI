<?php

namespace App\Http\Controllers\Inventario;

use App\Models\ActaEntregaEquipo;
use App\Models\Configuracion;
use App\Models\InventarioExcepcion;
use App\Services\CruceAdGlpi;
use App\Services\DominioInventario;
use App\Services\ExcelEquipos;
use App\Services\FuenteGlpi;
use App\Services\InventarioGlpi;
use App\Services\InventarioUnificado;
use App\Services\ListadoEquipos;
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
        $l = $this->listado($request, $inv);
        /** @var ListadoEquipos $lista */
        $lista = $l['lista'];
        $filas = $lista->filas();

        // Una página que ya no existe (se filtró estando en la 20) muestra la última.
        $pagina = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($filas->count() / $lista->por)));

        return view('inventario.equipos', $l + [
            'computadores' => new LengthAwarePaginator(
                $filas->forPage($pagina, $lista->por)->values(), $filas->count(), $lista->por, $pagina,
                ['path' => $request->url(), 'query' => $lista->parametros()]
            ),
            'conteos'      => $lista->conteos(array_keys($l['filtros'])),
            'erroresGlpi'  => $inv->errores(),
        ]);
    }

    /** El listado con sus filtros y su orden, completo y en Excel. */
    public function exportar(Request $request, InventarioUnificado $inv)
    {
        $l     = $this->listado($request, $inv);
        $lista = $l['lista'];

        $dominio = $l['dom']?->label() ?? ($l['dominioSel'] === InventarioUnificado::SIN_DOMINIO ? 'Sin dominio' : 'Todos');
        $archivo = ExcelEquipos::archivo($lista->filas(), $lista, $dominio, $l['filtros'][$lista->filtro][0]);

        return response()
            ->download($archivo, 'equipos_' . now('America/Santiago')->format('Y-m-d_Hi') . '.xlsx')
            ->deleteFileAfterSend(true);
    }

    /** Lo que comparten la tabla y el Excel. */
    private function listado(Request $request, InventarioUnificado $inv): array
    {
        $dominioSel = $this->filtroDominio($request);
        $dom        = DominioInventario::de($dominioSel);   // null con «Todos» o «Sin dominio»
        $diasAgente = (int) (Configuracion::get('cruce_dias_agente', 90) ?: 90);

        $visibles   = $inv->visibles();
        $delDominio = InventarioUnificado::delDominio($visibles, $dominioSel);
        $filtros    = $inv->indicadores($dom, InventarioExcepcion::activas()
            ->when($dom, fn($q) => $q->delDominio($dom->clave))->exists());

        [$logonAd, $erroresAd] = $this->logonAd($delDominio);
        $fortiMaximas = InventarioGlpi::versionesFortiMaximas(InventarioGlpi::porVersionForti($visibles));

        return [
            'lista'          => new ListadoEquipos($request, $delDominio, $logonAd, array_keys($erroresAd), $fortiMaximas,
                                                   array_keys($filtros), $dominioSel, $diasAgente),
            'dom'            => $dom,
            'dominioSel'     => $dominioSel,
            'conteosDominio' => $this->conteosDominio($visibles),
            'filtros'        => $filtros,
            'fortiMaximas'   => $fortiMaximas,
            'erroresAd'      => $erroresAd,
        ];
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
     * Último logon en el AD de los equipos: cada uno en el AD de su
     * dominio. Se piden todos, no los de la página, porque también se filtra y
     * se ordena por él (el AD ya viene entero y cacheado). Si un AD no responde, la columna queda vacía para esos
     * equipos y se avisa: un AD caído no debe tumbar el inventario.
     *
     * @return array{0: array<string,?array>, 1: array<string,string>} [fuente-id => logon], [clave de dominio => error]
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
                $errores[$dom->clave] = $e->getMessage();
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
