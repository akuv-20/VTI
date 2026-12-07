<?php

namespace App\Http\Controllers;

use App\Models\UsuarioTelefonico;
use App\Services\FichaPersona;
use App\Services\VinculoCuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UsuarioTelefonicoController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $buscar = $request->input('buscar');
        $usuarios = UsuarioTelefonico::when($buscar, fn($q) => $q->where('nombre', 'like', "%$buscar%"))
            ->orderBy('nombre')
            ->paginate(10)
            ->withQueryString();
        return view('usuarios_telefonicos.index', compact('usuarios', 'buscar'));
    }

    public function create()
    {
        return view('usuarios_telefonicos.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string',
        ]);

        UsuarioTelefonico::create($validated);

        return redirect()->route('usuarios_telefonicos.index')->with('success', 'Usuario telefónico creado exitosamente.');
    }

    /** Ficha 360°: lo local aquí; AD, Entra y GLPI llegan después, por bloques (ver bloque()). */
    public function show(UsuarioTelefonico $usuarios_telefonico)
    {
        $ficha = new FichaPersona($usuarios_telefonico);

        return view('usuarios_telefonicos.show', [
            'persona' => $usuarios_telefonico,
            'local'   => $ficha->local(),
            'cuenta'  => $ficha->cuentaAd(),
        ]);
    }

    /** Un bloque externo de la ficha, ya armado en HTML. Cada uno exige su permiso. */
    public function bloque(UsuarioTelefonico $usuarios_telefonico, string $bloque)
    {
        $ficha = new FichaPersona($usuarios_telefonico);

        $datos = match ($bloque) {
            'ad'          => $this->algunAd() ? $ficha->ad() : abort(403),
            'sugerencias' => $this->algunAd() ? $ficha->sugerencias() : abort(403),
            'entra'       => Gate::allows('acceso_entra') ? $ficha->entra() : abort(403),
            'glpi'        => Gate::allows('acceso_asistencia') ? $ficha->glpi() : abort(403),
            'linea'       => ['eventos' => array_merge($ficha->eventosLocales($ficha->local()), $ficha->eventosGlpi())],
            default       => abort(404),
        };

        // La cuenta de AD de otro dominio se ve solo con el permiso de ese dominio.
        if ($bloque === 'ad' && !empty($datos['cuenta']) && !FichaPersona::puedeVerAd($datos['cuenta']['conexion'])) abort(403);

        return view("usuarios_telefonicos._bloque_{$bloque}", ['persona' => $usuarios_telefonico, 'd' => $datos]);
    }

    /** Guarda (o quita, con los campos vacíos) el vínculo con sus cuentas. */
    public function vincular(Request $request, UsuarioTelefonico $usuarios_telefonico)
    {
        $datos = $request->validate([
            'correo'      => ['nullable', 'email', 'max:190'],
            // En arreglo: la expresión lleva «|», que en una regla de texto se tomaría como separador.
            'ad_sam'      => ['nullable', 'string', 'max:100', 'regex:/^[^"\/\\\\\[\]:;|=,+*?<>]+$/'],
            'ad_conexion' => ['nullable', 'required_with:ad_sam', 'in:' . implode(',', array_keys(FichaPersona::AD))],
        ]);
        if (empty($datos['ad_sam'])) $datos['ad_conexion'] = null;

        FichaPersona::olvidar($usuarios_telefonico);
        $usuarios_telefonico->forceFill([
            'correo'      => $datos['correo'] ? strtolower($datos['correo']) : null,
            'ad_sam'      => $datos['ad_sam'] ?? null,
            'ad_conexion' => $datos['ad_conexion'] ?? null,
        ])->save();
        FichaPersona::olvidar($usuarios_telefonico);

        $msj = $usuarios_telefonico->correo || $usuarios_telefonico->ad_sam ? 'Cuentas vinculadas.' : 'Se quitó el vínculo con sus cuentas.';

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'mensaje' => $msj])
            : redirect()->route('usuarios_telefonicos.show', $usuarios_telefonico)->with('success', $msj);
    }

    /**
     * Vinculación en lote: propone el correo de cada persona sin vínculo,
     * cruzando su nombre con AD. No guarda nada hasta confirmar.
     */
    public function vincularLote()
    {
        abort_unless($this->algunAd(), 403);
        set_time_limit(240);   // la primera lectura de cada dominio puede tardar; después queda en caché

        $conexiones = array_keys(array_filter(FichaPersona::AD, fn($a) => Gate::allows($a[0])));
        $conexiones = array_values(array_intersect($conexiones, array_keys((new \App\Services\ConsolidadoAd())->conexiones())));

        return view('usuarios_telefonicos.vincular_lote', [
            'p'          => (new VinculoCuentas())->propuesta($conexiones),
            'conexiones' => $conexiones,
        ]);
    }

    public function vincularLoteGuardar(Request $request)
    {
        abort_unless($this->algunAd(), 403);
        $datos = $request->validate([
            'vincular'   => ['array', 'max:2000'],
            'vincular.*' => ['nullable', 'email', 'max:190'],
        ]);

        $n = 0;
        foreach (array_filter($datos['vincular'] ?? []) as $id => $correo) {
            // Solo personas todavía sin vínculo: el lote no pisa lo hecho a mano.
            $p = UsuarioTelefonico::whereKey($id)->whereNull('correo')->whereNull('ad_sam')->first();
            if (!$p) continue;
            $p->forceFill(['correo' => strtolower($correo)])->save();
            FichaPersona::olvidar($p);
            $n++;
        }

        return redirect()->route('usuarios_telefonicos.vincular_lote')
            ->with('success', $n ? "Se vincularon {$n} persona(s) con su correo." : 'No se vinculó a nadie.');
    }

    private function algunAd(): bool
    {
        return collect(FichaPersona::AD)->contains(fn($a) => Gate::allows($a[0]));
    }

    public function edit(UsuarioTelefonico $usuarios_telefonico)
    {
        return view('usuarios_telefonicos.edit', compact('usuarios_telefonico'));
    }

    public function update(Request $request, UsuarioTelefonico $usuarios_telefonico)
    {
        $validated = $request->validate([
            'nombre' => 'required|string',
        ]);

        $usuarios_telefonico->update($validated);

        return redirect()->route('usuarios_telefonicos.index')->with('success', 'Usuario telefónico actualizado exitosamente.');
    }

    public function destroy(UsuarioTelefonico $usuarios_telefonico)
    {
        $usuarios_telefonico->delete();
        return redirect()->route('usuarios_telefonicos.index')->with('success', 'Usuario telefónico eliminado exitosamente.');
    }
}
