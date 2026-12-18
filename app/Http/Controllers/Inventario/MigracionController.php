<?php

namespace App\Http\Controllers\Inventario;

use App\Http\Controllers\Controller;
use App\Models\MigracionGlpiEquipo;
use App\Services\GlpiApi;
use App\Services\GlpiApiException;
use App\Services\MigracionGlpi;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            'vivo_en_viejo' => $mig->vivosEnViejo($equipos),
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
            // Papelera del GLPI viejo: falta config (App-Token), falta el token de la persona, o lista.
            'papelera'     => match (true) {
                !GlpiApi::configurada('verfrut')            => 'sin_config',
                !$request->user()->glpi_viejo_api_token     => 'sin_token',
                default                                      => 'lista',
            },
            'botables'     => $mig->vivosEnViejo($equipos)->filter(fn($e) => MigracionGlpi::sePuedeBotar($e))->count(),
            'urlViejo'     => GlpiApi::urlWeb('verfrut'),
        ]);
    }

    /**
     * Manda a la papelera del GLPI viejo un equipo (`equipo`) o todos los que
     * se pueden (`todos`). Antes vuelve a leer los dos GLPI, para no botar
     * nada con datos de hace cinco minutos.
     */
    public function papelera(Request $request, MigracionGlpi $mig)
    {
        $datos = $request->validate([
            'equipo' => ['nullable', 'integer'],
            'todos'  => ['nullable', 'boolean'],
        ]);

        $token = $request->user()->glpi_viejo_api_token;
        if (!$token || !GlpiApi::configurada('verfrut')) {
            return back()->with('error', 'Falta tu token de ' . parse_url(GlpiApi::urlApi('verfrut'), PHP_URL_HOST) . ' (o el App-Token en Admin → Configuración).');
        }

        try {
            $mig->sincronizar(forzar: true);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'No se pudo revisar los GLPI antes de borrar: ' . $e->getMessage());
        }

        $candidatos = $mig->vivosEnViejo($mig->equipos());
        if (!empty($datos['equipo'])) {
            $candidatos = $candidatos->where('id', (int) $datos['equipo']);
        } elseif (empty($datos['todos'])) {
            return back()->with('error', 'No se indicó qué mandar a la papelera.');
        }
        $candidatos = $candidatos->filter(fn($e) => MigracionGlpi::sePuedeBotar($e));
        if ($candidatos->isEmpty()) {
            return back()->with('error', 'No hay nada que mandar a la papelera: ya no está vivo en el GLPI viejo o no coincide por serial ni UUID.');
        }

        @set_time_limit(300);   // cientos de equipos: varias llamadas de a 25
        try {
            $r = $mig->mandarAPapelera(new GlpiApi($token, 'verfrut'), $candidatos);
        } catch (GlpiApiException $e) {
            report($e);
            if ($e->esAppTokenMalo()) return back()->with('error', $this->msgAppTokenMalo($e));
            if ($e->esTokenInvalido()) {
                $request->user()->forceFill(['glpi_viejo_api_token' => null])->save();
                return back()->with('error', 'El GLPI viejo ya no reconoce tu token: ingresa uno nuevo.');
            }
            return back()->with('error', $e->esFaltaDePermiso()
                ? 'Tu perfil en el GLPI viejo no puede eliminar equipos.'
                : 'GLPI rechazó el borrado: ' . $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', GlpiApi::motivoConexion($e, 'verfrut'));
        }

        $n = count($r['ok']);
        $msg = match (true) {
            $n === 1 && !$r['errores'] => "{$r['ok'][0]} quedó en la papelera del GLPI viejo.",
            default                    => "{$n} " . ($n === 1 ? 'equipo quedó' : 'equipos quedaron') . ' en la papelera del GLPI viejo.',
        };
        if ($r['errores']) {
            $detalle = collect($r['errores'])->take(5)->map(fn($m, $nombre) => "{$nombre}: {$m}")->implode(' · ');
            return back()->with($n ? 'warning' : 'error', ($n ? $msg . ' ' : '') . count($r['errores']) . " no se pudieron: {$detalle}");
        }

        return back()->with('success', $msg . ' Se pueden restaurar desde la papelera de allá.');
    }

    /**
     * Guarda el token personal del GLPI viejo, comprobando que sea de quien
     * está conectado: su correo o su nombre deben coincidir con el dueño del
     * token en ese GLPI (los usuarios de allá no se llaman como en Helpdesk).
     */
    public function guardarToken(Request $request, MigracionGlpi $mig)
    {
        $request->validate(['token_viejo' => 'required|string|min:20|max:100'], [], ['token_viejo' => 'token']);
        $token = trim($request->input('token_viejo'));

        try {
            $dueno = (new GlpiApi($token, 'verfrut'))->idUsuario();
        } catch (GlpiApiException $e) {
            return back()->withErrors(['token_viejo' => match (true) {
                $e->esAppTokenMalo()  => $this->msgAppTokenMalo($e),
                $e->esTokenInvalido() => 'El GLPI viejo no reconoce ese token. Revisa que esté completo y que hayas guardado los cambios en GLPI después de generarlo.',
                default               => $e->getMessage(),
            }]);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['token_viejo' => GlpiApi::motivoConexion($e, 'verfrut')]);
        }

        if (!$this->esDeLaPersona($mig, $dueno, $request->user())) {
            return back()->withErrors(['token_viejo' => 'Ese token pertenece a otro usuario del GLPI viejo. Debes usar el tuyo.']);
        }

        $request->user()->forceFill(['glpi_viejo_api_token' => $token])->save();

        return back()->with('success', 'Token del GLPI viejo guardado. Ya puedes mandar equipos a la papelera desde aquí.');
    }

    private function msgAppTokenMalo(GlpiApiException $e): string
    {
        $host = parse_url(GlpiApi::urlApi('verfrut'), PHP_URL_HOST);

        // El texto de GLPI va al final: en el de la IP dice cuál es la que rechaza.
        $glpi = Str::after($e->getMessage(), '»: ');

        return ($e->codigoGlpi === 'ERROR_NOT_ALLOWED_IP'
            ? "El cliente de API de {$host} no permite la IP de este servidor. No es tu token: un admin debe quitarle la restricción de IP en GLPI (Configuración → General → API) o pegar el App-Token de un cliente sin restricción en Admin → Configuración → «BD GLPI»."
            : "{$host} rechaza el App-Token guardado en Admin → Configuración → «BD GLPI». No es tu token: un admin debe pegar ahí el App-Token correcto.")
            . " (GLPI: {$glpi})";
    }

    private function esDeLaPersona(MigracionGlpi $mig, int $glpiId, $usuario): bool
    {
        $cx = $mig->origen()?->conexion();
        if (!$cx || $glpiId <= 0) return false;

        $g      = DB::connection($cx);
        $u      = $g->table('glpi_users')->where('id', $glpiId)->first(['name', 'firstname', 'realname']);
        if (!$u) return false;
        $correos = $g->table('glpi_useremails')->where('users_id', $glpiId)->pluck('email')->map(fn($c) => mb_strtolower(trim($c)));

        $correo = mb_strtolower(trim((string) $usuario->email));
        $local  = strstr($correo, '@', true) ?: $correo;
        if ($correos->contains($correo) || $correos->contains(fn($c) => (strstr($c, '@', true) ?: $c) === $local)) return true;

        // Por nombre: todas las palabras de nombre y apellido de allá están en el de VTI.
        $norm    = fn($s) => preg_split('/\s+/', trim(Str::lower(Str::ascii((string) $s))), -1, PREG_SPLIT_NO_EMPTY);
        $palabras = array_merge($norm($u->firstname), $norm($u->realname));
        $deVti    = $norm($usuario->name);

        return count($palabras) >= 2 && !array_diff($palabras, $deVti);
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
