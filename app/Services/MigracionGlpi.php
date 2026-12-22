<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\MigracionGlpiEquipo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Avance de la migración de equipos del GLPI en retiro (glpi.verfrut.cl) al
 * principal (Helpdesk). Módulo PROVISORIO: al terminar la migración se borran
 * este servicio, su controlador, su vista, la tabla y el módulo.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  Cómo decide:
 *
 *  - La base es la tabla migracion_glpi_equipos: cada equipo vivo del GLPI
 *    viejo entra la primera vez que se ve y no sale más. Así el total no baja
 *    a medida que se migra y se borran los registros viejos.
 *  - «Migrado» = su serial (o UUID; el nombre solo si no tiene ninguno de los
 *    dos) existe en Helpdesk. Es el mismo criterio de InventarioUnificado.
 *  - «Cargado» = está en Helpdesk pero su ficha no la mantiene un agente: la
 *    creó VTI (CargaHelpdesk) o alguien a mano. Pasa a «Migrado» solo, cuando
 *    el agente la adopta. Marcado «no se migra» es que nunca llevará agente:
 *    sale del total y su registro viejo ya se puede botar.
 *  - Si el registro viejo deja de estar vivo sin haber llegado a Helpdesk, se
 *    da de baja (fuera del total). Si ya llegó, se avisa que el registro viejo
 *    sigue vivo, y desde aquí se puede mandar a la papelera del GLPI viejo
 *    por su API (mandarAPapelera), con el token personal de quien lo hace.
 *    Solo los que coinciden por serial o UUID: por nombre es poca prueba.
 *  - Los de etiquetado (usuario excluido del GLPI viejo) no se migran salvo
 *    que alguien diga lo contrario; cualquiera se puede marcar «no se migra».
 * ─────────────────────────────────────────────────────────────────────────────
 */
class MigracionGlpi
{
    private const CACHE_SYNC = 'migracion_glpi_sync';
    private const CADA       = 300;   // segundos entre sincronizaciones automáticas

    public function origen(): ?FuenteGlpi  { return FuenteGlpi::enRetiro(); }
    public function destino(): FuenteGlpi  { return FuenteGlpi::principal(); }

    public function diasSinReporte(): int
    {
        return (int) (Configuracion::get('cruce_dias_agente', 90) ?: 90);
    }

    /** Cuándo se sincronizó por última vez (o null). */
    public function sincronizado(): ?Carbon
    {
        $v = Cache::get(self::CACHE_SYNC);

        return $v ? Carbon::parse($v) : null;
    }

    /**
     * Compara los dos GLPI y actualiza la tabla. Sin $forzar no hace nada si
     * se sincronizó hace menos de 5 minutos; con $forzar vuelve a leer GLPI.
     * Un candado evita que dos pestañas lo hagan a la vez.
     */
    public function sincronizar(bool $forzar = false): void
    {
        $origen = $this->origen();
        if (!$origen) return;   // no hay GLPI en retiro: la migración terminó

        if (!$forzar && Cache::has(self::CACHE_SYNC)) return;

        Cache::lock('migracion_glpi_sync_lock', 120)->block(30, function () use ($origen, $forzar) {
            if (!$forzar && Cache::has(self::CACHE_SYNC)) return;   // la hizo otro mientras esperábamos

            if ($forzar) InventarioUnificado::olvidar();

            $inv     = app(InventarioUnificado::class);
            $viejo   = $inv->crudo($origen);
            $helpdesk = $inv->crudo($this->destino());
            foreach ([$origen, $this->destino()] as $i => $f) {
                $r = $i === 0 ? $viejo : $helpdesk;
                if (!$r['ok']) throw new \RuntimeException("No se pudo leer {$f->label()}: {$r['error']}");
            }

            $this->aplicar($origen, $viejo['filas'], $helpdesk['filas']);

            Cache::put(self::CACHE_SYNC, now()->toIso8601String(), self::CADA);
        });
    }

    /** Lo leído ya no vale (se escribió en GLPI): la próxima pantalla vuelve a comparar. */
    public function caducar(): void
    {
        InventarioUnificado::olvidar();
        Cache::forget(self::CACHE_SYNC);
    }

