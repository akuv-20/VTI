<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de detalle a UN GLPI: la ficha de un equipo, su hardware, su
 * agente y sus antivirus, más las reglas de FortiClient.
 *
 * El listado y los conteos ya no viven acá: salen de InventarioUnificado,
 * que junta todos los GLPI. Esto queda para lo que se pide de a un equipo,
 * que siempre está en un GLPI concreto (la ficha y las actas).
 */
class InventarioGlpi
{
    public function __construct(private FuenteGlpi $fuente) {}

    private function db()
    {
        return DB::connection($this->fuente->conexion());
    }

    /**
     * Agrega el match del antivirus con OR para cada nombre, exigiendo que la
     * marca aparezca al inicio o tras un espacio (límite de palabra).
     *
     * No usar `%n%` a secas: nombres como «ChineseTextConverterService»,
     * «RemoteSetup» o «TTRFServiceSetup» contienen la subcadena "eset" y daban
     * falsos positivos de ESET en equipos que no lo tienen.
     */
    private function orNombres($w, string $col, array $lista)
    {
        foreach ($lista as $n) {
            $w->orWhere($col, 'like', "{$n}%")     // empieza con la marca
              ->orWhere($col, 'like', "% {$n}%");  // …o precedida de espacio
        }
        return $w;
    }

    /* ── FortiClient ─────────────────────────────────────────────────────── */

    /**
     * Versión más alta de FortiClient instalada en el parque, por producto
     * («FortiClient» y «FortiClient VPN» van por carriles distintos: el VPN
     * gratuito suele ir atrás). Sirve de referencia para el semáforo.
     *
     * @return array<string,string> producto => versión
     */
    public static function versionesFortiMaximas(Collection $porVersion): array
    {
        return $porVersion
            ->groupBy('producto')
            ->map(fn($vs) => $vs->first()->version)   // ya vienen de mayor a menor
            ->all();
    }

    /** Productos que cuentan como FortiClient (el desinstalador no). */
    public const FORTI_PRODUCTOS = ['FortiClient', 'FortiClient VPN'];

    /**
     * Equipos por versión de FortiClient: producto, versión y total, por
     * producto y de la versión más alta a la más baja (con version_compare:
     * en SQL 7.0.10 quedaría antes que 7.0.9). Sale de las filas del
     * inventario (InventarioUnificado), así respeta el filtro de dominio.
     */
    public static function porVersionForti(Collection $equipos): Collection
    {
        return $equipos->flatMap(fn($e) => array_unique($e->forti_lista))
            ->countBy()
            ->map(function ($total, $clave) {
                [$producto, $version] = array_pad(explode('|', $clave, 2), 2, '');
                return (object) ['producto' => $producto, 'version' => $version, 'total' => $total];
            })
            ->values()
            ->sort(fn($a, $b) => (array_search($a->producto, self::FORTI_PRODUCTOS) <=> array_search($b->producto, self::FORTI_PRODUCTOS))
                                 ?: version_compare($b->version, $a->version))
            ->values();
    }

    /**
     * Semáforo de una versión: «ultima» (la más alta del parque para ese
     * producto), «desactualizada» (7 o superior, pero atrasada) u «obsoleta»
     * (6 o inferior).
     */
    /** Builds que se dan por buenas aunque no sean la más alta del parque. */
    public const FORTI_ACEPTADAS = ['7.4.3.6002'];

    public static function estadoForti(string $producto, string $version, array $maximas): string
    {
        return match (true) {
            isset($maximas[$producto]) && version_compare($version, $maximas[$producto], '>=') => 'ultima',
            in_array($version, self::FORTI_ACEPTADAS, true) => 'ultima',
            (int) $version >= 7 => 'desactualizada',
            default             => 'obsoleta',
        };
    }

    public const ESTADOS_FORTI = [
        'ultima'         => ['última',         'background:#dcfce7;color:#15803d;border-color:#86efac'],
        'desactualizada' => ['desactualizada', 'background:#fef3c7;color:#b45309;border-color:#fde68a'],
        'obsoleta'       => ['obsoleta',       'background:#fee2e2;color:#b91c1c;border-color:#fca5a5'],
    ];

    /* ── Ficha de un equipo ──────────────────────────────────────────────── */

