<?php

namespace App\Services;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** El Excel de Inventario TI → Equipos: lo mismo que la tabla, con más detalle por equipo. */
class ExcelEquipos
{
    /** Columnas: [título, ancho, valor(equipo)]. Las fechas (Carbon) salen como fecha de Excel. */
    private static function columnas(ListadoEquipos $lista): array
    {
        return [
            ['Nombre',              20, fn($e) => $e->nombre_equipo],
            ['Dominio',             18, fn($e) => $e->dominio_nombre],
            ['Usuario asignado',    28, fn($e) => $e->nombre_usuario ?: $e->usuario_login],
            ['Usuario alternativo', 26, fn($e) => $e->usuario_alternativo],
            ['Tipo',                13, fn($e) => $e->tipo],
            ['Marca',               18, fn($e) => $e->marca],
            ['Modelo',              26, fn($e) => $e->modelo],
            ['N° serie',            20, fn($e) => $e->numero_serie],
            ['Sistema operativo',   30, fn($e) => $e->sistema_operativo],
            ['Ubicación',           34, fn($e) => $e->ubicacion],
            ['Antivirus',           24, fn($e) => $lista->textoDe('antivirus', $e->estado_av)],
            ['Producto antivirus',  34, fn($e) => $e->av_nombre ?: $e->av_software],
            ['Versión antivirus',   16, fn($e) => $e->av_version],
            ['FortiClient',         16, fn($e) => implode(' · ', array_map(fn($f) => $f[1], $e->forti))],
            ['Estado FortiClient',  18, fn($e) => $lista->textoDe('forti', $e->estado_forti)],
            ['Logon AD',            13, fn($e) => $e->ultimo_ad],
            ['Días sin logon AD',   12, fn($e) => $e->dias_ad],
            ['Estado en el AD',     24, fn($e) => $e->ultimo_ad && $e->estado_ad !== 'deshabilitado' ? 'Activo' : $lista->textoDe('logon_ad', $e->estado_ad)],
            ['Logon GLPI',          13, fn($e) => $e->ultimo_glpi],
            ['Días sin reportar',   12, fn($e) => $e->dias_glpi],
            ['Versión del agente',  13, fn($e) => $e->agente_version],
            ['Registrado en',       22, fn($e) => $e->fuente_label],
            ['ID en GLPI',          10, fn($e) => $e->id],
            ['Falta migrar',        11, fn($e) => $e->por_migrar ? 'Sí' : 'No'],
            ['Creado en GLPI',      13, fn($e) => InventarioUnificado::fecha($e->date_creation)],
        ];
    }

    /** Escribe el libro en un archivo temporal y devuelve su ruta. */
    public static function archivo(Collection $equipos, ListadoEquipos $lista, string $dominio, string $indicador): string
    {
        $columnas = self::columnas($lista);

        $libro = new Spreadsheet();
        $hoja  = $libro->getActiveSheet();
        $hoja->setTitle('Equipos');

        foreach ($columnas as $i => [$titulo, $ancho]) {
            $hoja->setCellValue([$i + 1, 1], $titulo);
            $hoja->getColumnDimensionByColumn($i + 1)->setWidth($ancho);
        }

        $fila = 2;
        $conFecha = [];
        foreach ($equipos as $e) {
            foreach ($columnas as $i => [, , $valor]) {
                $v = $valor($e);
                if ($v === null || $v === '') continue;

                $celda = [$i + 1, $fila];
                if ($v instanceof \DateTimeInterface) {
                    $hoja->setCellValue($celda, floor(Date::PHPToExcel($v)));
                    $conFecha[$i] = true;
                } elseif (is_int($v)) {
                    $hoja->setCellValue($celda, $v);
                } else {
                    // Texto explícito: un serial solo de números no pasa a notación
                    // científica, y nada que empiece con «=» se ejecuta como fórmula.
                    $hoja->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING);
                }
            }
            $fila++;
        }

        $ultima = max(2, $fila - 1);
        foreach (array_keys($conFecha) as $i) {
            $c = Coordinate::stringFromColumnIndex($i + 1);
            $hoja->getStyle("{$c}2:{$c}{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }

        $fin = Coordinate::stringFromColumnIndex(count($columnas));
        self::encabezado($hoja, "A1:{$fin}1");
        $hoja->freezePane('B2');
        $hoja->setAutoFilter("A1:{$fin}{$ultima}");

        // Con qué filtros se sacó: al abrir el archivo un mes después, no hay cómo saberlo.
        $info = $libro->createSheet();
        $info->setTitle('Filtros');
        $filas = [
            ['Generado',  now('America/Santiago')->format('d/m/Y H:i')],
            ['Equipos',   (string) $equipos->count()],
            ['Dominio',   $dominio],
            ['Indicador', $indicador],
            ['Búsqueda',  $lista->q !== '' ? $lista->q : '—'],
            ['Orden',     ListadoEquipos::ORDENES[$lista->orden] . ($lista->dir === 'desc' ? ' (descendente)' : ' (ascendente)')],
        ];
        foreach ($lista->chips() as $chip) $filas[] = ['Filtro', $chip['texto']];
        foreach ($filas as $n => [$k, $v]) {
            $info->setCellValueExplicit([1, $n + 1], $k, DataType::TYPE_STRING);
            $info->setCellValueExplicit([2, $n + 1], $v, DataType::TYPE_STRING);
        }
        $info->getStyle('A1:A' . count($filas))->getFont()->setBold(true);
        $info->getColumnDimension('A')->setWidth(14);
        $info->getColumnDimension('B')->setWidth(60);

        $libro->setActiveSheetIndex(0);
        $tmp = tempnam(sys_get_temp_dir(), 'equipos');
        (new Xlsx($libro))->save($tmp);
        $libro->disconnectWorksheets();

        return $tmp;
    }

    private static function encabezado($hoja, string $rango): void
    {
        $estilo = $hoja->getStyle($rango);
        $estilo->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('00695A');
        $hoja->getRowDimension(1)->setRowHeight(24);
    }
}
