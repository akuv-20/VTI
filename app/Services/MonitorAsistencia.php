<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Monitor en vivo de la mesa de ayuda, para la TV de asistencia: la cola y
 * su antigüedad, la carga de cada técnico, lo que entra y se resuelve hoy, la
 * actividad reciente y el análisis del mes contra el anterior.
 *
 * Lee el GLPI de Unifrutti con los mismos criterios que RankingTickets (la
 * sesión de MySQL en hora de Chile, el país del técnico por su ubicación).
 *
 * Dos lecturas con caché distinta, para no castigar a GLPI:
 *   - vivo():      la cola, el día y la actividad. Se refresca cada 20 s.
 *   - historico(): el mes contra el anterior, lo resuelto de cada semana,
 *                  los temas del mes y el podio. Cada 5 min.
 * Como en el resto de las integraciones, el fallo se cachea igual que el éxito.
 *
 * Estados de GLPI: 1 nuevo · 2 en curso (asignado) · 3 en curso
 * (planificado) · 4 en espera · 5 solucionado · 6 cerrado.
 */
class MonitorAsistencia
{
    private const CACHE_VIVO      = 20;
    private const CACHE_HISTORICO = 300;
    private const CACHE_ERROR     = 30;

    private const ABIERTOS = [1, 2, 3, 4];

    /** Cuántas filas de cada lista se mandan a la pantalla. */
    private const SIN_ASIGNAR = 9;
    private const ACTIVIDAD   = 14;

    /** Tramos de antigüedad de la cola: clave => [desde días, hasta días). */
    public const TRAMOS = [
        'd1'  => ['< 1 día',    0,  1],
        'd3'  => ['1–3 días',   1,  3],
        'd7'  => ['3–7 días',   3,  7],
        'd30' => ['7–30 días',  7,  30],
        'mas' => ['> 30 días',  30, null],
    ];

    /** Días sin ninguna modificación para considerar un ticket «estancado». */
    public const ESTANCADO_DIAS = 7;

    public function vivo(): array
    {
        return $this->recordar('asis_vivo', self::CACHE_VIVO, fn() => $this->leerVivo());
    }

    public function historico(): array
    {
        // La fecha en la clave: el promedio por hora depende del día de la semana.
        $clave = 'asis_historico_' . now(RankingTickets::ZONA)->toDateString();

        return $this->recordar($clave, self::CACHE_HISTORICO, fn() => $this->leerHistorico());
    }

    private function recordar(string $clave, int $ttl, \Closure $leer): array
    {
        $guardado = Cache::get($clave);
        if ($guardado !== null) return $guardado;

        try {
            $r = ['ok' => true] + $leer() + ['generado' => now()->timestamp];
            Cache::put($clave, $r, $ttl);
        } catch (\Throwable $e) {
            report($e);
            $r = ['ok' => false, 'error' => $e->getMessage(), 'generado' => now()->timestamp];
            Cache::put($clave, $r, self::CACHE_ERROR);
        }

        return $r;
    }

    private function db()
    {
        $db = DB::connection(DominioInventario::oFalla(RankingTickets::DOMINIO)->glpi());
        $db->statement("SET time_zone = '" . now(RankingTickets::ZONA)->format('P') . "'");

        return $db;
    }

    /* ── En vivo ──────────────────────────────────────────────────────────── */

