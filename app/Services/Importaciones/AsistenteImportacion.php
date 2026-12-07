<?php

namespace App\Services\Importaciones;

use App\Models\LineaTelefonica;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Lo común a las importaciones de Entel y Movistar como asistente:
 *
 *  1. el archivo se sube y queda guardado aparte con un token de la sesión;
 *  2. se muestra la vista previa: qué filas cruzan con una línea, cuáles no
 *     están en el sistema, cuáles cobran líneas inactivas y qué líneas
 *     esperadas faltan;
 *  3. al confirmar se vuelve a leer el mismo archivo y se guarda.
 *
 * Leer dos veces el archivo es a propósito: lo que se guarda sale del mismo
 * código que la vista previa, y nada viaja por el navegador.
 */
class AsistenteImportacion
{
    private const CARPETA = 'importaciones_tmp';
    private const VIDA_HORAS = 12;

    // ── Archivo temporal ────────────────────────────────────────────────

    /** Guarda el archivo subido y devuelve el token con que se confirmará. */
    public static function guardarTemporal(UploadedFile $archivo, string $proveedor, array $datos = []): string
    {
        self::limpiarViejos();
        $token = (string) Str::uuid();
        $ext   = strtolower($archivo->getClientOriginalExtension()) ?: 'bin';
        $ruta  = Storage::disk('local')->putFileAs(self::CARPETA, $archivo, "{$token}.{$ext}");
        session()->put("importacion_previa.{$token}", [
            'proveedor' => $proveedor,
            'ruta'      => $ruta,
            'nombre'    => $archivo->getClientOriginalName(),
            'datos'     => $datos,
        ]);

        return $token;
    }

    /**
     * El archivo de un token de esta sesión, o null si venció o es de otro
     * proveedor. @return array{ruta:string, absoluta:string, nombre:string, datos:array}|null
     */
    public static function recuperar(?string $token, string $proveedor): ?array
    {
        $p = $token ? session("importacion_previa.{$token}") : null;
        if (!$p || $p['proveedor'] !== $proveedor || !Storage::disk('local')->exists($p['ruta'])) return null;

        return $p + ['absoluta' => Storage::disk('local')->path($p['ruta'])];
    }

    public static function olvidar(string $token): void
    {
        $p = session()->pull("importacion_previa.{$token}");
        if ($p) Storage::disk('local')->delete($p['ruta']);
    }

    private static function limpiarViejos(): void
    {
        $disco = Storage::disk('local');
        foreach ($disco->files(self::CARPETA) as $f) {
            if ($disco->lastModified($f) < now()->subHours(self::VIDA_HORAS)->getTimestamp()) $disco->delete($f);
        }
    }

