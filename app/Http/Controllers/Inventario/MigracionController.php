<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Models\MigracionGlpiEquipo;
use App\Services\MigracionGlpi;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Inventario TI → Migración GLPI (provisorio). Ver MigracionGlpi.
 */
class MigracionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, MigracionGlpi $mig)
    {
        $error = null;
        try {
            $mig->sincronizar();
        } catch (\Throwable $e) {
            report($e);
            $error = $e->getMessage();   // ya viene sin datos de conexión (InventarioUnificado)
        }

        $equipos = $mig->equipos();
        $resumen = $mig->resumen($equipos);

        $estado = (string) $request->input('estado', 'pendientes');
        $q      = trim((string) $request->input('q', ''));

        $lista = match ($estado) {
            'pendientes'    => $equipos->whereIn('estado', ['pendiente', 'sin_reporte']),
            'vivo_en_viejo' => $equipos->filter(fn($e) => $e->estado === 'migrado' && !$e->origen_eliminado_at),
            'sin_usuario'   => $equipos->filter(fn($e) => $e->estado === 'migrado' && (int) $e->helpdesk_users_id === 0),
            'todos'         => $equipos,
            default         => array_key_exists($estado, MigracionGlpiEquipo::ESTADOS)
                                   ? $equipos->where('estado', $estado)
                                   : $equipos->whereIn('estado', ['pendiente', 'sin_reporte']),
        };

        if ($q !== '') {
            $ql = mb_strtolower($q);
            $lista = $lista->filter(function ($e) use ($ql) {
                foreach ([$e->nombre, $e->serial, $e->contact, $e->usuario_origen, $e->ubicacion, $e->dominio_nombre] as $c) {
                    if ($c && str_contains(mb_strtolower($c), $ql)) return true;
                }
                return false;
            });
        }

        // Pendientes: primero los que reportan (se pueden migrar ya), los mudos al final.
        $lista = $lista->sortBy([['estado', 'asc'], ['nombre', 'asc']])->values();

        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $filas  = new LengthAwarePaginator($lista->forPage($pagina, 50)->values(), $lista->count(), 50, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('inventario.migracion', [
            'mig'          => $mig,
            'error'        => $error,
            'resumen'      => $resumen,
            'semanal'      => $mig->semanal($equipos),
            'filas'        => $filas,
            'estado'       => $estado,
            'q'            => $q,
            'sincronizado' => $mig->sincronizado(),
        ]);
    }

    public function sincronizar(MigracionGlpi $mig)
    {
        try {
            $mig->sincronizar(forzar: true);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Migración revisada contra los dos GLPI.');
    }

    /** Marcar «no se migra», volver a contarlo («migrar») o quitar la marca. */
    public function decision(Request $request, MigracionGlpiEquipo $equipo)
    {
        $datos = $request->validate([
            'accion' => ['required', 'in:no_migrar,migrar,limpiar'],
            'motivo' => ['required_if:accion,no_migrar', 'nullable', 'string', 'max:300'],
        ], ['motivo.required_if' => 'Indica por qué no se migra.']);

        $limpiar = $datos['accion'] === 'limpiar';
        $equipo->update([
            'decision'        => $limpiar ? null : $datos['accion'],
            'decision_motivo' => $limpiar ? null : ($datos['motivo'] ?? null),
            'decision_por'    => $limpiar ? null : $request->user()->name,
            'decision_at'     => $limpiar ? null : now(),
        ]);

        return back()->with('success', match ($datos['accion']) {
            'no_migrar' => "{$equipo->nombre}: no se migra.",
            'migrar'    => "{$equipo->nombre}: vuelve a contar para la migración.",
            default     => "{$equipo->nombre}: marca quitada.",
        });
    }
}
