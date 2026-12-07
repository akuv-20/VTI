<?php

namespace App\Services;

use App\Models\UsuarioTelefonico;
use Illuminate\Support\Str;

/**
 * Propuesta para vincular de una vez a las personas con su correo, cruzando
 * sus nombres con las cuentas de AD de todos los dominios que el usuario puede
 * ver (ConsolidadoAd, ya cacheado: una lectura por dominio, no una por persona).
 *
 * Se guarda solo el correo, a propósito: es lo que sobrevive a la unificación
 * de los dominios y de los GLPI. La ficha vuelve a encontrar la cuenta de AD
 * por ese correo, esté en el dominio que esté.
 *
 * Una persona entra a «propuestas» solo si todas las palabras de su nombre
 * están, como palabras enteras, en el nombre de cuentas que llevan a UN solo
 * correo. Con dos correos posibles va a «dudosas», para elegir a mano.
 */
class VinculoCuentas
{
    /** Nombres que no son de una persona: líneas en bodega, de reserva, etc. */
    private const RX_NO_PERSONA = '/disponible|stock|bodega|respaldo|reserva|prueba|sin usuario|sin asignar|libre|robad|perdid|'
        . 'antena|alarma|c[aá]mara|gps|router|m[oó]dem|sensor|telemetr|estaci[oó]n|bomba|riego|aerobotics|[\d\/()]/iu';

    /** Correos que son UPN internos y no un buzón: no sirven de llave. */
    private const RX_NO_BUZON = '/\.(local|test|lan|internal)$/i';

    /** Correo corporativo al que van todos tras la unificación: nombre.apellido@unifrutti.com. */
    private const RX_CORPORATIVO = '/^[a-z]+\.[a-z]+@unifrutti\.com$/i';

    /** Tipos de cuenta de ConsolidadoAd que son de una persona. */
    private const TIPOS = ['Usuario', 'Administrador'];

    /**
     * @param  string[]  $conexiones  dominios a considerar (los que el usuario puede ver)
     * @return array{propuestas: array, dudosas: array, sin_candidato: array, omitidas: int, errores: array}
     */
    public function propuesta(array $conexiones): array
    {
        [$cuentas, $errores] = $this->cuentas($conexiones);

        // Índice invertido: palabra → cuentas que la tienen en el nombre.
        $indice = [];
        foreach ($cuentas as $i => $c) {
            foreach (array_unique($c['palabras']) as $w) $indice[$w][] = $i;
        }

        $out = ['propuestas' => [], 'dudosas' => [], 'sin_candidato' => [], 'omitidas' => 0, 'errores' => $errores];

        $personas = UsuarioTelefonico::whereNull('correo')->whereNull('ad_sam')
            ->withCount(['lineasTelefonicas as activas' => fn($q) => $q->where('estado', 'Activo')])
            ->orderBy('nombre')->get(['id', 'nombre']);

        foreach ($personas as $p) {
            $palabras = $this->palabras($p->nombre);
            if (count($palabras) < 2 || preg_match(self::RX_NO_PERSONA, $p->nombre)) { $out['omitidas']++; continue; }

            // Cuentas que tienen todas las palabras de la persona.
            $ids = null;
            foreach ($palabras as $w) {
                $con = $indice[$w] ?? [];
                $ids = $ids === null ? $con : array_values(array_intersect($ids, $con));
                if (!$ids) break;
            }
            $candidatas = array_map(fn($i) => $cuentas[$i], $ids ?: []);

            // Si hay habilitadas, las deshabilitadas no cuentan: suelen ser la cuenta vieja.
            $activas = array_filter($candidatas, fn($c) => $c['activa']);
            if ($activas) $candidatas = array_values($activas);

            $fila = ['id' => $p->id, 'nombre' => $p->nombre, 'activas' => $p->activas];
            $porCorreo = collect($candidatas)->groupBy(fn($c) => strtolower($c['correo']));

            if ($porCorreo->isEmpty()) {
                $out['sin_candidato'][] = $fila;
            } elseif ($porCorreo->count() === 1) {
                $out['propuestas'][] = $fila + ['correo' => $porCorreo->keys()->first(), 'cuentas' => $porCorreo->first()->all()];
            } else {
                // Casi siempre es la misma persona con una cuenta en cada dominio. Si
                // exactamente una opción es el correo corporativo nombre.apellido, se
                // deja preseleccionada (igual se confirma a mano).
                $corporativos = $porCorreo->keys()->filter(fn($c) => preg_match(self::RX_CORPORATIVO, $c));
                $out['dudosas'][] = $fila + [
                    'sugerido' => $corporativos->count() === 1 ? $corporativos->first() : null,
                    'opciones' => $porCorreo->map(fn($g, $correo) => ['correo' => $correo, 'cuentas' => $g->all()])->values()->all(),
                ];
            }
        }

        return $out;
    }

    /** Cuentas de persona con correo, de los dominios pedidos. */
    private function cuentas(array $conexiones): array
    {
        $ad = new ConsolidadoAd();
        $cuentas = $errores = [];

        foreach ($conexiones as $conexion) {
            $d = $ad->dominio($conexion);
            if (!empty($d['error'])) { $errores[$conexion] = $d['error']; continue; }

            foreach ($d['cuentas'] ?? [] as $f) {
                // Fila de ConsolidadoAd::filaUsuario(): grupo, dominio, tipo, sam, correo, nombre, estado…
                [$grupo, $dominio, $tipo, $sam, $correo, $nombre, $estado] = array_pad($f, 7, '');
                if (!in_array($tipo, self::TIPOS, true) || !$correo || !str_contains($correo, '@') || preg_match(self::RX_NO_BUZON, $correo)) continue;

                $nombre = Str::before($nombre, ' — ');   // ConsolidadoAd le pega la descripción
                $cuentas[] = [
                    'conexion' => $conexion,
                    'dominio'  => trim(($grupo ?: '') . ' · ' . $dominio, ' ·'),
                    'sam'      => $sam,
                    'correo'   => $correo,
                    'nombre'   => $nombre,
                    'activa'   => !str_starts_with((string) $estado, 'Deshabilitada'),
                    'palabras' => $this->palabras($nombre),
                ];
            }
        }

        return [$cuentas, $errores];
    }

    /** Palabras de 3 letras o más, sin tildes ni mayúsculas (la ñ queda como n). */
    private function palabras(string $nombre): array
    {
        return array_values(array_filter(
            preg_split('/[^a-z]+/', Str::lower(Str::ascii($nombre))),
            fn($w) => strlen($w) >= 3
        ));
    }
}
