<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Fondo de escritorio de los equipos de Pantallas: lo que se ve al encender,
 * antes de que abra la web. Es uno para todos. No hay nada en la base: el
 * archivo se llama por su SHA-256, y ese nombre le basta al agente para saber si
 * ya lo tiene y si bajó completo.
 */
class FondoPantallas
{
    private const PREFIJO = 'pantallas/fondo-';

    /** El fondo vigente, o null: `archivo` es lo que se le dice al agente. */
    public static function actual(): ?array
    {
        $disco = Storage::disk('local');
        $ruta  = collect($disco->files('pantallas'))
            ->filter(fn ($f) => preg_match('~^pantallas/fondo-[0-9a-f]{64}\.(jpg|png)$~', $f))
            ->sortByDesc(fn ($f) => $disco->lastModified($f))
            ->first();

        return $ruta === null ? null : [
            'archivo' => substr($ruta, strlen(self::PREFIJO)),
            'ruta'    => $disco->path($ruta),
        ];
    }

    public static function guardar(UploadedFile $imagen): bool
    {
        // La extensión sale del contenido, no del nombre con que se subió.
        $nombre = hash_file('sha256', $imagen->getRealPath()) . ($imagen->extension() === 'png' ? '.png' : '.jpg');
        if (!$imagen->storeAs('pantallas', "fondo-{$nombre}", 'local')) return false;

        self::borrar(self::PREFIJO . $nombre);

        return true;
    }

    public static function quitar(): void
    {
        self::borrar();
    }

    private static function borrar(?string $menos = null): void
    {
        $disco = Storage::disk('local');
        foreach ($disco->files('pantallas') as $f) {
            if ($f !== $menos && str_starts_with($f, self::PREFIJO)) $disco->delete($f);
        }
    }
}
