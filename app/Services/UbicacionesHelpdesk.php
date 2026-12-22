<?php

namespace App\Services;

use App\Models\MigracionGlpiEquipo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Copia a Helpdesk la ubicación que el equipo tenía en el GLPI en retiro: el
 * agente no la informa, así que los migrados llegaron sin ella. Provisorio,
 * parte de Migración GLPI.
 *
 * Solo toca equipos sin ubicación en Helpdesk, y solo ese campo. A cuál de
 * Helpdesk va cada una es la misma tabla de Cargar a Helpdesk.
 */
class UbicacionesHelpdesk
{
    /** Equipos por envío; ver CargaHelpdesk::TANDA. */
    public const TANDA     = 10;
    private const SEGUNDOS = 20;

    public function __construct(private MigracionGlpi $mig, private CargaHelpdesk $carga) {}

    /**
     * Están en Helpdesk sin ubicación y se sabe la que tenían. Por id de
     * Helpdesk. `aviso` dice por qué dudar: esos se marcan a mano.
     */
    public function pendientes(): Collection
    {
        $sin = $this->computadores()->where('locations_id', 0)->pluck('name', 'id');

        return $this->conocidas()->whereIn('helpdesk_id', $sin->keys())->get()
            ->unique('helpdesk_id')->keyBy('helpdesk_id')
            ->each(function ($e) use ($sin) {
                $ahora = trim($sin[$e->helpdesk_id]);
                $e->setAttribute('aviso', match (true) {
                    // Con otro nombre suele ser un equipo reasignado: pudo cambiar de lugar.
                    strcasecmp($ahora, trim($e->nombre)) !== 0 => "Hoy se llama {$ahora}: pudo cambiar de lugar",
                    $e->serial_clave === '' && !$e->uuid && !$e->cargado_id => 'Coincide solo por el nombre',
                    default => null,
                });
            });
    }

    /** Ubicación vieja => id en Helpdesk, o null si falta elegirla. */
    public function mapa(Collection $pendientes): array
    {
        return $this->carga->ubicaciones($pendientes->pluck('ubicacion'));
    }

    /**
     * Dónde quedaron en Helpdesk los de cada ubicación vieja que ya tienen una:
     * la pista para las que no se llaman igual.
     *
     * @return Collection<string, Collection<string,int>> vieja => [nombre en Helpdesk => equipos]
     */
    public function pistas(): Collection
    {
        $con = DB::connection($this->mig->destino()->conexion())->table('glpi_computers as c')
            ->join('glpi_locations as l', 'l.id', '=', 'c.locations_id')
            ->where('c.is_deleted', 0)->pluck('l.completename', 'c.id');

        return $this->conocidas()->whereIn('helpdesk_id', $con->keys())->get(['ubicacion', 'helpdesk_id'])
            ->groupBy('ubicacion')
            ->map(fn($g) => $g->countBy(fn($e) => $con[$e->helpdesk_id])->sortDesc());
    }

    /**
     * Pone la ubicación a una tanda. Un rechazo no detiene a los demás; un
     * token malo, la falta de permiso o una caída de conexión sí (`corte`).
     *
     * @param  int[] $ids ids de Helpdesk
     * @return array{ok: int[], errores: array<int,string>, corte: ?\Throwable}
     */
    public function copiar(GlpiApi $api, array $ids): array
    {
        $ok = $errores = [];
        $corte = null;
        $hasta = microtime(true) + self::SEGUNDOS;

        // Con lo que hay ahora en Helpdesk: si alguien ya se la puso, no se pisa.
        $pendientes = $this->pendientes();
        $mapa       = $this->mapa($pendientes);

        try {
            $api->lote(function (GlpiApi $api) use ($ids, $pendientes, $mapa, $hasta, &$ok, &$errores) {
                foreach ($ids as $id) {
                    if (microtime(true) > $hasta) break;

                    $e = $pendientes->get($id);
                    if (!$e) { $errores[$id] = 'Ya tiene ubicación en Helpdesk o ya no está.'; continue; }
                    if (!($destino = $mapa[$e->ubicacion] ?? null)) { $errores[$id] = 'Falta elegir a qué ubicación va.'; continue; }

                    try {
                        $api->actualizar('Computer', $id, ['locations_id' => $destino]);
                        $ok[] = $id;
                    } catch (GlpiApiException $ex) {
                        if ($ex->esTokenInvalido() || $ex->esAppTokenMalo() || $ex->esFaltaDePermiso()) throw $ex;
                        report($ex);
                        $errores[$id] = \Illuminate\Support\Str::after($ex->getMessage(), '»: ');
                    }
                }
            });
        } catch (\Throwable $ex) {
            report($ex);
            $corte = $ex;
        }

        if ($ok) InventarioUnificado::olvidar($this->mig->destino());

        return compact('ok', 'errores', 'corte');
    }

    private function conocidas()
    {
        return MigracionGlpiEquipo::whereNotNull('ubicacion')->where('ubicacion', '<>', '')->orderBy('nombre');
    }

    private function computadores()
    {
        return DB::connection($this->mig->destino()->conexion())->table('glpi_computers')
            ->where('is_deleted', 0)->where('is_template', 0);
    }
}