    private function aplicar(FuenteGlpi $origen, array $viejos, array $helpdesk): void
    {
        // Índices de Helpdesk para encontrar cada equipo.
        // Los que mantiene un agente primero: si hay también una ficha manual del
        // mismo equipo, manda la del agente.
        $porSerial = $porUuid = $porNombre = $porId = [];
        usort($helpdesk, fn($a, $b) => ($b['dinamico'] ?? true) <=> ($a['dinamico'] ?? true));
        foreach ($helpdesk as $h) {
            $porId[$h['id']] = $h;
            if (($k = InventarioUnificado::claveSerial($h['serial'])) !== '') $porSerial[$k] ??= $h;
            if (($k = InventarioUnificado::claveUuid($h['uuid'])) !== '')     $porUuid[$k]   ??= $h;
            if (($k = strtoupper(trim($h['nombre']))) !== '')                 $porNombre[$k] ??= $h;
        }

        $existentes = MigracionGlpiEquipo::all()->keyBy('origen_id');
        $vivos = [];

        DB::transaction(function () use ($viejos, $existentes, &$vivos) {
            foreach ($viejos as $v) {
                $vivos[$v['id']] = true;
                $fila = $existentes->get($v['id']) ?? new MigracionGlpiEquipo(['origen_id' => $v['id']]);

                $fila->fill([
                    'nombre'                => mb_substr($v['nombre'], 0, 255),
                    'serial'                => $v['serial'] ?: null,
                    'serial_clave'          => InventarioUnificado::claveSerial($v['serial']),
                    'uuid'                  => $v['uuid'] ?: null,
                    'contact'               => $v['contact'] ?: null,
                    'usuario_origen'        => $v['usuario'] ?: null,
                    'dominio_nombre'        => collect($v['dominios'])->first(fn($d) => str_contains($d, '.')) ?? ($v['dominios'][0] ?? null),
                    'so'                    => $v['so'],
                    'ubicacion'             => $v['ubicacion'],
                    'excluido_auto'         => $v['excluido'],
                    'ultimo_reporte_origen' => $v['agente']['last_contact'] ?? null,
                    'origen_eliminado_at'   => null,
                ]);
                $fila->save();
                $existentes->put($v['id'], $fila);
            }
        });

        // Los que ya no están vivos en el viejo: la fecha de la papelera si está
        // ahí (date_mod), o ahora si se purgó.
        $idos = $existentes->reject(fn($f) => isset($vivos[$f->origen_id]) || $f->origen_eliminado_at)->keys();
        if ($idos->isNotEmpty()) {
            $papelera = DB::connection($origen->conexion())->table('glpi_computers')
                ->whereIn('id', $idos)->where('is_deleted', 1)->pluck('date_mod', 'id');
            foreach ($idos as $id) {
                $existentes[$id]->update(['origen_eliminado_at' => $papelera[$id] ?? now()]);
            }
        }

        // ¿Llegó a Helpdesk? Se revisa siempre, también para los ya migrados:
        // si en Helpdesk lo borran, vuelve a pendiente.
        DB::transaction(function () use ($existentes, $porSerial, $porUuid, $porNombre, $porId) {
            foreach ($existentes as $f) {
                $h = ($f->serial_clave !== '' ? ($porSerial[$f->serial_clave] ?? null) : null)
                  ?? (($u = InventarioUnificado::claveUuid($f->uuid)) !== '' ? ($porUuid[$u] ?? null) : null)
                  ?? ($f->cargado_id ? ($porId[$f->cargado_id] ?? null) : null)
                  ?? (($f->serial_clave === '' && !$f->uuid) ? ($porNombre[strtoupper(trim($f->nombre))] ?? null) : null);

                $f->fill([
                    'helpdesk_id'       => $h['id'] ?? null,
                    'helpdesk_users_id' => $h ? $h['users_id'] : null,
                    'migrado_at'        => $h['date_creation'] ?? null,
                    'helpdesk_sin_agente' => $h ? !($h['dinamico'] ?? true) : false,
                ]);
                if ($f->isDirty()) $f->save();
            }
        });
    }

    /* ── Lectura ─────────────────────────────────────────────────────────── */

    /** Todos los equipos con su estado calculado (atributo `estado`). */
    public function equipos(): Collection
    {
        $dias = $this->diasSinReporte();

        return MigracionGlpiEquipo::orderBy('nombre')->get()
            ->each(fn($e) => $e->setAttribute('estado', $e->estado($dias)));
    }

    /**
     * Cifras del avance. El total son los que hay que migrar: no cuentan los
     * dados de baja ni los que no se migran.
     */
    public function resumen(Collection $equipos): array
    {
        $por = $equipos->countBy('estado');
        $migrados   = $por['migrado'] ?? 0;
        $pendientes = ($por['pendiente'] ?? 0) + ($por['sin_reporte'] ?? 0);
        $cargados   = $equipos->filter(fn($e) => $e->estado === 'cargado' && !$e->noSeMigra())->count();
        $total      = $migrados + $cargados + $pendientes;

        return [
            'total'          => $total,
            'migrados'       => $migrados,
            'cargados'       => $cargados,
            'pendientes'     => $pendientes,
            'pct'            => $total ? round($migrados * 100 / $total, 1) : 0,
            'por_estado'     => $por->all(),
            'sin_usuario'    => $equipos->filter(fn($e) => $e->estado === 'migrado' && (int) $e->helpdesk_users_id === 0)->count(),
            'vivo_en_viejo'  => $this->vivosEnViejo($equipos)->count(),
            'base'           => $equipos->count(),
        ];
    }

