<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Secciones del menú que se recorren con pestañas (config/pestanas.php).
 *
 * El menú lateral pregunta por la URL de la sección (la primera pestaña que el
 * usuario puede abrir) y si está activa; el layout pregunta qué barra de
 * pestañas corresponde a la ruta actual.
 */
class Pestanas
{
    /** Pestañas de una sección que el usuario actual puede abrir. */
    public static function permitidas(string $clave): Collection
    {
        $user = auth()->user();
        if (!$user) return collect();

        return collect(config("pestanas.{$clave}.tabs", []))
            ->filter(fn ($t) => Route::has($t['ruta']))
            ->filter(fn ($t) => isset($t['gate']) ? $user->can($t['gate']) : $user->tieneAcceso($t['ruta']))
            ->values();
    }

    /** Destino de la entrada del menú; null si no puede abrir ninguna pestaña. */
    public static function url(string $clave): ?string
    {
        $t = self::permitidas($clave)->first();
        return $t ? route($t['ruta']) : null;
    }

    /** ¿La ruta actual pertenece a la sección? (para marcar el menú) */
    public static function activa(string $clave): bool
    {
        return self::coincide(Route::currentRouteName() ?? '', config("pestanas.{$clave}.menu", []));
    }

    /**
     * Barra para la ruta actual: [pestañas permitidas, índice de la activa],
     * o null si la ruta no tiene barra o al usuario le queda una sola pestaña.
     */
    public static function barra(): ?array
    {
        $ruta = Route::currentRouteName() ?? '';
        if ($ruta === '') return null;

        foreach (array_keys(config('pestanas', [])) as $clave) {
            $tabs = self::permitidas($clave);
            $activa = $tabs->search(fn ($t) => self::coincide($ruta, $t['activo'] ?? [$t['ruta']]));
            if ($activa === false) continue;

            return $tabs->count() > 1 ? ['tabs' => $tabs, 'activa' => $activa] : null;
        }
        return null;
    }

    private static function coincide(string $ruta, array $patrones): bool
    {
        foreach ($patrones as $p) {
            if (Str::is($p, $ruta)) return true;
        }
        return false;
    }
}
