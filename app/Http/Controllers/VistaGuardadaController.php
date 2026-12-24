<?php

namespace App\Http\Controllers;

use App\Models\VistaGuardada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Guardar y borrar vistas de las tablas vivas. Cada vista es del usuario que
 * la creó; la ruta está en el BYPASS de CheckModulo y aquí se exige que el
 * usuario tenga acceso al listado al que apunta.
 */
class VistaGuardadaController extends Controller
{
    private const MAXIMO_POR_LISTADO = 12;

    public function store(Request $request)
    {
        $datos = $request->validate([
            'ruta'     => ['required', 'string', 'max:120'],
            'nombre'   => ['required', 'string', 'max:60'],
            'consulta' => ['nullable', 'string', 'max:1000'],
        ]);
        $user = $request->user();
        // Las del inventario único no son de un módulo: su permiso es el gate.
        $puede = $user->tieneAcceso($datos['ruta'])
            || (str_starts_with($datos['ruta'], 'inventario.todos.') && $user->can('acceso_inventario'));
        abort_unless(Route::has($datos['ruta']) && $puede, 403);

        // Sin la página: la vista guarda filtros, no en qué página se estaba.
        parse_str(ltrim((string) ($datos['consulta'] ?? ''), '?'), $q);
        unset($q['page']);
        $q = array_filter($q, fn($v) => $v !== '' && $v !== null);
        ksort($q);

        $mias = VistaGuardada::where('user_id', $user->id)->where('ruta', $datos['ruta']);
        if ((clone $mias)->count() >= self::MAXIMO_POR_LISTADO) {
            return response()->json(['mensaje' => 'Ya tienes ' . self::MAXIMO_POR_LISTADO . ' vistas en este listado: borra alguna primero.'], 422);
        }

        $vista = VistaGuardada::updateOrCreate(
            ['user_id' => $user->id, 'ruta' => $datos['ruta'], 'nombre' => trim($datos['nombre'])],
            ['consulta' => http_build_query($q)],
        );

        return response()->json(['id' => $vista->id, 'nombre' => $vista->nombre, 'url' => $vista->url()]);
    }

    public function destroy(Request $request, VistaGuardada $vista)
    {
        abort_unless($vista->user_id === $request->user()->id, 403);
        $vista->delete();

        return response()->json(['ok' => true]);
    }
}
