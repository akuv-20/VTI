<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Licencias compradas (FortiGate, Bitdefender, Microsoft…) guardadas en el
 * módulo de licencias del GLPI de Unifrutti. VTI no tiene tablas propias:
 * lee la base de GLPI y escribe por su API, con el token de quien opera.
 *
 * Dónde queda cada dato en GLPI:
 *   producto y fabricante       Software (+ Manufacturer)
 *   nombre, cantidad, clave,
 *   tipo, ubicación,
 *   vencimiento, notas          SoftwareLicense (+ Location, solo las existentes)
 *   inicio, compra, proveedor,
 *   costo, orden y factura      Infocom de la licencia (+ Supplier)
 *   certificado o factura       Document vinculado a la licencia
 *
 * La duración no se guarda: es la distancia entre el inicio (Infocom.use_date)
 * y el vencimiento (SoftwareLicense.expire). Así no se usa la «garantía» de
 * GLPI para algo que no es.
 *
 * En los catálogos (producto, fabricante, proveedor, tipo) el formulario
 * manda un id existente o «nuevo:Nombre»; lo nuevo se crea en GLPI al guardar.
 */
class LicenciasGlpi
{
    public const DOMINIO = 'unifrutti';

    /** Días antes del vencimiento en que una licencia pasa a «por vencer». */
    public const AVISO_DIAS = 90;

    /** Tipos que se ofrecen aunque todavía no existan en GLPI. */
    public const TIPOS_SUGERIDOS = ['Suscripción', 'Perpetua'];

    public const ESTADOS = [
        'vencida'    => ['Vencida',         'danger'],
        'por_vencer' => ['Por vencer',      'warning'],
        'vigente'    => ['Vigente',         'success'],
        'perpetua'   => ['Sin vencimiento', 'secondary'],
    ];

    private function db()
    {
        return DB::connection(DominioInventario::oFalla(self::DOMINIO)->glpi());
    }

    /* ── Lectura ──────────────────────────────────────────────────────────── */

    private function base()
    {
        return $this->db()->table('glpi_softwarelicenses as l')
            ->leftJoin('glpi_softwares as s', 's.id', '=', 'l.softwares_id')
            ->leftJoin('glpi_manufacturers as m', 'm.id', '=', 's.manufacturers_id')
            ->leftJoin('glpi_softwarelicensetypes as t', 't.id', '=', 'l.softwarelicensetypes_id')
            ->leftJoin('glpi_infocoms as i', function ($j) {
                $j->on('i.items_id', '=', 'l.id')->where('i.itemtype', 'SoftwareLicense');
            })
            ->leftJoin('glpi_suppliers as p', 'p.id', '=', 'i.suppliers_id')
            ->leftJoin('glpi_locations as u', 'u.id', '=', 'l.locations_id')
            ->where('l.is_deleted', 0)
            ->where('l.is_template', 0)
            ->select(
                'l.id', 'l.name', 'l.number', 'l.serial', 'l.otherserial', 'l.expire', 'l.comment',
                'l.softwares_id', 'l.softwarelicensetypes_id', 'l.locations_id', 'l.date_creation', 'l.date_mod',
                'u.name as ubicacion', 'u.completename as ubicacion_ruta',
                's.name as producto', 's.manufacturers_id', 'm.name as fabricante', 't.name as tipo',
                'i.id as infocom_id', 'i.use_date', 'i.buy_date', 'i.value', 'i.order_number', 'i.bill',
                'i.suppliers_id', 'p.name as proveedor'
            )
            ->selectSub(fn($q) => $q->from('glpi_documents_items as di')->selectRaw('count(*)')
                ->whereColumn('di.items_id', 'l.id')->where('di.itemtype', 'SoftwareLicense'), 'documentos');
    }

    /** Todas las licencias, la que vence antes primero (las perpetuas al final). */
    public function listado(): Collection
    {
        return $this->base()->get()
            ->map(fn($l) => $this->ficha($l))
            ->sortBy(fn($l) => [$l['vence'] ? 0 : 1, $l['vence'] ?? '9999-12-31', mb_strtolower($l['nombre'])])
            ->values();
    }

    public function detalle(int $id): ?array
    {
        $l = $this->base()->where('l.id', $id)->first();
        if (!$l) return null;

        $ficha = $this->ficha($l);
        $ficha['documentos'] = $this->db()->table('glpi_documents_items as di')
            ->join('glpi_documents as d', 'd.id', '=', 'di.documents_id')
            ->where('di.itemtype', 'SoftwareLicense')->where('di.items_id', $id)->where('d.is_deleted', 0)
            ->orderByDesc('d.id')
            ->get(['d.id', 'd.name', 'd.filename', 'd.mime', 'd.date_creation'])
            ->map(fn($d) => (array) $d)->all();

        return $ficha;
    }