    private function leerVivo(): array
    {
        $db    = $this->db();
        $z     = RankingTickets::ZONA;
        $ahora = now($z);
        $hoy   = $ahora->copy()->startOfDay();
        $base  = fn() => $db->table('glpi_tickets as t')->where('t.is_deleted', 0);
        $abiertos = fn() => $base()->whereIn('t.status', self::ABIERTOS);
        $sinTecnico = fn($q) => $q->whereNotExists(fn($s) => $s->selectRaw('1')->from('glpi_tickets_users as x')
            ->whereColumn('x.tickets_id', 't.id')->where('x.type', 2));

        $porEstado = $abiertos()->selectRaw('t.status, count(*) as n')->groupBy('t.status')->pluck('n', 'status');

        // Antigüedad de la cola, por fecha de apertura.
        $tramoSql = $this->tramoSql($ahora);
        $tramos = $abiertos()->selectRaw("{$tramoSql} as tramo, count(*) as n")->groupBy('tramo')->pluck('n', 'tramo');

        // Carga de cada técnico asignado, con su antigüedad y lo que espera.
        $filasTec = $abiertos()
            ->join('glpi_tickets_users as tu', fn($j) => $j->on('tu.tickets_id', '=', 't.id')->where('tu.type', 2))
            ->join('glpi_users as u', 'u.id', '=', 'tu.users_id')
            ->leftJoin('glpi_locations as l', 'l.id', '=', 'u.locations_id')
            ->selectRaw("u.id, u.name, u.firstname, u.realname, l.completename as ubicacion, {$tramoSql} as tramo, count(distinct t.id) as n")
            ->selectRaw('sum(t.status = 4) as espera, min(t.date) as mas_viejo')
            ->groupBy('u.id', 'u.name', 'u.firstname', 'u.realname', 'l.completename', 'tramo')
            ->get();

        $tecnicos = [];
        foreach ($filasTec as $f) {
            $t = $tecnicos[$f->id] ??= [
                'id'     => (int) $f->id,
                'nombre' => self::nombreCorto($f),
                'pais'   => RankingTickets::paisDe($f->ubicacion),
                'total'  => 0,
                'espera' => 0,
                'tramos' => array_fill_keys(array_keys(self::TRAMOS), 0),
                'mas_viejo' => null,
            ];
            $t['total']  += (int) $f->n;
            $t['espera'] += (int) $f->espera;
            $t['tramos'][$f->tramo] = (int) $f->n;
            $viejo = $f->mas_viejo ? Carbon::parse($f->mas_viejo, $z)->timestamp : null;
            if ($viejo && (!$t['mas_viejo'] || $viejo < $t['mas_viejo'])) $t['mas_viejo'] = $viejo;
            $tecnicos[$f->id] = $t;
        }
        $tecnicos = collect($tecnicos)->sortByDesc('total')->values();

        // Cola por área: la raíz de la categoría, partida en incidentes y solicitudes.
        $areas = $abiertos()
            ->leftJoin('glpi_itilcategories as c', 'c.id', '=', 't.itilcategories_id')
            ->selectRaw("coalesce(nullif(substring_index(c.completename, ' > ', 1), ''), 'Sin categoría') as area")
            ->selectRaw('sum(t.type = 1) as incidentes, sum(t.type = 2) as solicitudes, count(*) as total')
            ->selectRaw('sum(t.date >= ?) as hoy', [$hoy->toDateTimeString()])
            ->groupBy('area')->orderByDesc('total')->get()
            ->map(fn($r) => ['area' => $r->area, 'incidentes' => (int) $r->incidentes, 'solicitudes' => (int) $r->solicitudes,
                             'total' => (int) $r->total, 'hoy' => (int) $r->hoy])->all();

        // Hoy, hora a hora.
        $porHora = fn($col) => $base()->where("t.{$col}", '>=', $hoy->toDateTimeString())
            ->selectRaw("hour(t.{$col}) as h, count(*) as n")->groupBy('h')->pluck('n', 'h');
        $creadosHora = $porHora('date');
        $solucHora   = $porHora('solvedate');
        $horas = fn($p) => array_map(fn($h) => (int) ($p[$h] ?? 0), range(0, 23));

        $ayer = $hoy->copy()->subDay();

        return [
            'cola' => [
                'total'        => (int) $porEstado->sum(),
                'nuevos'       => (int) ($porEstado[1] ?? 0),
                'en_curso'     => (int) ($porEstado[2] ?? 0) + (int) ($porEstado[3] ?? 0),
                'espera'       => (int) ($porEstado[4] ?? 0),
                'sin_tecnico'  => $sinTecnico($abiertos())->count(),
                'sin_tecnico_desde' => optional($sinTecnico($abiertos())->min('t.date'), fn($f) => Carbon::parse($f, $z)->timestamp),
                'vencidos'     => $abiertos()->whereNotNull('t.time_to_resolve')->where('t.time_to_resolve', '<', $ahora->toDateTimeString())->count(),
                'estancados'   => $abiertos()->where('t.date_mod', '<', $ahora->copy()->subDays(self::ESTANCADO_DIAS)->toDateTimeString())->count(),
                'por_aprobar'  => $abiertos()->whereExists(fn($s) => $s->selectRaw('1')->from('glpi_ticketvalidations as v')
                                    ->whereColumn('v.tickets_id', 't.id')->where('v.status', 2))->count(),
                'por_cerrar'   => $base()->where('t.status', 5)->count(),
                'por_pais'     => $tecnicos->groupBy('pais')->map->sum('total')->only(['chile', 'peru'])->all() + ['chile' => 0, 'peru' => 0],
                'tramos'       => collect(self::TRAMOS)->map(fn($d, $k) => (int) ($tramos[$k] ?? 0))->all(),
            ],
            'hoy' => [
                'creados'      => $base()->where('t.date', '>=', $hoy->toDateTimeString())->count(),
                'solucionados' => $base()->where('t.solvedate', '>=', $hoy->toDateTimeString())->count(),
                'cerrados'     => $base()->where('t.closedate', '>=', $hoy->toDateTimeString())->count(),
                // Lo mismo, ayer hasta esta misma hora: para la flecha de comparación.
                'creados_ayer'      => $base()->whereBetween('t.date', [$ayer->toDateTimeString(), $ahora->copy()->subDay()->toDateTimeString()])->count(),
                'solucionados_ayer' => $base()->whereBetween('t.solvedate', [$ayer->toDateTimeString(), $ahora->copy()->subDay()->toDateTimeString()])->count(),
                'creados_hora'      => $horas($creadosHora),
                'solucionados_hora' => $horas($solucHora),
            ],
            'tecnicos'    => $tecnicos->all(),
            'areas'       => $areas,
            'sin_asignar' => $this->sinAsignar($db, $sinTecnico),
            'actividad'   => $this->actividad($db, $ahora),
        ];
    }

