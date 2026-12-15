<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModulo
{
    /** Prefijos de ruta que no requieren comprobación de módulo */
    // 'inventario.elegir.' es el selector de dominio: se protege con el gate
    // can:acceso_inventario, no por prefijo de módulo (ningún módulo lo declara).
    // 'inventario.todos.' es el inventario único (todos los dominios): mismo gate,
    // y cada controlador muestra solo los equipos de los dominios permitidos.
    // 'creacion_rapida.' son endpoints auxiliares (crear usuario/ubicación/marca/aparato
    // al vuelo desde los formularios): se protegen en el propio controlador.
    // 'buscar' es la búsqueda de la paleta Ctrl+K: filtra por módulo en el controlador.
    // 'vistas_guardadas.' son las vistas de cada usuario; el controlador exige acceso al listado.
    // 'notificaciones.' es la campana: cada usuario ve solo las suyas.
    private const BYPASS = ['admin.', 'inventario.elegir.', 'inventario.todos.', 'creacion_rapida.', 'buscar', 'vistas_guardadas.', 'notificaciones.', 'preferencias.', 'login', 'logout', 'register', 'password.', 'verification.'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Sin usuario autenticado → dejar pasar (el middleware auth ya protege)
        if (!$user) {
            return $next($request);
        }

        // Usuario inactivo → desloguear
        if (!$user->activo) {
            auth()->logout();
            return redirect()->route('login')->withErrors(['email' => 'Tu cuenta está desactivada.']);
        }

        $routeName = $request->route()?->getName() ?? '';

        // Rutas excluidas de comprobación
        foreach (self::BYPASS as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return $next($request);
            }
        }

        // Rutas sin nombre o raíz → pasar
        if (!$routeName || $routeName === 'home' || $routeName === 'dashboard') {
            return $next($request);
        }

        if (!$user->tieneAcceso($routeName)) {
            abort(403, 'No tienes permiso para acceder a este módulo.');
        }

        return $next($request);
    }
}
