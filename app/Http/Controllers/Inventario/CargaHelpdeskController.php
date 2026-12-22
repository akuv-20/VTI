<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Services\CargaHelpdesk;
use App\Services\GlpiApi;
use App\Services\GlpiApiException;
use App\Services\MigracionGlpi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Migración GLPI → Cargar a Helpdesk (provisorio). Ver CargaHelpdesk.
 */
class CargaHelpdeskController extends Controller
{
    private const GRUPOS = [
        'todos'       => 'Todos',
        'pendiente'   => 'Todavía reportan',
        'sin_reporte' => 'Sin reportar',
        'no_migrar'   => 'No se migran',
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, MigracionGlpi $mig, CargaHelpdesk $svc)
    {
        if (!$mig->origen()) return redirect()->route('inventario.migracion.index');

        $grupo = array_key_exists((string) $request->input('grupo'), self::GRUPOS) ? $request->input('grupo') : 'todos';
        $error = null;
        $filas = $destinos = collect();
        $ubicaciones = [];
        $conteos = array_fill_keys(array_keys(self::GRUPOS), 0);

        try {
            $mig->sincronizar();
            $candidatos = $svc->candidatos();
            $conteos    = array_merge($conteos, $candidatos->countBy('estado')->all(), ['todos' => $candidatos->count()]);
            $filas      = $svc->preparar($grupo === 'todos' ? $candidatos : $candidatos->where('estado', $grupo)->values());
            $ubicaciones = $svc->ubicaciones();
            $destinos   = $svc->ubicacionesHelpdesk();
        } catch (\Throwable $e) {
            report($e);
            $error = 'No se pudieron leer los dos GLPI: no se puede preparar la carga ahora.';
        }

        return view('inventario.migracion_cargar', [
            'mig'         => $mig,
            'error'       => $error,
            'grupos'      => self::GRUPOS,
            'grupo'       => $grupo,
            'conteos'     => $conteos,
            'filas'       => $filas,
            'ubicaciones' => $ubicaciones,
            'destinos'    => $destinos,
            'maximo'      => CargaHelpdesk::MAXIMO,
            'tanda'       => CargaHelpdesk::TANDA,
            'falta'       => match (true) {
                !GlpiApi::configurada()            => 'config',
                !$request->user()->glpi_api_token  => 'token',
                default                             => null,
            },
        ]);
    }

    /**
     * Carga una tanda y responde en JSON qué pasó con cada equipo; la pantalla
     * sigue con la próxima. La primera (`inicio`) guarda las ubicaciones y
     * vuelve a leer los dos GLPI.
     */
    public function cargar(Request $request, MigracionGlpi $mig, CargaHelpdesk $svc)
    {
        $datos = $request->validate([
            'equipos'     => ['required', 'array', 'max:' . CargaHelpdesk::TANDA],
            'equipos.*'   => ['integer'],
            'inicio'      => ['nullable', 'boolean'],
            'ubicacion'   => ['nullable', 'array'],
            'ubicacion.*' => ['nullable', 'integer', 'min:0'],
        ], [
            'equipos.required' => 'Marca al menos un equipo.',
        ]);

        $detener = fn(string $motivo, array $r = []) => response()->json($r + ['ok' => [], 'errores' => (object) [], 'sinCatalogo' => []] + ['detener' => $motivo]);

        $token = $request->user()->glpi_api_token;
        if (!$token || !GlpiApi::configurada()) {
            return $detener('Falta tu token de Helpdesk (o el App-Token en Admin → Configuración).');
        }

        // Dos envíos a la vez cargarían lo mismo dos veces.
        $candado = Cache::lock('carga_helpdesk_lock', 180);
        if (!$candado->get()) return $detener('Ya hay una carga en curso: espera a que termine.');

        @set_time_limit(180);
        try {
            if ($request->boolean('inicio')) {
                $elegidas = [];
                foreach (array_keys($svc->ubicaciones()) as $u) {
                    if (isset($datos['ubicacion'][md5($u)])) $elegidas[$u] = (int) $datos['ubicacion'][md5($u)];
                }
                if ($elegidas) $svc->guardarUbicaciones($elegidas);

                // Con lo que hay ahora en los dos GLPI, no con lo de hace cinco minutos.
                $mig->sincronizar(forzar: true);
            }

            $pedidos = collect($datos['equipos'])->map(fn($id) => (int) $id);
            $equipos = $svc->candidatos()->whereIn('id', $pedidos)->values();
            $r = $equipos->isEmpty()
                ? ['ok' => [], 'errores' => [], 'sinCatalogo' => [], 'corte' => null]
                : $svc->cargar(new GlpiApi($token), $equipos, $request->user()->name);
        } catch (\Throwable $e) {
            report($e);
            return $detener('No se pudieron leer los dos GLPI. ' . class_basename($e));
        } finally {
            $candado->release();
        }

        foreach ($pedidos->diff($equipos->pluck('id')) as $id) {
            $r['errores'][$id] = 'Ya está en Helpdesk o ya no está en el GLPI viejo.';
        }
        $corte = $r['corte'];
        unset($r['corte']);
        $r['errores'] = (object) $r['errores'];

        if (!$corte) return response()->json($r + ['detener' => null]);

        if ($corte instanceof GlpiApiException && $corte->esTokenInvalido()) {
            $request->user()->forceFill(['glpi_api_token' => null])->save();
        }

        return $detener(match (true) {
            !$corte instanceof GlpiApiException => GlpiApi::motivoConexion($corte),
            $corte->esTokenInvalido()           => 'Helpdesk ya no reconoce tu token: ingresa uno nuevo en Asignación rápida.',
            $corte->esFaltaDePermiso()          => 'Tu perfil de Helpdesk no puede crear equipos.',
            default                              => $corte->getMessage(),
        }, $r);
    }
}
