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
 *  - Si el registro viejo deja de estar vivo sin haber llegado a Helpdesk, se
 *    da de baja (fuera del total). Si ya llegó, se avisa que el registro viejo
 *    sigue vivo, para mandarlo a la papelera a mano: VTI no escribe en GLPI.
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

    private function aplicar(FuenteGlpi $origen, array $viejos, array $helpdesk): void
    {
        // Índices de Helpdesk para encontrar cada equipo.
        $porSerial = $porUuid = $porNombre = [];
        foreach ($helpdesk as $h) {
            if (($k = InventarioUnificado::claveSerial($h['serial'])) !== '') $porSerial[$k] ??= $h;
            if (($k = strtoupper(trim($h['uuid']))) !== '')                   $porUuid[$k]   ??= $h;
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
        DB::transaction(function () use ($existentes, $porSerial, $porUuid, $porNombre) {
            foreach ($existentes as $f) {
                $h = ($f->serial_clave !== '' ? ($porSerial[$f->serial_clave] ?? null) : null)
                  ?? (($u = strtoupper(trim((string) $f->uuid))) !== '' ? ($porUuid[$u] ?? null) : null)
                  ?? (($f->serial_clave === '' && !$f->uuid) ? ($porNombre[strtoupper(trim($f->nombre))] ?? null) : null);

                $f->fill([
                    'helpdesk_id'       => $h['id'] ?? null,
                    'helpdesk_users_id' => $h ? $h['users_id'] : null,
                    'migrado_at'        => $h['date_creation'] ?? null,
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
        $total      = $migrados + $pendientes;

        return [
            'total'          => $total,
            'migrados'       => $migrados,
            'pendientes'     => $pendientes,
            'pct'            => $total ? round($migrados * 100 / $total, 1) : 0,
            'por_estado'     => $por->all(),
            'sin_usuario'    => $equipos->filter(fn($e) => $e->estado === 'migrado' && (int) $e->helpdesk_users_id === 0)->count(),
            'vivo_en_viejo'  => $equipos->filter(fn($e) => $e->estado === 'migrado' && !$e->origen_eliminado_at)->count(),
            'base'           => $equipos->count(),
        ];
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
