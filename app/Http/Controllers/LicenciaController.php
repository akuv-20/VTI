<?php

namespace App\Http\Controllers;

use App\Services\AsignacionTickets;
use App\Services\GlpiApi;
use App\Services\GlpiApiException;
use App\Services\LicenciasGlpi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Inventario TI → Licencias: registro de las licencias compradas (FortiGate,
 * Bitdefender, Microsoft…) con su cantidad, plazo, proveedor y documentos.
 *
 * Todo se guarda en el módulo de licencias del GLPI de Unifrutti: se lee de
 * su base y se escribe por su API con el token personal de quien opera (el
 * mismo que usa Asignación), así el historial de GLPI dice quién lo hizo.
 * Además del módulo en VTI, el perfil de GLPI debe poder editar licencias.
 */
class LicenciaController extends Controller
{
    public function __construct(private LicenciasGlpi $servicio) {}

    /* ── Pantallas ────────────────────────────────────────────────────────── */

    public function index()
    {
        try {
            $licencias = $this->servicio->listado();
        } catch (\Throwable $e) {
            report($e);
            return view('licencias.aviso', ['detalle' => $e->getMessage()]);
        }

        $resumen = [
            'total'      => $licencias->count(),
            'vigente'    => $licencias->where('estado', 'vigente')->count(),
            'por_vencer' => $licencias->where('estado', 'por_vencer')->count(),
            'vencida'    => $licencias->where('estado', 'vencida')->count(),
            'perpetua'   => $licencias->where('estado', 'perpetua')->count(),
            'proxima'    => $licencias->whereIn('estado', ['por_vencer', 'vigente'])->first(),
        ];

        return view('licencias.index', [
            'licencias'   => $licencias,
            'resumen'     => $resumen,
            'fabricantes' => $licencias->pluck('fabricante')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'ubicaciones' => $licencias->pluck('ubicacion_ruta')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'puedeEscribir' => $this->puedeEscribir(),
        ]);
    }

    public function show(int $licencia)
    {
        $l = $this->buscar($licencia);

        return view('licencias.show', [
            'l'             => $l,
            'urlGlpi'       => LicenciasGlpi::urlGlpi($l['id']),
            'puedeEscribir' => $this->puedeEscribir(),
        ]);
    }

    public function create(Request $request)
    {
        if ($r = $this->exigirToken()) return $r;

        $base = null;
        // Renovar: el formulario parte con los datos de la licencia anterior
        // y el nuevo período empieza donde terminaba ese.
        if ($request->filled('renovar')) {
            $base = $this->buscar((int) $request->input('renovar'));
            $inicio = $base['vence'] ? Carbon::parse($base['vence']) : Carbon::today();
            $base = array_merge($base, [
                'id'         => null,
                'renueva'    => $base['id'],
                'inicio'     => $inicio->toDateString(),
                'compra'     => null,
                'vence'      => $base['meses'] ? $inicio->copy()->addMonths($base['meses'])->toDateString() : null,
                'costo'      => null,
                'orden'      => null,
                'factura'    => null,
                'comentario' => trim("Renovación de la licencia #{$base['id']}.\n" . ($base['comentario'] ?? '')),
            ]);
        }

        return $this->formulario($base);
    }

    public function edit(int $licencia)
    {
        if ($r = $this->exigirToken()) return $r;

        return $this->formulario($this->buscar($licencia));
    }

    /* ── Acciones ─────────────────────────────────────────────────────────── */

    public function store(Request $request)
    {
        if ($r = $this->exigirToken()) return $r;

        $datos = $this->validar($request);

        return $this->escribir(function (GlpiApi $api) use ($datos, $request) {
            $id = $this->servicio->guardar($api, $datos, null, $request->file('documento'));

            return redirect()->route('licencias.show', $id)->with('success', 'Licencia registrada en GLPI.');
        });
    }

    public function update(Request $request, int $licencia)
    {
        if ($r = $this->exigirToken()) return $r;

        $actual = $this->buscar($licencia);
        $datos  = $this->validar($request);

        return $this->escribir(function (GlpiApi $api) use ($datos, $actual, $request) {
            $this->servicio->guardar($api, $datos, $actual, $request->file('documento'));

            return redirect()->route('licencias.show', $actual['id'])->with('success', 'Cambios guardados en GLPI.');
        });
    }

    /** Sube un documento suelto (certificado, factura) a una licencia existente. */
    public function documento(Request $request, int $licencia)
    {
        if ($r = $this->exigirToken()) return $r;

        $l = $this->buscar($licencia);
        $request->validate(['documento' => 'required|' . self::REGLA_ARCHIVO]);

        return $this->escribir(function (GlpiApi $api) use ($l, $request) {
            $archivo = $request->file('documento');
            $api->subirDocumento($archivo->getRealPath(), $archivo->getClientOriginalName(), 'SoftwareLicense', $l['id'],
                $l['nombre'] . ' — ' . $archivo->getClientOriginalName());

            return back()->with('success', 'Documento adjuntado en GLPI.');
        });
    }

    /** Manda la licencia a la papelera de GLPI (se puede restaurar desde allá). */
    public function destroy(int $licencia)
    {
        if ($r = $this->exigirToken()) return $r;

        $l = $this->buscar($licencia);

        return $this->escribir(function (GlpiApi $api) use ($l) {
            $api->eliminar('SoftwareLicense', $l['id']);

            return redirect()->route('licencias.index')->with('success', "«{$l['nombre']}» quedó en la papelera de GLPI.");
        });
    }

    /** Buscador de productos para el formulario (JSON). */
    public function productos(Request $request)
    {
        try {
            return response()->json($this->servicio->buscarProductos((string) $request->query('q', '')));
        } catch (\Throwable $e) {
            report($e);
            return response()->json([], 503);
        }
    }

