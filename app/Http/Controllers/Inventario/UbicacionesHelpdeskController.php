<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Services\CargaHelpdesk;
use App\Services\GlpiApi;
use App\Services\MigracionGlpi;
use App\Services\UbicacionesHelpdesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Migración GLPI → Copiar ubicaciones (provisorio). Ver UbicacionesHelpdesk. */
class UbicacionesHelpdeskController extends Controller
{
    use RespondeTandas;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, MigracionGlpi $mig, UbicacionesHelpdesk $svc, CargaHelpdesk $carga)
    {
        if (!$mig->origen()) return redirect()->route('inventario.migracion.index');

        $error  = null;
        $grupos = $destinos = $pistas = collect();
        $mapa   = [];

        try {
            $mig->sincronizar();
            $pendientes = $svc->pendientes();
            $mapa       = $svc->mapa($pendientes);
            $pistas     = $svc->pistas();
            $destinos   = $carga->ubicacionesHelpdesk();
            $grupos     = $pendientes->groupBy('ubicacion')->sortByDesc(fn($g) => $g->count());
        } catch (\Throwable $e) {
            report($e);
            $error = 'No se pudieron leer los dos GLPI: no se pueden copiar ubicaciones ahora.';
        }

        return view('inventario.migracion_ubicaciones', [
            'mig'      => $mig,
            'error'    => $error,
            'grupos'   => $grupos,
            'mapa'     => $mapa,
            'pistas'   => $pistas,
            'destinos' => $destinos,
            'tanda'    => UbicacionesHelpdesk::TANDA,
            'falta'    => match (true) {
                !GlpiApi::configurada()           => 'config',
                !$request->user()->glpi_api_token => 'token',
                default                            => null,
            },
        ]);
    }

    /** Una tanda; la primera (`inicio`) guarda a dónde va cada ubicación. */
    public function copiar(Request $request, UbicacionesHelpdesk $svc, CargaHelpdesk $carga)
    {
        $datos = $request->validate([
            'equipos'     => ['required', 'array', 'max:' . UbicacionesHelpdesk::TANDA],
            'equipos.*'   => ['integer'],
            'inicio'      => ['nullable', 'boolean'],
            'ubicacion'   => ['nullable', 'array'],
            'ubicacion.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $token = $request->user()->glpi_api_token;
        if (!$token || !GlpiApi::configurada()) {
            return $this->detener('Falta tu token de Helpdesk (o el App-Token en Admin → Configuración).');
        }

        $candado = Cache::lock('ubicaciones_helpdesk_lock', 180);
        if (!$candado->get()) return $this->detener('Ya hay una copia en curso: espera a que termine.');

        @set_time_limit(180);
        try {
            if ($request->boolean('inicio')) {
                $carga->guardarElegidas($datos['ubicacion'] ?? [], array_keys($svc->mapa($svc->pendientes())));
            }
            $r = $svc->copiar(new GlpiApi($token), array_map('intval', $datos['equipos']));
        } catch (\Throwable $e) {
            report($e);
            return $this->detener('No se pudo leer Helpdesk. ' . class_basename($e));
        } finally {
            $candado->release();
        }

        return $this->responderTanda($request, $r, 'Tu perfil de Helpdesk no puede modificar equipos.');
    }
}
