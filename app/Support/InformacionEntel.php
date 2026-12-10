<?php

namespace App\Support;

use App\Models\Configuracion;

/**
 * Ficha de contacto con Entel para reclamar una falla: teléfonos, RUT de la
 * empresa, pasos a seguir… La ven todos los del módulo de incidencias y la
 * editan los administradores. Vive en `configuraciones` como JSON: es un solo
 * documento y no justifica una tabla.
 */
class InformacionEntel
{
    private const CLAVE = 'enlaces_informacion_entel';

    /** Datos con que parte la ficha antes de que alguien la complete. */
    private const DATOS_SUGERIDOS = [
        'Teléfono mesa de ayuda',
        'RUT de la empresa',
        'Razón social',
        'Correo de soporte',
    ];

    /**
     * @return array{datos: array<int,array{etiqueta:string,valor:string}>, pasos: string, notas: string,
     *               actualizado_por: ?string, actualizado_at: ?string, vacia: bool}
     */
    public static function leer(): array
    {
        $guardada = json_decode((string) Configuracion::get(self::CLAVE, ''), true);
        $vacia    = !is_array($guardada);
        $guardada = $vacia ? [] : $guardada;

        return [
            'datos' => $guardada['datos']
                ?? array_map(fn($e) => ['etiqueta' => $e, 'valor' => ''], self::DATOS_SUGERIDOS),
            'pasos'           => (string) ($guardada['pasos'] ?? ''),
            'notas'           => (string) ($guardada['notas'] ?? ''),
            'actualizado_por' => $guardada['actualizado_por'] ?? null,
            'actualizado_at'  => $guardada['actualizado_at'] ?? null,
            'vacia'           => $vacia,
        ];
    }

    public static function guardar(array $datos, string $pasos, string $notas, string $autor): void
    {
        Configuracion::set(self::CLAVE, json_encode([
            'datos'           => array_values($datos),
            'pasos'           => $pasos,
            'notas'           => $notas,
            'actualizado_por' => $autor,
            'actualizado_at'  => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));
    }

    /** Pasos: uno por línea, sin las vacías ni la numeración que alguien haya escrito a mano. */
    public static function pasos(string $texto): array
    {
        return collect(preg_split('/\R/', $texto))
            ->map(fn($l) => trim(preg_replace('/^\s*(\d+[\.\)\-]|[-*•])\s*/u', '', $l)))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Cómo enlazar un valor: tel:, mailto: o la URL misma; null si es texto.
     * Un teléfono es lo que tenga 7 dígitos o más y solo números, espacios,
     * +, guiones o paréntesis (un RUT lleva puntos y dígito verificador, no cae).
     */
    public static function enlace(string $valor): ?string
    {
        $v = trim($valor);
        if (filter_var($v, FILTER_VALIDATE_EMAIL)) return 'mailto:' . $v;
        if (preg_match('#^https?://#i', $v)) return $v;
        if (preg_match('/^[\d\s+\-()]+$/', $v) && preg_match_all('/\d/', $v) >= 7) {
            return 'tel:' . preg_replace('/[^\d+]/', '', $v);
        }
        return null;
    }
}