    private function ficha(object $l): array
    {
        $inicio = $l->use_date ?: $l->buy_date;
        $vence  = $l->expire;
        $hoy    = Carbon::today();

        $dias = $vence ? (int) $hoy->diffInDays(Carbon::parse($vence), false) : null;
        $estado = match (true) {
            $vence === null            => 'perpetua',
            $dias < 0                  => 'vencida',
            $dias <= self::AVISO_DIAS  => 'por_vencer',
            default                    => 'vigente',
        };

        $meses = ($inicio && $vence) ? (int) round(Carbon::parse($inicio)->floatDiffInMonths(Carbon::parse($vence))) : null;

        // Avance del período (0–100) para la barra del listado.
        $avance = null;
        if ($inicio && $vence) {
            $total  = max(1, Carbon::parse($inicio)->diffInDays(Carbon::parse($vence)));
            $avance = (int) max(0, min(100, round(Carbon::parse($inicio)->diffInDays($hoy, false) / $total * 100)));
        }

        return [
            'id'             => (int) $l->id,
            'nombre'         => $l->name ?: ($l->producto ?: 'Licencia #' . $l->id),
            'producto'       => $l->producto,
            'producto_id'    => (int) $l->softwares_id ?: null,
            'fabricante'     => $l->fabricante,
            'fabricante_id'  => (int) $l->manufacturers_id ?: null,
            'tipo'           => $l->tipo,
            'tipo_id'        => (int) $l->softwarelicensetypes_id ?: null,
            'cantidad'       => (int) $l->number,
            'serial'         => $l->serial,
            'contrato'       => $l->otherserial,
            'ubicacion'      => $l->ubicacion,
            'ubicacion_ruta' => $l->ubicacion_ruta,
            'ubicacion_id'   => (int) $l->locations_id ?: null,
            'comentario'     => $l->comment,
            'inicio'         => $inicio,
            'compra'         => $l->buy_date,
            'vence'          => $vence,
            'meses'          => $meses,
            'dias'           => $dias,
            'avance'         => $avance,
            'estado'         => $estado,
            'proveedor'      => $l->proveedor,
            'proveedor_id'   => (int) $l->suppliers_id ?: null,
            'costo'          => $l->value !== null && (float) $l->value > 0 ? (float) $l->value : null,
            'orden'          => $l->order_number,
            'factura'        => $l->bill,
            'infocom_id'     => $l->infocom_id ? (int) $l->infocom_id : null,
            'n_documentos'   => (int) $l->documentos,
            'creada'         => $l->date_creation,
            'modificada'     => $l->date_mod,
        ];
    }

    /** Fabricantes, proveedores, tipos y ubicaciones para los selectores del formulario. */
    public function catalogos(): array
    {
        $db = $this->db();

        $tipos = $db->table('glpi_softwarelicensetypes')->orderBy('name')->pluck('name', 'id')->all();
        foreach (self::TIPOS_SUGERIDOS as $sugerido) {
            if (!in_array($sugerido, $tipos, true)) $tipos['nuevo:' . $sugerido] = $sugerido;
        }

        return [
            'fabricantes' => $db->table('glpi_manufacturers')->orderBy('name')->pluck('name', 'id')->all(),
            'proveedores' => $db->table('glpi_suppliers')->where('is_deleted', 0)->orderBy('name')->pluck('name', 'id')->all(),
            'tipos'       => $tipos,
            // Ruta completa («Chile > Plantas > Planta Rapel») para distinguir las homónimas.
            'ubicaciones' => $db->table('glpi_locations')->orderBy('completename')->pluck('completename', 'id')->all(),
        ];
    }