    /**
     * Avisa en la campana a los demás usuarios con el módulo que hay una
     * factura nueva, y cuántas filas piden revisión. Nunca hace fallar la importación.
     */
    public static function avisar(string $proveedor, $importacion, array $filas, string $rutaShow, string $rutaIndex): void
    {
        try {
            $sin = count(array_filter($filas, fn($f) => !$f['id_linea']));
            $inactivas = count(array_filter($filas, fn($f) => $f['linea']?->estado === 'Inactivo'));
            $revisar = array_filter([
                $sin ? "{$sin} sin línea en el sistema" : null,
                $inactivas ? "{$inactivas} líneas inactivas cobradas" : null,
            ]);
            $tipo = $importacion->tipo_servicio === 'Movil' ? 'Móvil' : $importacion->tipo_servicio;
            $yo = auth()->id();
            \App\Services\Notificaciones::enviar(
                \App\Services\Notificaciones::destinatarios(fn($u) => $u->id !== $yo && $u->tieneAcceso($rutaIndex)),
                [
                    'tipo'    => 'importacion',
                    'tono'    => $revisar ? 'aviso' : 'info',
                    'icono'   => 'bi-receipt-cutoff',
                    'titulo'  => "Factura {$proveedor} {$tipo} importada: folio {$importacion->folio}",
                    'detalle' => count($filas) . ' líneas' . ($revisar ? ' · ' . implode(' · ', $revisar) : ', todas cruzadas'),
                    'url'     => route($rutaShow, $importacion, false),
                    'clave'   => "importacion:{$proveedor}:{$importacion->id}",
                ],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ── Cruce con las líneas del sistema ────────────────────────────────

    /**
     * Agrega a cada fila la línea del sistema que le corresponde (id y modelo).
     * El número puede venir con el 56 delante: se prueba primero sin él.
     * Una sola consulta para todo el archivo.
     */
    public static function cruzar(array $filas): array
    {
        $normal = fn(string $n) => preg_match('/^56(\d{9})$/', $n, $m) ? $m[1] : $n;
        $numeros = collect($filas)->flatMap(fn($f) => [$normal($f['numero']), $f['numero']])->unique()->values();
        $lineas = LineaTelefonica::with(['usuario:id,nombre', 'empresa:id,nombre'])
            ->whereIn('linea', $numeros)->get()->keyBy('linea');

        return array_map(function ($f) use ($lineas, $normal) {
            $linea = $lineas[$normal($f['numero'])] ?? $lineas[$f['numero']] ?? null;
            return $f + ['id_linea' => $linea?->id, 'linea' => $linea];
        }, $filas);
    }

    /**
     * Vista previa para el paso 2. $leido es lo que devuelve el lector, ya
     * pasado por cruzar(). $claseImportacion / $claseDetalle son los modelos
     * del proveedor (ImportacionEntel, ImportacionEntelDetalle…); $emisor, el
     * texto con que se reconocen sus líneas («Entel», «Movistar»).
     */
    public static function vistaPrevia(array $leido, string $emisor, string $claseImportacion, string $claseDetalle, string $rutaShow): array
    {
        $tipo  = $leido['tipo_servicio'];
        $filas = [];
        $res   = ['total' => 0, 'cruzan' => 0, 'sin_sistema' => 0, 'inactivas' => 0, 'monto' => 0.0, 'monto_sin_sistema' => 0.0];
        foreach ($leido['filas'] as $f) {
            $l = $f['linea'];
            $estado = !$l ? 'sin_sistema' : ($l->estado === 'Inactivo' ? 'inactiva' : 'cruza');
            $res['total']++;
            $res['monto'] += $f['monto'];
            $res[['sin_sistema' => 'sin_sistema', 'inactiva' => 'inactivas', 'cruza' => 'cruzan'][$estado]]++;
            if ($estado === 'sin_sistema') $res['monto_sin_sistema'] += $f['monto'];
            $filas[] = [
                'numero'  => $f['numero'],
                'plan'    => $f['plan'] ?? $f['producto'],
                'monto'   => round($f['monto']),
                'estado'  => $estado,
                'usuario' => $l?->usuario?->nombre,
                'empresa' => $l?->empresa?->nombre,
                'url'     => $l ? route('lineas_telefonicas.show', $l->id) : null,
            ];
        }
        $res['monto'] = round($res['monto']);
        $res['monto_sin_sistema'] = round($res['monto_sin_sistema']);

        // Líneas activas del proveedor que alguna vez vinieron en una factura de
        // este tipo y ahora no están (salvo las que migraron al otro tipo):
        // la misma regla que la ficha de cada importación.
        $idsArchivo = collect($leido['filas'])->pluck('id_linea')->filter();
        $idsHistorial = $claseDetalle::whereHas('importacion', fn($q) => $q->where('tipo_servicio', $tipo))
            ->whereNotNull('id_linea_telefonica')->distinct()->pluck('id_linea_telefonica');
        $otro = $claseImportacion::ultimaPorTipo($tipo === 'BAM' ? 'Movil' : 'BAM');
        $idsOtro = $otro ? $otro->detalles()->whereNotNull('id_linea_telefonica')->pluck('id_linea_telefonica') : collect();
        $faltantes = LineaTelefonica::with('usuario:id,nombre')
            ->whereHas('emisor', fn($q) => $q->where('nombre', 'like', "%{$emisor}%"))
            ->whereIn('id', $idsHistorial)->whereNotIn('id', $idsArchivo)->whereNotIn('id', $idsOtro)
            ->where('estado', 'Activo')->orderBy('linea')->get()
            ->map(fn($l) => ['numero' => $l->linea, 'usuario' => $l->usuario?->nombre, 'url' => route('lineas_telefonicas.show', $l->id)])
            ->values();

        // La factura anterior del mismo tipo, para comparar el total.
        $anterior = $claseImportacion::ultimaPorTipo($tipo);
        $anteriorDatos = $anterior ? [
            'folio'   => $anterior->folio,
            'periodo' => $anterior->periodo_label,
            'lineas'  => $anterior->total_lineas,
            'monto'   => round((float) $anterior->detalles()->sum('monto')),
            'url'     => route($rutaShow, $anterior),
        ] : null;

        // Lo que impide importar.
        $errores = [];
        $duplicada = $claseImportacion::where('folio', $leido['folio'])->where('tipo_servicio', $tipo)->first();
        if ($duplicada) {
            $errores[] = ['texto' => "El folio {$leido['folio']} ({$tipo}) ya fue importado.", 'url' => route($rutaShow, $duplicada)];
        }
        if (!$filas) {
            $errores[] = ['texto' => 'El archivo no trae ninguna línea con cobro.', 'url' => null];
        }

        return [
            'meta' => [
                'folio' => $leido['folio'], 'tipo_servicio' => $tipo, 'codigo_servicio' => $leido['codigo_servicio'],
            ],
            'resumen'   => $res + ['faltantes' => $faltantes->count()],
            'filas'     => $filas,
            'faltantes' => $faltantes,
            'anterior'  => $anteriorDatos,
            'errores'   => $errores,
        ];
    }
}
