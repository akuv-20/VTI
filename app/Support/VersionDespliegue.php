<?php

namespace App\Support;

/**
 * Versión desplegada: el commit en que está el checkout del servidor.
 *
 * El despliegue (deploy/update.sh) hace `git pull` sobre el mismo directorio,
 * así que el commit cambia en cada actualización. Las pantallas sin
 * interacción (muro, mapa TV, monitor de asistencia) lo consultan cada minuto
 * y se recargan solas cuando cambia (ver partials/recarga_version).
 *
 * Se lee directo de .git, sin ejecutar git ni tocar la base de datos: lo
 * piden todas las TV y tiene que ser barato.
 */
class VersionDespliegue
{
    private static ?string $actual = null;

    public static function actual(): string
    {
        return self::$actual ??= self::leer();
    }

    private static function leer(): string
    {
        $git = base_path('.git');
        $head = @file_get_contents("{$git}/HEAD");
        if ($head === false) return 'sin-git';

        $head = trim($head);
        if (!str_starts_with($head, 'ref: ')) return substr($head, 0, 12);   // HEAD suelto: ya es el hash

        $ref = substr($head, 5);
        $hash = @file_get_contents("{$git}/{$ref}");
        if ($hash !== false) return substr(trim($hash), 0, 12);

        // Tras un `git gc` la rama puede vivir solo en packed-refs.
        foreach (@file("{$git}/packed-refs", FILE_IGNORE_NEW_LINES) ?: [] as $linea) {
            if (str_ends_with($linea, " {$ref}")) return substr($linea, 0, 12);
        }

        return 'sin-version';
    }
}
