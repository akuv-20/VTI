<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use App\Services\Notificaciones;
use Illuminate\Http\Request;

/**
 * La campana del topbar. Cada quien ve solo las suyas; las rutas están en el
 * BYPASS de CheckModulo porque no pertenecen a ningún módulo.
 */
class NotificacionController extends Controller
{
    private const RECIENTES = 25;

    /** Las últimas y el total sin leer. `desde` = id más alto que ya tiene la página. */
    public function index(Request $request)
    {
        // Respaldo por si el scheduler no está corriendo.
        Notificaciones::revisarSiHaceFalta();

        $user = $request->user();
        $items = Notificacion::where('user_id', $user->id)->latest('id')->limit(self::RECIENTES)->get()
            ->map(fn($n) => [
                'id'      => $n->id,
                'titulo'  => $n->titulo,
                'detalle' => $n->detalle,
                'icono'   => $n->icono,
                'tono'    => $n->tono,
                'leida'   => $n->leida_en !== null,
                'hace'    => $n->created_at->locale('es')->diffForHumans(),
                'url'     => $n->url ? route('notificaciones.ir', $n) : null,
            ]);

        return response()->json([
            'no_leidas' => Notificacion::where('user_id', $user->id)->noLeidas()->count(),
            'items'     => $items,
        ]);
    }

    /** Marca como leída y lleva a su pantalla (sirve también en otra pestaña). */
    public function ir(Request $request, Notificacion $notificacion)
    {
        abort_unless($notificacion->user_id === $request->user()->id, 404);
        if (!$notificacion->leida_en) $notificacion->update(['leida_en' => now()]);

        // Las internas se guardan relativas (el scheduler no sabe el dominio); las de GLPI, completas.
        if (!$notificacion->url) return back();

        return str_starts_with($notificacion->url, '/') ? redirect()->to($notificacion->url) : redirect()->away($notificacion->url);
    }

    public function leerTodas(Request $request)
    {
        Notificacion::where('user_id', $request->user()->id)->noLeidas()->update(['leida_en' => now()]);

        return response()->json(['ok' => true]);
    }
}