    /* ── Token personal ───────────────────────────────────────────────────── */

    public function guardarToken(Request $request)
    {
        $request->validate(['token' => 'required|string|min:20|max:100']);

        $glpi = $this->usuarioGlpi();
        if (!$glpi) {
            return back()->withErrors(['token' => 'Tu correo no corresponde a ningún usuario del GLPI de Unifrutti.']);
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
            return back()->withErrors(['token' => 'No se pudo conectar con GLPI: ' . $e->getMessage()]);
        }

        if ($dueno !== $glpi['id']) {
            return back()->withErrors(['token' => 'Ese token pertenece a otro usuario de GLPI. Debes usar el tuyo.']);
        }

        $usuario = auth()->user();
        $usuario->glpi_api_token = $token;
        $usuario->save();

        return redirect()->route('licencias.index')->with('success', 'Token de GLPI guardado. Ya puedes registrar licencias.');
    }

    /* ── Apoyo ────────────────────────────────────────────────────────────── */

    private const REGLA_ARCHIVO = 'file|max:15360|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,txt,zip';

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'producto'   => 'required|string|max:255',
            'fabricante' => 'nullable|string|max:255',
            'nombre'     => 'required|string|max:255',
            'tipo'       => 'nullable|string|max:255',
            'cantidad'   => 'required|integer|min:1|max:1000000',
            'serial'     => 'nullable|string|max:255',
            'contrato'   => 'nullable|string|max:255',
            // Solo ubicaciones que ya existen en GLPI: el árbol se mantiene allá.
            'ubicacion'  => ['nullable', 'integer', function ($campo, $valor, $falla) {
                if (!array_key_exists((int) $valor, $this->servicio->catalogos()['ubicaciones'])) $falla('La ubicación no existe en GLPI.');
            }],
            'inicio'     => 'nullable|date',
            'compra'     => 'nullable|date',
            'perpetua'   => 'boolean',
            'vence'      => 'nullable|date|after_or_equal:inicio|required_unless:perpetua,1',
            'proveedor'  => 'nullable|string|max:255',
            'costo'      => 'nullable|numeric|min:0|max:9999999999',
            'orden'      => 'nullable|string|max:255',
            'factura'    => 'nullable|string|max:255',
            'comentario' => 'nullable|string|max:5000',
            'documento'  => 'nullable|' . self::REGLA_ARCHIVO,
        ], [
            'vence.required_unless' => 'Indica el vencimiento o marca «Sin vencimiento».',
            'vence.after_or_equal'  => 'El vencimiento no puede ser anterior al inicio.',
        ], [
            'producto' => 'producto', 'nombre' => 'nombre', 'cantidad' => 'cantidad', 'vence' => 'vencimiento',
        ]);

        if (!empty($datos['perpetua'])) $datos['vence'] = null;

        return $datos;
    }

    private function formulario(?array $l)
    {
        try {
            $catalogos = $this->servicio->catalogos();
        } catch (\Throwable $e) {
            report($e);
            return view('licencias.aviso', ['detalle' => $e->getMessage()]);
        }

        return view('licencias.form', ['l' => $l] + $catalogos);
    }

    private function buscar(int $id): array
    {
        try {
            $l = $this->servicio->detalle($id);
        } catch (\Throwable $e) {
            report($e);
            abort(503, 'No se pudo leer GLPI: ' . $e->getMessage());
        }
        abort_if(!$l, 404, 'La licencia no existe en GLPI (o está en la papelera).');

        return $l;
    }

    /** Escribe en GLPI y traduce sus errores a mensajes del formulario. */
    private function escribir(\Closure $trabajo)
    {
        try {
            return $trabajo(new GlpiApi(auth()->user()->glpi_api_token));
        } catch (GlpiApiException $e) {
            report($e);
            $mensaje = match (true) {
                $e->esTokenInvalido()   => 'GLPI rechazó tu token personal (¿lo regeneraste?). Vuelve a ingresarlo.',
                $e->esFaltaDePermiso()  => 'Tu perfil de GLPI no tiene permiso para esta operación (licencias, software, proveedores o documentos). Pide a un administrador de GLPI que te lo dé.',
                default                 => $e->getMessage(),
            };
            if ($e->esTokenInvalido()) {
                $usuario = auth()->user();
                $usuario->glpi_api_token = null;
                $usuario->save();
            }
            return back()->withInput()->with('error', $mensaje);
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', 'No se pudo conectar con GLPI: ' . $e->getMessage());
        }
    }

    private function puedeEscribir(): bool
    {
        return GlpiApi::configurada() && (bool) auth()->user()->glpi_api_token;
    }

    /** null si puede escribir; si no, la pantalla que pide el token. */
    private function exigirToken()
    {
        if (!GlpiApi::configurada()) {
            return redirect()->route('licencias.index')->with('error', 'Falta el App-Token de la API de GLPI en Admin → Configuración.');
        }

        if (auth()->user()->glpi_api_token) return null;

        $glpi = rescue(fn() => $this->usuarioGlpi(), null, false);

        return view('asistencia.asignacion_token', [
            'glpi'        => $glpi ?? ['nombre' => auth()->user()->name],
            'urlGlpi'     => GlpiApi::urlWeb(),
            'accionToken' => route('licencias.token'),
            'titulo'      => 'Licencias',
            'icono'       => 'bi-key',
            'usoToken'    => 'En el historial de GLPI, las licencias que registres quedan a tu nombre.',
        ]);
    }

    private function usuarioGlpi(): ?array
    {
        $usuario = auth()->user();

        return Cache::remember("asignacion_glpi_usuario_{$usuario->id}", 300,
            fn() => (new AsignacionTickets())->usuarioPorCorreo($usuario->email));
    }
}
