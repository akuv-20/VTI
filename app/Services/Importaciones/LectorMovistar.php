<?php

namespace App\Services\Importaciones;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

/**
 * Lee la factura de Movistar: un ZIP con un .xlsx cuyo nombre empieza con el
 * código de servicio (11502573 = BAM; otro = Móvil) y una hoja BASE con una
 * fila por cargo. Folio, emisión y período vienen en la primera fila de datos.
 * Las filas de un mismo número se agrupan sumando el Total Neto.
 */
class LectorMovistar
{
    public const CODIGO_BAM = '11502573';

    /**
     * @return array{folio:string, tipo_servicio:string, codigo_servicio:string, fecha_emision:string,
     *               periodo_cobro:string, periodo_mes:int, periodo_anio:int,
     *               filas:list<array{numero:string, plan:?string, producto:?string, monto:float}>}
     */
    public static function leer(string $ruta): array
    {
        $zip = new ZipArchive();
        if ($zip->open($ruta) !== true) {
            throw new ErrorImportacion('No se pudo abrir el archivo ZIP.');
        }
        $xlsx = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with(strtolower($zip->getNameIndex($i)), '.xlsx')) {
                $xlsx = $zip->getNameIndex($i);
                break;
            }
        }
        if (!$xlsx) {
            $zip->close();
            throw new ErrorImportacion('El ZIP no contiene ningún archivo .xlsx.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'movistar_') . '.xlsx';
        file_put_contents($tmp, $zip->getFromName($xlsx));
        $zip->close();

        $codigo = explode('_', basename($xlsx))[0];
        $tipo   = $codigo === self::CODIGO_BAM ? 'BAM' : 'Movil';

        try {
            $hoja = IOFactory::load($tmp)->getSheetByName('BASE');
            $rows = $hoja ? $hoja->toArray(null, true, true, false) : null;
        } catch (\Throwable $e) {
            throw new ErrorImportacion('No se pudo leer el Excel del ZIP: ' . $e->getMessage());
        } finally {
            @unlink($tmp);
        }
        if ($rows === null) {
            throw new ErrorImportacion('No se encontró la hoja BASE en el Excel.');
        }
        if (count($rows) < 2) {
            throw new ErrorImportacion('El archivo no contiene datos.');
        }

        $meta    = $rows[1];
        $folio   = trim((string) ($meta[4] ?? ''));
        $periodo = trim((string) ($meta[7] ?? ''));
        if ($folio === '') {
            throw new ErrorImportacion('No se encontró el folio en la hoja BASE (columna E).');
        }
        // «01/04/26 hasta 30/04/26»
        if (!preg_match('/(\d{2})\/(\d{2})\/(\d{2})/', $periodo, $m)) {
            throw new ErrorImportacion("No se pudo leer el período de cobro («{$periodo}»).");
        }
        $emisionTexto = trim((string) ($meta[5] ?? ''));
        try {
            $emision = Carbon::createFromFormat('d-m-Y', $emisionTexto)->toDateString();
        } catch (\Throwable $e) {
            throw new ErrorImportacion("No se pudo leer la fecha de emisión («{$emisionTexto}», se esperaba dd-mm-aaaa).");
        }

        $agrupado = [];
        foreach (array_slice($rows, 1) as $row) {
            $numero = trim((string) ($row[8] ?? ''));
            if ($numero === '') continue;
            $agrupado[$numero] ??= [
                'numero'   => $numero,
                'plan'     => substr((string) ($row[3] ?? ''), 0, 255) ?: null,
                'producto' => substr((string) ($row[10] ?? ''), 0, 255) ?: null,
                'monto'    => 0.0,
            ];
            if (is_numeric($row[20] ?? null)) {
                $agrupado[$numero]['monto'] += (float) $row[20];   // Total Neto
            }
        }

        return [
            'folio' => $folio, 'tipo_servicio' => $tipo, 'codigo_servicio' => $codigo,
            'fecha_emision' => $emision, 'periodo_cobro' => $periodo,
            'periodo_mes' => (int) $m[2], 'periodo_anio' => 2000 + (int) $m[3],
            'filas' => array_values($agrupado),
        ];
    }
}
