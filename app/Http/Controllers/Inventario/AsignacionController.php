<?php

namespace App\Http\Controllers\Inventario;

use App\Services\AsignacionEquipos;
use App\Services\AsignacionTickets;
use App\Services\DominioInventario;
use App\Services\GlpiApi;
use App\Services\GlpiApiException;
use App\Services\InventarioUnificado;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

/**
 * Inventario TI → Asignación rápida: usuarios de Entra ID a los equipos de
 * Helpdesk, con sugerencias. Escribe en GLPI por la API con el token personal
 * de quien asigna (queda a su nombre en el historial del equipo).
 */
class AsignacionController extends BaseController
{
    public function index(Request $request, AsignacionEquipos $svc)
    {
        if ($vista = $this->exigirToken()) return $vista;

        $dominioSel = $this->filtroDominio($request);
        $asignado   = in_array($request->input('asignado'), ['sin', 'con', 'todos'], true) ? $request->input('asignado') : 'sin';
        $q          = trim((string) $request->input('q', ''));

        $todos = $svc->equipos();
        $conteosDominio = ['' => $todos->count(), InventarioUnificado::SIN_DOMINIO => 0];
        foreach ($todos as $e) {
            $k = $e->dominio ?? InventarioUnificado::SIN_DOMINIO;
            $conteosDominio[$k] = ($conteosDominio[$k] ?? 0) + 1;
        }

        $delDominio = InventarioUnificado::buscar(InventarioUnificado::delDominio($todos, $dominioSel), $q);
        $conteos = [
            'sin'   => $delDominio->where('users_id', 0)->count(),
            'con'   => $delDominio->where('users_id', '>', 0)->count(),
            'todos' => $delDominio->count(),
        ];
        $lista = match ($asignado) {
            'sin'   => $delDominio->where('users_id', 0),
            'con'   => $delDominio->where('users_id', '>', 0),
            default => $delDominio,
        };
        // Los que tienen un login reconocible primero (el de Helpdesk o, si viene
        // vacío, el del GLPI viejo): son los que se resuelven con un clic.
        $anteriores = $svc->anteriores();
        $lista = $lista->sortBy(fn($e) => (AsignacionEquipos::login(AsignacionEquipos::alternativo($e, $anteriores[$e->id] ?? null)[0]) === '' ? '1' : '0') . strtoupper($e->nombre_equipo))->values();

        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $filas  = new LengthAwarePaginator($lista->forPage($pagina, 25)->values(), $lista->count(), 25, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]);

        $errorEntra  = null;
        $sugerencias = [];
        try {
            foreach ($filas as $e) {
                $sugerencias[$e->id] = $svc->sugerencias($e, $anteriores[$e->id] ?? null);
            }
        } catch (\Throwable $ex) {
            report($ex);
            $errorEntra = 'No se pudo leer Entra ID: sin sugerencias por ahora. ' . $ex->getMessage();
        }

        return view('inventario.asignacion', [
            'fuente'         => $svc->fuente(),
            'dominioSel'     => $dominioSel,
            'conteosDominio' => $conteosDominio,
            'asignado'       => $asignado,
            'conteos'        => $conteos,
            'q'              => $q,
            'filas'          => $filas,
            'sugerencias'    => $sugerencias,
            'anteriores'     => $anteriores,
            'errorEntra'     => $errorEntra,
            'erroresGlpi'    => app(InventarioUnificado::class)->errores(),
        ]);
    }

    /** Búsqueda en Entra ID para el selector (JSON). */
    public function usuarios(Request $request, AsignacionEquipos $svc)
    {
        try {
            return response()->json($svc->buscar((string) $request->query('q', '')));
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => 'No se pudo consultar Entra ID.'], 503);
        }
    }

    public function asignar(Request $request, int $id, AsignacionEquipos $svc)
    {
        $datos = $request->validate(['entra_id' => ['required', 'string', 'max:64']]);

        $token = $request->user()->glpi_api_token;
        if (!$token || !GlpiApi::configurada()) {
            return response()->json(['error' => 'Falta tu token de GLPI: recarga la página para ingresarlo.'], 422);
        }

        try {
            $r = $svc->asignar(new GlpiApi($token), $id, $datos['entra_id']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (GlpiApiException $e) {
            report($e);
            $msg = match (true) {
                $e->esTokenInvalido()   => 'GLPI ya no reconoce tu token. Recarga la página para ingresar uno nuevo.',
                $e->esFaltaDePermiso()  => 'Tu perfil de GLPI no puede ' . (str_contains($e->getMessage(), 'User') ? 'crear usuarios' : 'modificar equipos') . '.',
                default                 => 'GLPI rechazó el cambio: ' . $e->getMessage(),
            };
            if ($e->esTokenInvalido()) {
                $request->user()->forceFill(['glpi_api_token' => null])->save();
            }
            return response()->json(['error' => $msg], 422);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => 'No se pudo conectar con GLPI.'], 503);
        }

        return response()->json([
            'ok'      => true,
            'creado'  => $r['creado'],
            'usuario' => $r['usuario'],
        ]);
    }

    /** Igual que en Licencias: el token debe ser del propio usuario. */
    public function guardarToken(Request $request)
    {
        $request->validate(['token' => 'required|string|min:20|max:100']);

        $glpi = $this->usuarioGlpi();
        if (!$glpi) {
            return back()->withErrors(['token' => 'Tu correo no corresponde a ningún usuario de Helpdesk.']);
        }

        $token = trim($request->input('token'));
        try {
            $dueno = (new GlpiApi($token))->idUsuario();
        } catch (GlpiApiException $e) {
            return back()->withErrors(['token' => $e->esTokenInvalido()
                ? 'GLPI no reconoce ese token. Revisa que lo hayas copiado completo y que hayas guardado los cambios en GLPI después de regenerarlo.'
                : $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['token' => 'No se pudo conectar con GLPI.']);
        }

        if ($dueno !== $glpi['id']) {
            return back()->withErrors(['token' => 'Ese token pertenece a otro usuario de GLPI. Debes usar el tuyo.']);
        }

        $usuario = $request->user();
        $usuario->glpi_api_token = $token;
        $usuario->save();

        return redirect()->route('inventario.asignacion.index')->with('success', 'Token de GLPI guardado. Ya puedes asignar equipos.');
    }

    private function exigirToken()
    {
        if (!GlpiApi::configurada()) {
            return redirect()->route('inventario.todos.equipos')->with('error', 'Falta el App-Token de la API de GLPI en Admin → Configuración.');
        }

        if (auth()->user()->glpi_api_token) return null;

        $glpi = rescue(fn() => $this->usuarioGlpi(), null, false);

        return view('asistencia.asignacion_token', [
            'glpi'        => $glpi ?? ['nombre' => auth()->user()->name],
            'urlGlpi'     => GlpiApi::urlWeb(),
            'accionToken' => route('inventario.asignacion.token'),
            'titulo'      => 'Asignación rápida',
            'icono'       => 'bi-person-plus',
            'usoToken'    => 'En el historial de cada equipo de Helpdesk, las asignaciones quedan a tu nombre.',
        ]);
    }

    private function usuarioGlpi(): ?array
    {
        $usuario = auth()->user();

        return Cache::remember("asignacion_glpi_usuario_{$usuario->id}", 300,
            fn() => (new AsignacionTickets())->usuarioPorCorreo($usuario->email));
    }
}