    /** CASE que pone cada ticket abierto en su tramo de antigüedad. */
    private function tramoSql(Carbon $ahora): string
    {
        $partes = [];
        foreach (self::TRAMOS as $clave => [, , $hasta]) {
            if ($hasta === null) continue;
            $limite = $ahora->copy()->subDays($hasta)->toDateTimeString();
            $partes[] = "when t.date >= '{$limite}' then '{$clave}'";
        }

        return 'case ' . implode(' ', $partes) . " else 'mas' end";
    }

    /**
     * Tickets abiertos que nadie ha tomado, del más nuevo al más antiguo: así
     * el panel se mueve con lo que va entrando. El más antiguo se informa
     * aparte (cola.sin_tecnico_desde).
     */
    private function sinAsignar($db, \Closure $sinTecnico): array
    {
        $filas = $sinTecnico($db->table('glpi_tickets as t')->where('t.is_deleted', 0)->whereIn('t.status', self::ABIERTOS))
            ->leftJoin('glpi_itilcategories as c', 'c.id', '=', 't.itilcategories_id')
            ->orderByDesc('t.date')->limit(self::SIN_ASIGNAR)
            ->get(['t.id', 't.name', 't.date', 't.type', 't.priority', 'c.completename as categoria']);

        $solicitantes = $this->usuariosDe($db, $filas->pluck('id')->all(), 1);

        return $filas->map(fn($t) => [
            'id'          => (int) $t->id,
            'titulo'      => Str::limit(trim($t->name), 80),
            'fecha'       => $t->date ? Carbon::parse($t->date, RankingTickets::ZONA)->timestamp : null,
            'tipo'        => (int) $t->type === 1 ? 'incidente' : 'solicitud',
            'prioridad'   => (int) $t->priority,
            'categoria'   => self::categoriaCorta($t->categoria),
            'solicitante' => $solicitantes[$t->id] ?? null,
        ])->values()->all();
    }

