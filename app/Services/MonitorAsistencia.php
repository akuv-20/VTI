<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Monitor en vivo de la mesa de ayuda, para la TV de asistencia: la cola y
 * su antigüedad, la carga de cada técnico, lo que entra y se resuelve hoy, la
 * actividad reciente y la tendencia de las últimas semanas.
 *
 * Lee el GLPI de Unifrutti con los mismos criterios que RankingTickets (la
 * sesión de MySQL en hora de Chile, el país del técnico por su ubicación).
 *
 * Dos lecturas con caché distinta, para no castigar a GLPI:
 *   - vivo():      la cola, el día y la actividad. Se refresca cada 20 s.
 *   - historico(): tendencias, mapa de calor, mes y podio. Cada 5 min.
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
    private const ESTANCADO_DIAS = 7;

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
        $z     = RankingTickets::ZONA;
        $ahora = now($z);
        $hoy   = $ahora->copy()->startOfDay();
        $base  = fn() => $db->table('glpi_tickets as t')->where('t.is_deleted', 0);

        // Últimos 30 días: entradas, soluciones y la cola al cierre de cada día.
        $inicio = $hoy->copy()->subDays(29);
        $creados = $base()->where('t.date', '>=', $inicio->toDateTimeString())
            ->selectRaw('date(t.date) as d, count(*) as n')->groupBy('d')->pluck('n', 'd');
        $solucionados = $base()->where('t.solvedate', '>=', $inicio->toDateTimeString())
            ->selectRaw('date(t.solvedate) as d, count(*) as n')->groupBy('d')->pluck('n', 'd');

        $dias = [];
        $colaSql = [];
        $binds = [];
        for ($d = $inicio->copy(); $d->lte($hoy); $d->addDay()) {
            $fin = $d->isSameDay($hoy) ? $ahora->toDateTimeString() : $d->copy()->endOfDay()->toDateTimeString();
            $dias[] = $d->toDateString();
            // Abierto al cierre del día: ya existía y no se había resuelto.
            $colaSql[] = 'sum(t.date <= ? and coalesce(t.solvedate, t.closedate) is null or t.date <= ? and coalesce(t.solvedate, t.closedate) > ?)';
            array_push($binds, $fin, $fin, $fin);
        }
        $cola = (array) $base()->where('t.date', '<=', $ahora->toDateTimeString())
            ->where(fn($q) => $q->whereRaw('coalesce(t.solvedate, t.closedate) is null')
                ->orWhereRaw('coalesce(t.solvedate, t.closedate) >= ?', [$inicio->toDateTimeString()]))
            ->selectRaw(implode(', ', array_map(fn($s, $i) => "{$s} as c{$i}", $colaSql, array_keys($colaSql))), $binds)
            ->first();

        $tendencia = array_map(fn($d, $i) => [
            'dia'          => $d,
            'creados'      => (int) ($creados[$d] ?? 0),
            'solucionados' => (int) ($solucionados[$d] ?? 0),
            'cola'         => (int) ($cola["c{$i}"] ?? 0),
        ], $dias, array_keys($dias));

        // Mapa de calor de entradas: día de la semana × hora, últimas 4 semanas.
        $calor = $base()->where('t.date', '>=', $hoy->copy()->subWeeks(4)->toDateTimeString())->where('t.date', '<', $hoy->toDateTimeString())
            ->selectRaw('weekday(t.date) as dia, hour(t.date) as h, count(*) as n')->groupBy('dia', 'h')->get();
        $mapa = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($calor as $c) $mapa[(int) $c->dia][(int) $c->h] = round($c->n / 4, 1);

        return [
            'tendencia'  => $tendencia,
            'calor'      => $mapa,
            // La curva «normal» de hoy: el promedio por hora de este mismo día de la semana.
            'hora_normal' => $mapa[$ahora->dayOfWeekIso - 1],
            'mes'        => $this->mes($base, $ahora),
            'podio'      => $this->podio($ahora),
        ];
    }

    /** El mes en curso contra el mismo tramo del mes anterior (del 1 al día de hoy). */
    private function mes(\Closure $base, Carbon $ahora): array
    {
        $medir = function (Carbon $desde, Carbon $hasta) use ($base) {
            $d = $desde->toDateTimeString();
            $h = $hasta->toDateTimeString();
            $c = $base()->whereBetween('t.date', [$d, $h])
                ->selectRaw('count(*) as creados, coalesce(sum(t.type = 1), 0) as incidentes, coalesce(sum(t.type = 2), 0) as solicitudes')->first();
            $s = $base()->whereBetween('t.solvedate', [$d, $h])
                ->selectRaw('count(*) as solucionados, avg(nullif(t.solve_delay_stat, 0)) as seg')
                ->selectRaw('sum(t.solve_delay_stat > 0 and t.solve_delay_stat <= 86400) as en_24h, sum(t.solve_delay_stat > 0) as con_tiempo')->first();

            return [
                'creados'      => (int) $c->creados,
                'incidentes'   => (int) $c->incidentes,
                'solicitudes'  => (int) $c->solicitudes,
                'solucionados' => (int) $s->solucionados,
                'horas_resolucion' => $s->seg !== null ? round($s->seg / 3600, 1) : null,
                'pct_24h'      => (int) $s->con_tiempo > 0 ? round($s->en_24h * 100 / $s->con_tiempo) : null,
            ];
        };

        $antes = $ahora->copy()->subMonthNoOverflow();

        return [
            'nombre'   => ucfirst($ahora->copy()->locale('es')->isoFormat('MMMM')),
            'actual'   => $medir($ahora->copy()->startOfMonth(), $ahora),
            'anterior' => $medir($antes->copy()->startOfMonth(), $antes),
        ];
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
