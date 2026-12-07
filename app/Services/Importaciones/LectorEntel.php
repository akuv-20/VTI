<?php

namespace App\Services\Importaciones;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Lee el resumen de facturación de Entel (resumen_FOLIO.xls, hoja
 * «Detalle Cobros por Movil»). Cada línea viene en una sola fila.
 * El período no viene en el archivo: lo elige el usuario.
 */
class LectorEntel
{
    public const CODIGO_MOVIL = '1.17882753';
    public const CODIGO_BAM   = '1.10290392';
    private const HOJA = 'Detalle Cobros por Movil';

    /**
     * @return array{folio:string, tipo_servicio:string, codigo_servicio:string,
     *               filas:list<array{numero:string, plan:?string, producto:?string, monto:float}>}
     */
    public static function leer(string $ruta, string $nombreOriginal): array
    {
        if (!preg_match('/resumen_(\d+)\.xls/i', $nombreOriginal, $m)) {
            throw new ErrorImportacion('El nombre del archivo debe tener formato resumen_XXXXXXXX.xls (el número de factura).');
        }
        $folio = $m[1];

        // Solo la hoja necesaria: el archivo completo agota la memoria.
        ini_set('memory_limit', '512M');
        try {
            $reader = IOFactory::createReaderForFile($ruta);
            $reader->setLoadSheetsOnly([self::HOJA]);
            $hoja = $reader->load($ruta)->getSheetByName(self::HOJA);
        } catch (\Throwable $e) {
            throw new ErrorImportacion('No se pudo leer el archivo como Excel: ' . $e->getMessage());
        }
        if (!$hoja) {
            throw new ErrorImportacion('No se encontró la hoja «' . self::HOJA . '».');
        }
        $rows = $hoja->toArray(null, true, true, false);

        // Código de servicio: la columna «Cuenta» de la primera fila de datos.
        $codigo = null;
        foreach (array_slice($rows, 1) as $row) {
            $cuenta = trim((string) ($row[0] ?? ''));
            if ($cuenta && $cuenta !== 'Cuenta' && is_numeric(str_replace('.', '', $cuenta))) {
                $codigo = $cuenta;
                break;
            }
        }
        if (!$codigo) {
            throw new ErrorImportacion('No se pudo detectar el código de servicio en el archivo.');
        }
        if (str_contains($codigo, self::CODIGO_MOVIL)) {
            $tipo = 'Movil';
        } elseif (str_contains($codigo, self::CODIGO_BAM)) {
            $tipo = 'BAM';
        } else {
            throw new ErrorImportacion("Código de servicio no reconocido: {$codigo}. Se esperaba " . self::CODIGO_MOVIL . ' (Móvil) o ' . self::CODIGO_BAM . ' (BAM).');
        }

        $filas = [];
        foreach (array_slice($rows, 1) as $row) {
            $numero = trim((string) ($row[1] ?? ''));
            // Filas sin número válido o en 0: totales y resúmenes.
            if (!$numero || $numero === '0' || $numero === 'Movil' || !is_numeric($numero)) continue;
            $filas[] = [
                'numero'   => $numero,
                'plan'     => substr(trim((string) ($row[2] ?? '')), 0, 255) ?: null,
                'producto' => null,
                'monto'    => is_numeric($row[9] ?? null) ? (float) $row[9] : 0.0,
            ];
        }

        return ['folio' => $folio, 'tipo_servicio' => $tipo, 'codigo_servicio' => $codigo, 'filas' => $filas];
    }
}