    /**
     * Productos para el buscador. Se priorizan los que ya tienen licencias y
     * luego los demás del inventario (son miles, por eso se busca y no se lista).
     */
    public function buscarProductos(string $texto, int $limite = 25): array
    {
        $texto = trim($texto);

        return $this->db()->table('glpi_softwares as s')
            ->leftJoin('glpi_manufacturers as m', 'm.id', '=', 's.manufacturers_id')
            ->where('s.is_deleted', 0)->where('s.is_template', 0)
            ->when($texto !== '', fn($q) => $q->where('s.name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $texto) . '%'))
            ->selectRaw('s.id, s.name, m.name as fabricante, s.manufacturers_id')
            ->selectSub(fn($q) => $q->from('glpi_softwarelicenses as l')->selectRaw('count(*)')
                ->whereColumn('l.softwares_id', 's.id')->where('l.is_deleted', 0), 'licencias')
            ->orderByDesc('licencias')->orderBy('s.name')
            ->limit($limite)->get()
            ->map(fn($s) => [
                'id'            => (int) $s->id,
                'nombre'        => $s->name,
                'fabricante'    => $s->fabricante,
                'fabricante_id' => (int) $s->manufacturers_id ?: null,
                'licencias'     => (int) $s->licencias,
            ])->all();
    }

    /* ── Escritura (por la API de GLPI) ───────────────────────────────────── */

    /**
     * Crea o modifica una licencia con todos sus datos en una sola sesión de
     * GLPI. Devuelve el id de la licencia.
     *
     * @param array $d Datos validados del formulario (ver LicenciaController::validar).
     */
    public function guardar(GlpiApi $api, array $d, ?array $actual = null, ?\Illuminate\Http\UploadedFile $archivo = null): int
    {
        return $api->lote(function (GlpiApi $api) use ($d, $actual, $archivo) {
            $fabricante = $this->resolver($api, 'Manufacturer', $d['fabricante'] ?? null);
            $producto   = $this->resolver($api, 'Software', $d['producto'], [
                'manufacturers_id' => $fabricante ?? 0,
                'entities_id'      => 0,
                'is_recursive'     => 1,
            ]);
            $tipo       = $this->resolver($api, 'SoftwareLicenseType', $d['tipo'] ?? null);
            $proveedor  = $this->resolver($api, 'Supplier', $d['proveedor'] ?? null, ['entities_id' => 0, 'is_recursive' => 1]);

            // Un producto existente sin fabricante toma el que se eligió.
            if ($fabricante && is_numeric($d['producto'])) {
                $sinFabricante = !$this->db()->table('glpi_softwares')->where('id', $producto)->value('manufacturers_id');
                if ($sinFabricante) $api->actualizar('Software', $producto, ['manufacturers_id' => $fabricante]);
            }

            $licencia = [
                'softwares_id'            => $producto,
                'name'                    => $d['nombre'],
                'number'                  => (int) $d['cantidad'],
                'softwarelicensetypes_id' => $tipo ?? 0,
                'serial'                  => $d['serial'] ?? '',
                'otherserial'             => $d['contrato'] ?? '',
                'expire'                  => ($d['vence'] ?? null) ?: 'NULL',
                'comment'                 => $d['comentario'] ?? '',
                'locations_id'            => (int) ($d['ubicacion'] ?? 0),
                'manufacturers_id'        => $fabricante ?? 0,
            ];

            if ($actual) {
                $id = $actual['id'];
                $api->actualizar('SoftwareLicense', $id, $licencia);
            } else {
                $id = $api->crear('SoftwareLicense', $licencia + ['entities_id' => 0, 'is_recursive' => 1]);
            }

            $infocom = [
                'use_date'     => ($d['inicio'] ?? null) ?: 'NULL',
                'buy_date'     => ($d['compra'] ?? null) ?: (($d['inicio'] ?? null) ?: 'NULL'),
                'suppliers_id' => $proveedor ?? 0,
                'value'        => $d['costo'] ?? 0,
                'order_number' => $d['orden'] ?? '',
                'bill'         => $d['factura'] ?? '',
            ];
            $infocomId = $actual['infocom_id'] ?? $this->db()->table('glpi_infocoms')
                ->where('itemtype', 'SoftwareLicense')->where('items_id', $id)->value('id');

            if ($infocomId) {
                $api->actualizar('Infocom', (int) $infocomId, $infocom);
            } elseif (array_filter([$d['inicio'] ?? null, $d['compra'] ?? null, $proveedor, $d['costo'] ?? null, $d['orden'] ?? null, $d['factura'] ?? null])) {
                $api->crear('Infocom', $infocom + ['itemtype' => 'SoftwareLicense', 'items_id' => $id, 'entities_id' => 0, 'is_recursive' => 1]);
            }

            if ($archivo) {
                $api->subirDocumento($archivo->getRealPath(), $archivo->getClientOriginalName(), 'SoftwareLicense', $id,
                    $d['nombre'] . ' — ' . $archivo->getClientOriginalName());
            }

            return $id;
        });
    }

    /**
     * Un valor de catálogo del formulario: id existente, «nuevo:Nombre» (se
     * crea, salvo que ya exista con ese nombre) o vacío.
     */
    private function resolver(GlpiApi $api, string $tipo, $valor, array $extra = []): ?int
    {
        if ($valor === null || $valor === '') return null;
        if (is_numeric($valor)) return (int) $valor ?: null;

        $nombre = trim((string) preg_replace('/^nuevo:/', '', (string) $valor));
        if ($nombre === '') return null;

        $tabla = [
            'Manufacturer'        => 'glpi_manufacturers',
            'Software'            => 'glpi_softwares',
            'SoftwareLicenseType' => 'glpi_softwarelicensetypes',
            'Supplier'            => 'glpi_suppliers',
        ][$tipo];

        $q = $this->db()->table($tabla)->where('name', $nombre);
        if (in_array($tipo, ['Software', 'Supplier'], true)) $q->where('is_deleted', 0);
        if ($existente = $q->value('id')) return (int) $existente;

        return $api->crear($tipo, ['name' => $nombre] + $extra);
    }

    /** URL de la licencia en la interfaz web de GLPI. */
    public static function urlGlpi(int $id): string
    {
        return GlpiApi::urlWeb() . '/front/softwarelicense.form.php?id=' . $id;
    }

    public static function urlDocumento(int $id): string
    {
        return GlpiApi::urlWeb() . '/front/document.send.php?docid=' . $id;
    }
}