    /**
     * Lo último que pasó en la mesa: tickets que entran, soluciones,
     * seguimientos y tareas. Cada evento lleva una clave estable para que la
     * pantalla sepa cuáles son nuevos.
     */
    private function actividad($db, Carbon $ahora): array
    {
        // Con tope en «ahora»: las tareas planificadas traen fechas futuras.
        $rango = [$ahora->copy()->subDay()->toDateTimeString(), $ahora->toDateTimeString()];

        $eventos = collect($db->select("
            (select 'nuevo' as tipo, t.id as ticket, t.date as fecha, null as users_id, t.id as ref
               from glpi_tickets t where t.is_deleted = 0 and t.date between ? and ?)
            union all
            (select 'solucion', s.items_id, s.date_creation, s.users_id, s.id
               from glpi_itilsolutions s where s.itemtype = 'Ticket' and s.date_creation between ? and ?)
            union all
            (select 'seguimiento', f.items_id, f.date, f.users_id, f.id
               from glpi_itilfollowups f where f.itemtype = 'Ticket' and f.date between ? and ?)
            union all
            (select 'tarea', k.tickets_id, k.date, k.users_id, k.id
               from glpi_tickettasks k where k.date between ? and ?)
            order by fecha desc limit " . self::ACTIVIDAD, array_merge($rango, $rango, $rango, $rango)));

        if ($eventos->isEmpty()) return [];

        $ids = $eventos->pluck('ticket')->unique()->all();
        $tickets = $db->table('glpi_tickets as t')->whereIn('t.id', $ids)
            ->leftJoin('glpi_itilcategories as c', 'c.id', '=', 't.itilcategories_id')
            ->get(['t.id', 't.name', 't.type', 'c.completename as categoria'])->keyBy('id');
        $usuarios = $db->table('glpi_users')->whereIn('id', $eventos->pluck('users_id')->filter()->unique()->all())
            ->get(['id', 'name', 'firstname', 'realname'])->keyBy('id');
        $solicitantes = $this->usuariosDe($db, $eventos->where('tipo', 'nuevo')->pluck('ticket')->all(), 1);

        return $eventos->map(function ($e) use ($tickets, $usuarios, $solicitantes) {
            $t = $tickets[$e->ticket] ?? null;
            $u = $e->users_id ? ($usuarios[$e->users_id] ?? null) : null;

            return [
                'clave'     => "{$e->tipo}-{$e->ref}",
                'tipo'      => $e->tipo,
                'ticket'    => (int) $e->ticket,
                'titulo'    => $t ? Str::limit(trim($t->name), 70) : '',
                'categoria' => self::categoriaCorta($t?->categoria),
                'clase'     => $t && (int) $t->type === 1 ? 'incidente' : 'solicitud',
                'fecha'     => Carbon::parse($e->fecha, RankingTickets::ZONA)->timestamp,
                'quien'     => $e->tipo === 'nuevo' ? ($solicitantes[$e->ticket] ?? null) : ($u ? self::nombreCorto($u) : null),
            ];
        })->values()->all();
    }

    /** Primer usuario de cada ticket con ese rol (1 solicitante, 2 técnico), por nombre corto. */
    private function usuariosDe($db, array $tickets, int $tipo): array
    {
        if (!$tickets) return [];

        return $db->table('glpi_tickets_users as tu')->where('tu.type', $tipo)->whereIn('tu.tickets_id', $tickets)
            ->join('glpi_users as u', 'u.id', '=', 'tu.users_id')
            ->orderBy('tu.id')
            ->get(['tu.tickets_id', 'u.name', 'u.firstname', 'u.realname'])
            ->groupBy('tickets_id')
            ->map(fn($g) => self::nombreCorto($g->first()))
            ->all();
    }

    /* ── Histórico ────────────────────────────────────────────────────────── */

    private function leerHistorico(): array
    {
        $db    = $this->db();
        $ahora = now(RankingTickets::ZONA);
        $base  = fn() => $db->table('glpi_tickets as t')->where('t.is_deleted', 0);

        return [
            'mes'       => $this->mes($base, $ahora),
            'cohortes'  => $this->cohortes($base, $ahora),
            'temas'     => $this->temas($base, $ahora),
            'podio'     => $this->podio($ahora),
        ];
    }

    /**
     * El mes en curso contra el mismo tramo del mes anterior (del 1 al día de
     * hoy): volumen, tasa de resolución por tipo, cumplimiento del plazo y
     * tiempo de resolución por tipo.
     *
     * La tasa de resolución es solucionados ÷ entrados en el tramo: sobre
     * 100 % la mesa resuelve más de lo que entra y la cola baja. «Dentro de
     * plazo» mira los solucionados que tenían fecha límite (time_to_resolve).
     */
    private function mes(\Closure $base, Carbon $ahora): array
    {
        $medir = function (Carbon $desde, Carbon $hasta) use ($base) {
            $d = $desde->toDateTimeString();
            $h = $hasta->toDateTimeString();
            $c = $base()->whereBetween('t.date', [$d, $h])
                ->selectRaw('count(*) as creados, coalesce(sum(t.type = 1), 0) as incidentes, coalesce(sum(t.type = 2), 0) as solicitudes')->first();
            $s = $base()->whereBetween('t.solvedate', [$d, $h])
                ->selectRaw('count(*) as solucionados, coalesce(sum(t.type = 1), 0) as sol_inc, coalesce(sum(t.type = 2), 0) as sol_sol')
                ->selectRaw('avg(nullif(t.solve_delay_stat, 0)) as seg')
                ->selectRaw('avg(case when t.type = 1 then nullif(t.solve_delay_stat, 0) end) as seg_inc')
                ->selectRaw('avg(case when t.type = 2 then nullif(t.solve_delay_stat, 0) end) as seg_sol')
                ->selectRaw('sum(t.solve_delay_stat > 0 and t.solve_delay_stat <= 86400) as en_24h, sum(t.solve_delay_stat > 0) as con_tiempo')
                ->selectRaw('sum(t.time_to_resolve is not null and t.solvedate <= t.time_to_resolve) as en_plazo, sum(t.time_to_resolve is not null) as con_plazo')
                ->first();

            $pct   = fn($a, $b) => (int) $b > 0 ? (int) round($a * 100 / $b) : null;
            $horas = fn($seg) => $seg !== null ? round($seg / 3600, 1) : null;

            return [
                'creados'      => (int) $c->creados,
                'incidentes'   => (int) $c->incidentes,
                'solicitudes'  => (int) $c->solicitudes,
                'solucionados' => (int) $s->solucionados,
                'sol_incidentes'  => (int) $s->sol_inc,
                'sol_solicitudes' => (int) $s->sol_sol,
                'tasa'         => $pct($s->solucionados, $c->creados),
                'tasa_inc'     => $pct($s->sol_inc, $c->incidentes),
                'tasa_sol'     => $pct($s->sol_sol, $c->solicitudes),
                'pct_plazo'    => $pct($s->en_plazo, $s->con_plazo),
                'horas_resolucion' => $horas($s->seg),
                'horas_inc'    => $horas($s->seg_inc),
                'horas_sol'    => $horas($s->seg_sol),
                'pct_24h'      => $pct($s->en_24h, $s->con_tiempo),
            ];
        };

        $antes = $ahora->copy()->subMonthNoOverflow();

        return [
            'nombre'          => ucfirst($ahora->copy()->locale('es')->isoFormat('MMMM')),
            'nombre_anterior' => ucfirst($antes->copy()->locale('es')->isoFormat('MMMM')),
            'dia'             => $ahora->day,
            'actual'          => $medir($ahora->copy()->startOfMonth(), $ahora),
            'anterior'        => $medir($antes->copy()->startOfMonth(), $antes),
        ];
    }

    private const SEMANAS = 8;

    /**
     * ¿Lo que entró ya se resolvió? Los tickets de cada una de las últimas
     * semanas (de lunes a domingo, por fecha de apertura), partidos entre los
     * ya solucionados o cerrados y los que siguen abiertos. Más la misma
     * cuenta para lo que entró en el mes, por tipo.
     */
    private function cohortes(\Closure $base, Carbon $ahora): array
    {
        $lunes = $ahora->copy()->startOfWeek(Carbon::MONDAY);
        $desde = $lunes->copy()->subWeeks(self::SEMANAS - 1);

        $filas = $base()->where('t.date', '>=', $desde->toDateTimeString())
            ->selectRaw('date(t.date - interval weekday(t.date) day) as semana, count(*) as total')
            ->selectRaw('sum(t.status in (5, 6)) as resueltos, sum(t.status = 4) as en_espera')
            ->groupBy('semana')->get()->keyBy('semana');

        $mes = fn(Carbon $f) => rtrim($f->locale('es')->isoFormat('MMM'), '.');   // «oct.» → «oct»
        $semanas = [];
        for ($s = $desde->copy(); $s->lte($lunes); $s->addWeek()) {
            $f = $filas[$s->toDateString()] ?? null;
            $fin = $s->copy()->addDays(6);
            $semanas[] = [
                'desde'     => $s->toDateString(),
                'etiqueta'  => $s->month === $fin->month
                    ? "{$s->day}–{$fin->day} " . $mes($fin)
                    : "{$s->day} " . $mes($s) . "–{$fin->day} " . $mes($fin),
                'actual'    => $s->equalTo($lunes),
                'total'     => (int) ($f->total ?? 0),
                'resueltos' => (int) ($f->resueltos ?? 0),
                'en_espera' => (int) ($f->en_espera ?? 0),
            ];
        }

        $m = $base()->where('t.date', '>=', $ahora->copy()->startOfMonth()->toDateTimeString())
            ->selectRaw('count(*) as total, coalesce(sum(t.status in (5, 6)), 0) as resueltos')
            ->selectRaw('coalesce(sum(t.type = 1), 0) as inc, coalesce(sum(t.type = 1 and t.status in (5, 6)), 0) as inc_res')
            ->selectRaw('coalesce(sum(t.type = 2), 0) as sol, coalesce(sum(t.type = 2 and t.status in (5, 6)), 0) as sol_res')
            ->first();

        return [
            'semanas' => $semanas,
            'mes'     => [
                'total' => (int) $m->total, 'resueltos' => (int) $m->resueltos,
                'incidentes'  => ['total' => (int) $m->inc, 'resueltos' => (int) $m->inc_res],
                'solicitudes' => ['total' => (int) $m->sol, 'resueltos' => (int) $m->sol_res],
            ],
        ];
    }

    private const TEMAS = 7;

    /**
     * Las categorías que más tickets traen en el mes, contra el mismo tramo
     * del mes anterior: dónde crece la demanda. Por categoría completa, con
     * cuántos siguen abiertos.
     */
    private function temas(\Closure $base, Carbon $ahora): array
    {
        $antes = $ahora->copy()->subMonthNoOverflow();
        $rA = [$ahora->copy()->startOfMonth()->toDateTimeString(), $ahora->toDateTimeString()];
        $rB = [$antes->copy()->startOfMonth()->toDateTimeString(), $antes->toDateTimeString()];

        return $base()
            ->leftJoin('glpi_itilcategories as c', 'c.id', '=', 't.itilcategories_id')
            ->where(fn($q) => $q->whereBetween('t.date', $rA)->orWhereBetween('t.date', $rB))
            ->selectRaw("coalesce(c.completename, '') as categoria")
            ->selectRaw('sum(t.date between ? and ?) as actual', $rA)
            ->selectRaw('sum(t.date between ? and ?) as anterior', $rB)
            ->selectRaw('sum(t.date between ? and ? and t.status in (1, 2, 3, 4)) as abiertos', $rA)
            ->selectRaw('sum(t.date between ? and ? and t.type = 1) as incidentes', $rA)
            ->groupBy('categoria')
            ->havingRaw('actual > 0')
            ->orderByDesc('actual')->limit(self::TEMAS)->get()
            ->map(fn($r) => [
                // Sin el nivel «Incidente»/«Solicitud»: el tipo va aparte, en su chip.
                'categoria'  => self::categoriaCorta(implode(' > ', array_filter(array_map('trim', explode('>', $r->categoria)),
                                    fn($p) => !in_array(mb_strtolower($p), ['incidente', 'incidentes', 'solicitud', 'solicitudes'], true))))
                                ?? 'Sin categoría',
                'completa'   => $r->categoria !== '' ? $r->categoria : 'Sin categoría',
                'actual'     => (int) $r->actual,
                'anterior'   => (int) $r->anterior,
                'abiertos'   => (int) $r->abiertos,
                'incidentes' => (int) $r->incidentes,
            ])->values()->all();
    }

    /** Los tres primeros del ranking del mes por país (RankingTickets ya cachea). */
    private function podio(Carbon $ahora): array
    {
        $servicio = new RankingTickets();
        $paises = [];
        foreach (array_keys(RankingTickets::PAISES) as $pais) {
            $r = $servicio->calcular($ahora->copy()->startOfMonth(), $ahora->copy()->endOfMonth(), null, $pais);
            $paises[$pais] = $r['tecnicos']->take(3)->map(fn($t) => [
                'nombre'    => $t['nombre'],
                'iniciales' => $t['iniciales'],
                'total'     => $t['total'],
                'puesto'    => $t['puesto'],
                'color'     => 'hsl(' . (crc32((string) $t['clave']) % 360) . ', 55%, 45%)',
            ])->values()->all();
        }

        return $paises;
    }

    /* ── Formato ──────────────────────────────────────────────────────────── */

    /** «Marco Gonzales» a partir de una fila de glpi_users (vienen en mayúsculas desde el AD). */
    private static function nombreCorto(object $u): string
    {
        $t = fn($s) => mb_convert_case(mb_strtolower(trim((string) $s)), MB_CASE_TITLE, 'UTF-8');
        // A veces el segundo nombre viaja en «realname» («Felipe Alvarez
        // Correa»): con tres palabras o más, el apellido paterno es la penúltima.
        $apellidos = preg_split('/\s+/', $t($u->realname), -1, PREG_SPLIT_NO_EMPTY);
        $apellido  = count($apellidos) >= 3 ? $apellidos[count($apellidos) - 2] : ($apellidos[0] ?? '');
        $corto = trim(Str::before($t($u->firstname) . ' ', ' ') . ' ' . $apellido);

        return $corto !== '' ? $corto : Str::before((string) $u->name, '@');
    }

    /** Las dos últimas partes de la categoría: «Frusys > Remuneraciones > Error» → «Remuneraciones › Error». */
    private static function categoriaCorta(?string $c): ?string
    {
        if (!$c) return null;
        $partes = array_map('trim', explode('>', $c));

        return implode(' › ', array_slice($partes, -2));
    }
}