    /* ── Papelera del GLPI viejo ──────────────────────────────────────────── */

    /**
     * Ya están en Helpdesk pero su registro viejo sigue vivo. Los cargados que
     * todavía esperan agente no: el viejo puede seguir recibiendo reportes.
     */
    public function vivosEnViejo(Collection $equipos): Collection
    {
        return $equipos->filter(fn($e) => self::listoEnHelpdesk($e) && !$e->origen_eliminado_at);
    }

    private static function listoEnHelpdesk(MigracionGlpiEquipo $e): bool
    {
        return $e->estado === 'migrado' || ($e->estado === 'cargado' && $e->noSeMigra());
    }

    /**
     * Los que se pueden mandar a la papelera desde VTI: de los vivos en el
     * viejo, los que se encontraron en Helpdesk por serial o UUID, o cuya ficha
     * de allá la creó VTI. Si solo
     * coincide el nombre (no tienen ninguno de los dos), se revisan a mano.
     */
    public static function sePuedeBotar(MigracionGlpiEquipo $e): bool
    {
        return self::listoEnHelpdesk($e) && !$e->origen_eliminado_at
            && ($e->serial_clave !== '' || InventarioUnificado::claveUuid($e->uuid) !== ''
                || ($e->cargado_id && $e->cargado_id === $e->helpdesk_id));
    }

    /**
     * Manda a la papelera del GLPI viejo (no purga: se puede restaurar allá)
     * los registros de esos equipos, de a 25 por llamada y en una sola sesión.
     * Los que GLPI acepta quedan con `origen_eliminado_at` y salen de la lista.
     *
     * @return array{ok: string[], errores: array<string, string>}
     */
    public function mandarAPapelera(GlpiApi $api, Collection $equipos): array
    {
        $ok = $errores = [];
        $equipos = $equipos->filter(fn($e) => self::sePuedeBotar($e))->values();

        try {
            $api->lote(function (GlpiApi $api) use ($equipos, &$ok, &$errores) {
                foreach ($equipos->chunk(25) as $lote) {
                    $res = $api->eliminarVarios('Computer', $lote->pluck('origen_id')->all());
                    $idsOk = [];
                    foreach ($lote as $e) {
                        $motivo = array_key_exists($e->origen_id, $res) ? $res[$e->origen_id] : 'GLPI no informó el resultado.';
                        if ($motivo === null) {
                            $idsOk[] = $e->id;
                            $ok[] = $e->nombre;
                        } else {
                            $errores[$e->nombre] = $motivo;
                        }
                    }
                    // Por consulta y no con $e->update(): el modelo trae `estado`
                    // (calculado, no es columna) y se colaría en el UPDATE.
                    if ($idsOk) MigracionGlpiEquipo::whereKey($idsOk)->update(['origen_eliminado_at' => now()]);
                }
            });
        } finally {
            // Aunque se corte a medias, lo que ya salió debe dejar de verse.
            if ($ok) {
                InventarioUnificado::olvidar();
                Cache::forget(self::CACHE_SYNC);
            }
        }

        return ['ok' => $ok, 'errores' => $errores];
    }

    /**
     * Avance por semana (lunes), acumulado, desde la primera migración hasta
     * hoy: [['semana' => 'd/m', 'nuevos' => n, 'acumulado' => n], …].
     */
    public function semanal(Collection $equipos): array
    {
        $fechas = $equipos->where('estado', 'migrado')->pluck('migrado_at')->filter()->sort()->values();
        if ($fechas->isEmpty()) return [];

        $porSemana = $fechas->countBy(fn($f) => $f->copy()->startOfWeek()->toDateString());
        // Lo migrado antes de las últimas 12 semanas va junto en la primera barra.
        $desde = max($fechas->first()->copy()->startOfWeek(), now()->startOfWeek()->subWeeks(11));

        $out = [];
        $acum = $fechas->filter(fn($f) => $f->lt($desde))->count();
        for ($s = $desde->copy(); $s->lte(now()); $s->addWeek()) {
            $n = $porSemana[$s->toDateString()] ?? 0;
            $acum += $n;
            $out[] = ['semana' => $s->format('d/m'), 'nuevos' => $n, 'acumulado' => $acum];
        }

        return $out;
    }
}