    public function equipo(int $id): ?object
    {
        return $this->db()
            ->table('glpi_computers as c')
            ->leftJoin('glpi_users as u', 'u.id', '=', 'c.users_id')
            ->leftJoin('glpi_manufacturers as man', 'man.id', '=', 'c.manufacturers_id')
            ->leftJoin('glpi_computermodels as cm', 'cm.id', '=', 'c.computermodels_id')
            ->leftJoin('glpi_locations as loc', 'loc.id', '=', 'c.locations_id')
            ->leftJoin('glpi_computertypes as ct', 'ct.id', '=', 'c.computertypes_id')
            ->leftJoin('glpi_items_operatingsystems as ios', function ($j) {
                $j->on('ios.items_id', '=', 'c.id')
                  ->where('ios.itemtype', 'Computer')
                  ->where('ios.is_deleted', 0);
            })
            ->leftJoin('glpi_operatingsystems as os', 'os.id', '=', 'ios.operatingsystems_id')
            ->select([
                'c.id',
                'c.name as nombre_equipo',
                'c.serial as numero_serie',
                'c.otherserial as numero_inventario',
                'c.uuid',
                'c.contact as usuario_alternativo',
                'c.users_id',
                'c.comment',
                'c.date_creation',
                'c.date_mod',
                DB::raw("TRIM(CONCAT(IFNULL(u.firstname,''), ' ', IFNULL(u.realname,''))) as nombre_usuario"),
                'u.phone as telefono_usuario',
                'man.name as marca',
                'cm.name as modelo',
                'loc.completename as ubicacion',
                'os.name as sistema_operativo',
                'ct.name as tipo',
            ])
            ->where('c.id', $id)
            ->where('c.is_deleted', 0)
            ->groupBy('c.id')
            ->first();
    }

    /** Procesador, RAM total y disco principal de un equipo. */
    public function hardwareDe(int $computerId): array
    {
        $procesador = $this->db()->table('glpi_items_deviceprocessors as ip')
            ->join('glpi_deviceprocessors as dp', 'dp.id', '=', 'ip.deviceprocessors_id')
            ->where('ip.itemtype', 'Computer')
            ->where('ip.items_id', $computerId)
            ->where('ip.is_deleted', 0)
            ->value('dp.designation');

        $ramMb = $this->db()->table('glpi_items_devicememories')
            ->where('itemtype', 'Computer')->where('items_id', $computerId)
            ->where('is_deleted', 0)->sum('size');

        $discoMb = $this->db()->table('glpi_items_deviceharddrives')
            ->where('itemtype', 'Computer')->where('items_id', $computerId)
            ->where('is_deleted', 0)->max('capacity');

        return [
            'procesador' => $procesador,
            'ram'        => $ramMb   ? $this->formatoCapacidad((int) $ramMb)   : null,
            'disco'      => $discoMb ? $this->formatoCapacidad((int) $discoMb) : null,
        ];
    }

    /** Datos del agente de inventario, si el equipo tiene uno. */
    public function agenteDe(int $computerId): ?object
    {
        return $this->db()
            ->table('glpi_agents')
            ->where('itemtype', 'Computer')
            ->where('items_id', $computerId)
            ->orderByDesc('last_contact')
            ->select('name', 'version', 'deviceid', 'last_contact')
            ->first();
    }

    /** Antivirus registrados en el equipo, los activos primero. */
    public function antivirusDe(int $computerId): Collection
    {
        return $this->db()
            ->table('glpi_itemantiviruses')
            ->where('itemtype', 'Computer')
            ->where('items_id', $computerId)
            ->where('is_deleted', 0)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->select('name', 'antivirus_version', 'signature_version',
                     'is_active', 'is_uptodate', 'date_expiration')
            ->get();
    }

    /**
     * Software instalado que corresponde al antivirus corporativo (la lista del
     * dominio del equipo).
     *
     * Sirve de respaldo en la ficha: cuando el agente no reportó el AV en
     * `glpi_itemantiviruses`, esto confirma que el producto igual está instalado.
     */
    public function antivirusSoftwareDe(int $computerId, array $lista): Collection
    {

        if (!$lista) return collect();

        return $this->db()
            ->table('glpi_items_softwareversions as isv')
            ->join('glpi_softwareversions as sv', 'sv.id', '=', 'isv.softwareversions_id')
            ->join('glpi_softwares as s', 's.id', '=', 'sv.softwares_id')
            ->where('isv.items_id', $computerId)
            ->where('isv.itemtype', 'Computer')
            ->where(fn($w) => $this->orNombres($w, 's.name', $lista))
            ->orderBy('s.name')
            ->select('s.name', 'sv.name as version')
            ->get();
    }

    /** Convierte MB a GB o TB redondeado (ej: 32768 → "32 GB"). */
    public function formatoCapacidad(int $mb): string
    {
        // Discos comerciales usan base decimal: 1 TB ≈ 1.000.000 MB
        if ($mb >= 950000) {
            return round($mb / 1000000, $mb < 1500000 ? 0 : 1) . ' TB';
        }
        $gb = $mb / 1024;
        if ($gb >= 1) {
            return round($gb) . ' GB';
        }
        return $mb . ' MB';
    }
}
