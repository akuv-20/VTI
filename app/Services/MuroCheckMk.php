<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Datos del muro de monitoreo (réplica del «Main Dashboard for all» de
 * CheckMK, con aviso de caídas). Todo lo que se ve en vivo sale de tres
 * consultas a livestatus por la API REST:
 *
 *   1. Hosts: estado, si es firme (hard), desde cuándo, contadores de
 *      servicios en warning/crítico y su carpeta de WATO.
 *   2. Servicios con métricas para las tablas y medidores: CPU, memoria,
 *      todos los discos (Filesystem …), interfaz 1 y uptime.
 *   3. Servicios de las carpetas que muestran un hexágono de servicios (SSL).
 *
 * Qué carpetas y métricas pinta cada panel lo dice config/muro.php; acá solo
 * se juntan los datos, y la pantalla los reparte.
 *
 * Cada parte se cachea según cuánto cambia, y todas las pantallas abiertas
 * comparten esa caché:
 *   - Hosts, 4 s: es lo que dispara la alarma, y CheckMK (smart ping) detecta
 *     una caída en segundos. Es una consulta liviana.
 *   - Métricas y servicios, 15 s: CheckMK solo los actualiza al chequear el
 *     servicio (una vez por minuto, o cada 30 s en los hosts con intervalo
 *     más corto); así el dato llega a lo más 15 s después que a CheckMK. Es
 *     la consulta más pesada: bajarla más ya casi no gana nada.
 * El fallo se cachea igual que el éxito, para no golpear a CheckMK si está caído.
 */
class MuroCheckMk
{
    private const CACHE_HOSTS    = 4;  // segundos
    private const CACHE_METRICAS = 15;

    /** Servicios cuyas métricas se muestran en tablas, medidores y números. */
    /** «Interface 2» es el respaldo de los hosts sin «Interface 1» (algunos Linux y Windows). */
    private const SERVICIOS_METRICAS = ['CPU utilization', 'Memory', 'Filesystem C:/', 'Interface 1', 'Interface 2', 'Uptime'];

    public function __construct(private CheckMkClient $cmk = new CheckMkClient()) {}

    /** Estado completo para la pantalla: hosts al día y métricas de hace a lo más 15 s. */
    public function estado(): array
    {
        $hosts    = $this->recordar('muro_hosts', self::CACHE_HOSTS, fn() => $this->hosts());
        $metricas = $this->recordar('muro_metricas', self::CACHE_METRICAS, fn() => [
            'metricas'  => $this->metricas(),
            'servicios' => $this->serviciosPorCarpeta(),
        ]);

        if (!$hosts['ok'] || !$metricas['ok']) {
            return ['ok' => false, 'error' => $hosts['error'] ?? $metricas['error'], 'generado' => now()->timestamp];
        }

        return ['ok' => true, 'hosts' => $hosts['datos']] + $metricas['datos'] + ['generado' => $hosts['generado']];
    }

    /** Consulta cacheada; el error también se guarda, el mismo tiempo. */
    private function recordar(string $clave, int $ttl, \Closure $consulta): array
    {
        $guardado = Cache::get($clave);
        if ($guardado !== null) return $guardado;

        try {
            $resultado = ['ok' => true, 'datos' => $consulta(), 'generado' => now()->timestamp];
        } catch (\Throwable $e) {
            report($e);
            $resultado = ['ok' => false, 'error' => $e->getMessage()];
        }

        Cache::put($clave, $resultado, $ttl);

        return $resultado;
    }

    /* ── Hosts ────────────────────────────────────────────────────────────── */

    /**
     * Un registro por host, por nombre.
     *
     * `cambio` es el último cambio de estado FIRME: es la identidad de una
     * caída. La pantalla avisa una sola vez por host+cambio, así que un host
     * que sigue caído no vuelve a sonar, y uno que vuelve y cae de nuevo sí.
     */
    private function hosts(): array
    {
        $filas = $this->cmk->consultarHosts([
            'name', 'state', 'state_type', 'has_been_checked', 'last_hard_state_change',
            'scheduled_downtime_depth', 'num_services_warn', 'num_services_crit', 'filename', 'labels',
        ]);

        $hosts = [];
        foreach ($filas as $h) {
            $nombre = $h['name'] ?? '';
            if ($nombre === '') continue;

            $hosts[$nombre] = [
                'estado'  => self::estadoHost($h),
                'firme'   => (int) ($h['state_type'] ?? 1) === 1,
                'cambio'  => (int) ($h['last_hard_state_change'] ?? 0),
                'mant'    => (int) ($h['scheduled_downtime_depth'] ?? 0) > 0,
                'wa'      => (int) ($h['num_services_warn'] ?? 0),
                'cr'      => (int) ($h['num_services_crit'] ?? 0),
                'carpeta' => self::carpeta($h['filename'] ?? ''),
                'os'      => self::sistemaOperativo($h['labels'] ?? []),
            ];
        }

        return $hosts;
    }

    /**
     * windows, ubuntu, linux o null, según las etiquetas que pone el agente de
     * CheckMK (cmk/os_family, cmk/os_platform). Los equipos sin agente (redes,
     * antenas, enlaces) no las traen y quedan en null: sin ícono.
     */
    private static function sistemaOperativo(array $labels): ?string
    {
        $familia    = strtolower((string) ($labels['cmk/os_family'] ?? ''));
        $plataforma = strtolower((string) ($labels['cmk/os_platform'] ?? ''));

        return match (true) {
            $familia === 'windows'  => 'windows',
            $plataforma === 'ubuntu' => 'ubuntu',
            $familia === 'linux'    => 'linux',
            default                 => null,
        };
    }

    private static function estadoHost(array $h): string
    {
        if (!(int) ($h['has_been_checked'] ?? 1)) return 'pend';

        return match ((int) ($h['state'] ?? 0)) {
            0       => 'up',
            1       => 'down',
            default => 'unreach',
        };
    }

    /** «/wato/server/bd/hosts.mk» → «/server/bd»; la raíz queda como «/». */
    public static function carpeta(string $filename): string
    {
        return preg_replace('#^/wato(/.*?)?/hosts\.mk$#', '$1', $filename) ?: '/';
    }

    /* ── Métricas ─────────────────────────────────────────────────────────── */

    /**
     * Métricas actuales por host, ya en las unidades que muestra la pantalla:
     * porcentajes, bits por segundo y segundos de uptime.
     */
    private function metricas(): array
    {
        $filtro = [
            'op'   => 'or',
            'expr' => array_merge(
                array_map(fn($d) => ['op' => '=', 'left' => 'description', 'right' => $d], self::SERVICIOS_METRICAS),
                // Todos los discos que el host tenga como servicio, no solo el C.
                [['op' => '~', 'left' => 'description', 'right' => '^Filesystem ']]
            ),
        ];

        $res = [];
        $interfaces = [];
        $columnas = ['host_name', 'description', 'state', 'state_type', 'last_hard_state_change', 'scheduled_downtime_depth', 'perf_data'];
        foreach ($this->cmk->consultarServicios($columnas, $filtro) as $s) {
            $p    = self::perfData($s['perf_data'] ?? '');
            $host = $s['host_name'] ?? '';
            if ($host === '' || !$p) continue;

            $m = &$res[$host];

            // Cada disco con su estado en CheckMK (que ya trae los umbrales
            // propios de ese disco) y el espacio libre. fs_size y fs_used
            // vienen en MiB. `cambio` (último cambio de estado firme) es la
            // identidad del incidente: la pantalla avisa una vez por disco+cambio.
            if (str_starts_with($s['description'], 'Filesystem ')) {
                $punto = trim(substr($s['description'], 11));
                $m['discos'][] = [
                    'nombre'    => preg_match('#^[A-Z]:/$#i', $punto) ? rtrim($punto, '/') : $punto,   // «C:/» → «C:»
                    'pct'       => self::redondear($p['fs_used_percent']['valor'] ?? null),
                    'libre_gib' => isset($p['fs_size'], $p['fs_used']) ? round(($p['fs_size']['valor'] - $p['fs_used']['valor']) / 1024, 1) : null,
                    'estado'    => self::ESTADO_SERVICIO[(int) ($s['state'] ?? 3)] ?? 'unknown',
                    'firme'     => (int) ($s['state_type'] ?? 1) === 1,
                    'cambio'    => (int) ($s['last_hard_state_change'] ?? 0),
                    'mant'      => (int) ($s['scheduled_downtime_depth'] ?? 0) > 0,
                ];
            }

            switch ($s['description']) {
                case 'CPU utilization':
                    $m['cpu'] = self::redondear($p['util']['valor'] ?? null);
                    break;

                case 'Memory':
                    if (isset($p['mem_used_percent'])) {
                        $m['ram'] = self::redondear($p['mem_used_percent']['valor']);
                    }
                    // Los ESXi informan bytes y no porcentaje. Sus umbrales por
                    // defecto son 80 % y 90 % del total, así que el total sale
                    // del umbral crítico; con eso se dibuja la barra.
                    if (isset($p['mem_used'])) {
                        $m['ram_bytes'] = (float) $p['mem_used']['valor'];
                        $crit = $p['mem_used']['crit'] ?? null;
                        if ($crit && !isset($m['ram'])) {
                            $m['ram_total'] = $crit / 0.9;
                        }
                    }
                    break;

                case 'Filesystem C:/':
                    $m['disco'] = self::redondear($p['fs_used_percent']['valor'] ?? null);
                    break;

                case 'Interface 1':
                case 'Interface 2':
                    // CheckMK guarda bytes/s; la pantalla muestra bits/s. Se guardan
                    // las dos y al final manda la 1; la 2 solo si el host no tiene 1.
                    $interfaces[$host][$s['description']] = [
                        'in_bps'  => isset($p['in']) ? $p['in']['valor'] * 8 : null,
                        'out_bps' => isset($p['out']) ? $p['out']['valor'] * 8 : null,
                        'vel_bps' => isset($p['in']['max']) ? $p['in']['max'] * 8 : null,
                    ];
                    break;

                case 'Uptime':
                    $m['uptime'] = (int) ($p['uptime']['valor'] ?? 0);
                    break;
            }
            unset($m);
        }

        foreach ($interfaces as $host => $ifs) {
            $res[$host] = ($ifs['Interface 1'] ?? $ifs['Interface 2']) + $res[$host];
        }

        foreach ($res as &$m) {
            if (isset($m['discos'])) usort($m['discos'], fn($a, $b) => strnatcasecmp($a['nombre'], $b['nombre']));
        }
        unset($m);

        return $res;
    }

    /**
     * Interpreta el perf_data de Nagios: «nombre=valor;warn;crit;min;max …».
     *
     * @return array<string,array{valor:float,warn:?float,crit:?float,min:?float,max:?float}>
     */
    public static function perfData(string $perf): array
    {
        $res = [];
        preg_match_all("/('[^']+'|[^\\s=]+)=([^\\s]+)/", $perf, $m, PREG_SET_ORDER);

        foreach ($m as [, $nombre, $resto]) {
            $partes = explode(';', $resto);
            $num    = fn($i) => isset($partes[$i]) && is_numeric(rtrim($partes[$i], '%sBbc')) ? (float) rtrim($partes[$i], '%sBbc') : null;

            $valor = $num(0);
            if ($valor === null) continue;

            $res[trim($nombre, "'")] = ['valor' => $valor, 'warn' => $num(1), 'crit' => $num(2), 'min' => $num(3), 'max' => $num(4)];
        }

        return $res;
    }

    private static function redondear(?float $v): ?float
    {
        return $v === null ? null : round($v, 2);
    }

    /* ── Hexágonos de servicios ───────────────────────────────────────────── */

    /**
     * Conteo de servicios por carpeta, para los paneles «hexágono de
     * servicios» de config/muro.php (hoy, SSL Sitios Verfrut).
     */
    private function serviciosPorCarpeta(): array
    {
        $res = [];
        foreach ($this->carpetasDeTipo('hexagono_servicios') as $carpeta) {
            $filas = $this->cmk->consultarServicios(
                ['state', 'scheduled_downtime_depth', 'host_state'],
                ['op' => '~', 'left' => 'host_filename', 'right' => '^/wato' . preg_quote($carpeta, '/') . '/']
            );

            $c = ['ok' => 0, 'warn' => 0, 'crit' => 0, 'unknown' => 0, 'mant' => 0, 'host_caido' => 0, 'total' => $filas->count()];
            foreach ($filas as $s) {
                if ((int) $s['scheduled_downtime_depth'] > 0) { $c['mant']++; continue; }
                if ((int) $s['host_state'] !== 0)             { $c['host_caido']++; continue; }
                $c[[0 => 'ok', 1 => 'warn', 2 => 'crit', 3 => 'unknown'][(int) $s['state']] ?? 'unknown']++;
            }
            $res[$carpeta] = $c;
        }

        return $res;
    }

    /* ── Enlaces (panel «enlaces») ────────────────────────────────────────── */
    //
    // Cada enlace es un host de CheckMK con servicio PING. Del servicio se
    // leen dos métricas: `pl` (pérdida, %) y `rta` (latencia, en segundos).
    // El estado UP/DOWN del host no se pide aquí: la pantalla ya lo recibe
    // cada 5 s en estado().

    private const BLOQUES_ENLACE = 48;   // 4 h en bloques de 5 min
    private const RANGOS_ENLACE  = [4, 24, 168];

    /**
     * Resumen de los enlaces para el panel: todos los hosts de la carpeta de
     * CheckMK 'enlaces.carpeta' de config/muro.php (con sus subcarpetas), así
     * que un host nuevo en esa carpeta aparece solo, en a lo más un minuto.
     * El nombre en pantalla es el alias del host en CheckMK; si no tiene
     * alias, el nombre del host.
     */
    public function enlaces(): array
    {
        $r = $this->recordar('muro_enlaces', 55, function () {
            $carpeta = trim((string) config('muro.enlaces.carpeta', ''), '/');
            if ($carpeta === '') throw new \RuntimeException('Falta enlaces.carpeta en config/muro.php');

            $hosts = $this->cmk->consultarHosts(
                ['name', 'alias', 'address', 'last_hard_state_change'],
                ['op' => '~', 'left' => 'filename', 'right' => '^/wato/' . preg_quote($carpeta) . '/']
            )->keyBy('name');
            $lista = $hosts->map(fn($h) => [
                'host'   => $h['name'],
                'nombre' => trim((string) ($h['alias'] ?? '')) ?: $h['name'],
            ])->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)->values();

            $hasta = now()->timestamp;
            $pedidos = [];
            foreach ($lista as $i => $e) {
                foreach (['pl', 'rta'] as $m) {
                    $pedidos["{$i}|{$m}"] = ['host' => $e['host'], 'servicio' => 'PING', 'metrica' => $m, 'desde' => $hasta - 4 * 3600, 'hasta' => $hasta];
                }
            }
            $series = $pedidos ? $this->cmk->seriesHistoricas($pedidos) : [];

            return ['enlaces' => $lista->map(function ($e, $i) use ($series, $hosts) {
                $pl  = $series["{$i}|pl"]['datos'] ?? [];
                $rta = array_map(fn($v) => $v === null ? null : round($v * 1000, 1), $series["{$i}|rta"]['datos'] ?? []);

                // Bloques de 5 min con la peor pérdida del bloque: un corte de
                // un minuto tiene que verse, y el promedio lo diluiría.
                $porBloque = max(1, intdiv(count($pl), self::BLOQUES_ENLACE) ?: 1);
                $bloques = [];
                foreach (array_chunk(array_slice($pl, -$porBloque * self::BLOQUES_ENLACE), $porBloque) as $trozo) {
                    $v = array_filter($trozo, fn($x) => $x !== null);
                    $bloques[] = $v ? (int) round(max($v)) : null;
                }
                $conDatos = array_filter($pl, fn($x) => $x !== null);
                $lat = array_slice($rta, -60);   // la última hora, minuto a minuto
                $latValidas = array_filter($rta, fn($x) => $x !== null);
                $h = $hosts[$e['host']] ?? [];

                return [
                    'nombre'    => $e['nombre'],
                    'host'      => $e['host'],
                    'proveedor' => $e['proveedor'] ?? null,
                    'ip'        => $h['address'] ?? null,
                    'desde'     => (int) ($h['last_hard_state_change'] ?? 0) ?: null,
                    'bloques'   => array_pad($bloques, -self::BLOQUES_ENLACE, null),
                    'disponible' => $conDatos ? round(100 - array_sum($conDatos) / count($conDatos), 2) : null,
                    'latencia'  => $lat,
                    'lat_ult'   => self::ultimo($rta),
                    'lat_prom'  => $latValidas ? round(array_sum($latValidas) / count($latValidas), 1) : null,
                    'sin_datos' => !$conDatos,
                ];
            })->values()->all()];
        });

        return $r['ok'] ? ['ok' => true] + $r['datos'] + ['generado' => $r['generado']] : $r;
    }

    /** Serie de un enlace para el modal: pérdida y latencia en 4 h, 24 h o 7 días. */
    public function serieEnlace(string $host, int $horas): ?array
    {
        // Solo hosts del panel: el modo TV es público.
        $todos = $this->enlaces();
        if (!$todos['ok'] || !collect($todos['enlaces'])->contains('host', $host)) return null;
        if (!in_array($horas, self::RANGOS_ENLACE, true)) $horas = 4;

        $r = $this->recordar('muro_enlace_' . md5("{$host}|{$horas}"), $horas === 4 ? 55 : 300, function () use ($host, $horas) {
            $hasta = now()->timestamp;
            $s = $this->cmk->seriesHistoricas([
                'pl'  => ['host' => $host, 'servicio' => 'PING', 'metrica' => 'pl',  'desde' => $hasta - $horas * 3600, 'hasta' => $hasta],
                'rta' => ['host' => $host, 'servicio' => 'PING', 'metrica' => 'rta', 'desde' => $hasta - $horas * 3600, 'hasta' => $hasta],
            ]);
            if (!$s['pl']) throw new \RuntimeException('CheckMK no entregó la serie de pérdida');

            return [
                'inicio' => $s['pl']['inicio'],
                'paso'   => $s['pl']['paso'],
                'pl'     => array_map(fn($v) => $v === null ? null : round($v, 1), $s['pl']['datos']),
                'rta'    => array_map(fn($v) => $v === null ? null : round($v * 1000, 1), $s['rta']['datos'] ?? []),
            ];
        });

        return $r['ok'] ? ['ok' => true, 'horas' => $horas] + $r['datos'] : $r;
    }

    /** Último valor no vacío (los últimos minutos suelen venir sin consolidar). */
    private static function ultimo(array $serie): ?float
    {
        for ($i = count($serie) - 1; $i >= 0; $i--) if ($serie[$i] !== null) return $serie[$i];

        return null;
    }

    /* ── Detalle de un hexágono (modal) ───────────────────────────────────── */

    private const CACHE_DETALLE = 10;

    /**
     * Detalle de la carpeta de un hexágono, para el modal que se abre al
     * pulsarlo: cada host con su IP, salida del chequeo, latencia y servicios
     * con problemas (hexágono de hosts), o cada servicio (hexágono de
     * servicios). Solo se aceptan carpetas que estén en config/muro.php: el
     * modo TV es público y no debe servir para recorrer todo CheckMK.
     *
     * @return array|null  null si la carpeta no es de ningún hexágono
     */
    public function detalleCarpeta(string $carpeta): ?array
    {
        $tipo = match (true) {
            $this->carpetasDeTipo('hexagono_hosts')->contains($carpeta)     => 'hosts',
            $this->carpetasDeTipo('hexagono_servicios')->contains($carpeta) => 'servicios',
            default => null,
        };
        if ($tipo === null) return null;

        $r = $this->recordar('muro_detalle_' . md5($carpeta), self::CACHE_DETALLE,
            fn() => $tipo === 'hosts' ? $this->detalleHosts($carpeta) : $this->detalleServicios($carpeta));

        return $r['ok'] ? ['ok' => true, 'tipo' => $tipo] + $r['datos'] + ['generado' => $r['generado']] : $r;
    }

    private static function filtroCarpeta(string $columna, string $carpeta): array
    {
        return ['op' => '~', 'left' => $columna, 'right' => '^/wato' . preg_quote($carpeta, '/') . '/'];
    }

    private const ESTADO_SERVICIO = [0 => 'ok', 1 => 'warn', 2 => 'crit', 3 => 'unknown'];

    private function detalleHosts(string $carpeta): array
    {
        $filas = $this->cmk->consultarHosts([
            'name', 'alias', 'address', 'state', 'has_been_checked', 'plugin_output', 'perf_data',
            'last_hard_state_change', 'last_check', 'scheduled_downtime_depth',
            'num_services', 'num_services_ok', 'num_services_warn', 'num_services_crit', 'num_services_unknown',
        ], self::filtroCarpeta('filename', $carpeta));

        // Solo los servicios con problemas: el detalle es para ver qué falla.
        $problemas = $this->cmk->consultarServicios(
            ['host_name', 'description', 'state', 'plugin_output', 'last_state_change'],
            ['op' => 'and', 'expr' => [self::filtroCarpeta('host_filename', $carpeta), ['op' => '!=', 'left' => 'state', 'right' => '0']]]
        )->groupBy('host_name');

        $hosts = $filas->map(function ($h) use ($problemas) {
            $perf = self::perfData($h['perf_data'] ?? '');

            return [
                'nombre'    => $h['name'],
                'alias'     => $h['alias'] !== $h['name'] ? $h['alias'] : null,
                'ip'        => $h['address'] ?? null,
                'estado'    => self::estadoHost($h),
                'mant'      => (int) ($h['scheduled_downtime_depth'] ?? 0) > 0,
                'desde'     => (int) ($h['last_hard_state_change'] ?? 0) ?: null,
                'ultimo'    => (int) ($h['last_check'] ?? 0) ?: null,
                'salida'    => $h['plugin_output'] ?? '',
                'rta_ms'    => self::latenciaMs($h['perf_data'] ?? ''),
                'perdida'   => $perf['pl']['valor'] ?? null,
                'servicios' => [
                    'total' => (int) $h['num_services'], 'ok' => (int) $h['num_services_ok'],
                    'warn'  => (int) $h['num_services_warn'], 'crit' => (int) $h['num_services_crit'],
                    'unknown' => (int) $h['num_services_unknown'],
                ],
                'problemas' => ($problemas[$h['name']] ?? collect())->map(fn($s) => [
                    'servicio' => $s['description'],
                    'estado'   => self::ESTADO_SERVICIO[(int) $s['state']] ?? 'unknown',
                    'salida'   => $s['plugin_output'] ?? '',
                    'desde'    => (int) ($s['last_state_change'] ?? 0) ?: null,
                ])->sortByDesc(fn($s) => ['crit' => 3, 'unknown' => 2, 'warn' => 1][$s['estado']] ?? 0)->values()->all(),
            ];
        })->values()->all();

        return ['hosts' => $hosts];
    }

    private function detalleServicios(string $carpeta): array
    {
        $filas = $this->cmk->consultarServicios(
            ['host_name', 'description', 'state', 'plugin_output', 'last_state_change', 'scheduled_downtime_depth', 'host_state'],
            self::filtroCarpeta('host_filename', $carpeta)
        );

        return ['servicios' => $filas->map(fn($s) => [
            'host'       => $s['host_name'],
            'servicio'   => $s['description'],
            'estado'     => self::ESTADO_SERVICIO[(int) $s['state']] ?? 'unknown',
            'mant'       => (int) ($s['scheduled_downtime_depth'] ?? 0) > 0,
            'host_caido' => (int) ($s['host_state'] ?? 0) !== 0,
            'salida'     => $s['plugin_output'] ?? '',
            'desde'      => (int) ($s['last_state_change'] ?? 0) ?: null,
        ])->values()->all()];
    }

    /** Latencia del chequeo del host en ms: el ping la informa en ms o en s según la versión. */
    private static function latenciaMs(string $perf): ?float
    {
        if (!preg_match('/\brta=([\d.]+)(ms|s)?/', $perf, $m)) return null;

        return round((float) $m[1] * (($m[2] ?? 'ms') === 's' ? 1000 : 1), 1);
    }

    /* ── Detalle de un host de tabla, lista o anillos (modal) ─────────────── */

    private const CACHE_HOST = 55;
    private const GRAFICOS_HOST = ['cpu30' => ['cpu', 30], 'cpu480' => ['cpu', 480], 'ram30' => ['ram', 30],
                                   'ram480' => ['ram', 480], 'bw60' => ['ancho_banda', 60]];

    /**
     * Lo que muestra el modal al pulsar un host: las mismas series que las
     * tarjetas de las BD (CPU y RAM de 30 min y 8 h, ancho de banda de 1 h),
     * sus datos en CheckMK y los servicios con problemas.
     *
     * @return array|null  null si el host no está en ningún panel del muro
     *                     (el modo TV es público: no se consulta cualquier host)
     */
    public function detalleHost(string $host): ?array
    {
        $hosts = $this->recordar('muro_hosts', self::CACHE_HOSTS, fn() => $this->hosts());
        if (!$hosts['ok']) return $hosts;

        $h = $hosts['datos'][$host] ?? null;
        $visible = $h && $this->carpetasConHosts()->contains(fn($c) => $h['carpeta'] === $c || str_starts_with($h['carpeta'], "{$c}/"));
        if (!$visible) return null;

        $r = $this->recordar('muro_host_' . md5($host), self::CACHE_HOST, fn() => $this->leerDetalleHost($host));

        return $r['ok'] ? ['ok' => true] + $r['datos'] + ['generado' => $r['generado']] : $r;
    }

    /** Carpetas de los paneles que muestran hosts uno a uno (incluidos los grupos de una tabla). */
    private function carpetasConHosts(): Collection
    {
        return collect(['tabla', 'lista', 'anillos'])
            ->flatMap(fn($t) => $this->panelesDeTipo($t))
            ->flatMap(fn($p) => isset($p['grupos']) ? array_column($p['grupos'], 'carpeta') : [$p['carpeta'] ?? null])
            ->filter()->unique()->values();
    }

    private function leerDetalleHost(string $host): array
    {
        $hasta = now()->timestamp;
        // Variantes por clase, en orden de preferencia: [servicio, series].
        // El ancho de banda va por la Interface 1 o, si el host no la tiene, la
        // 2 (como en las tablas); los ESXi entregan la CPU como `util` y no
        // como user + privileged.
        $variantes = function (string $clase) {
            $c = self::CLASES_GRAFICO[$clase];
            return match ($clase) {
                'ancho_banda' => [['Interface 1', $c['series']], ['Interface 2', $c['series']]],
                'cpu'         => [[$c['servicio'], $c['series']], [$c['servicio'], ['CPU utilization' => ['util']]]],
                default       => [[$c['servicio'], $c['series']]],
            };
        };

        $pedidos = [];
        foreach (self::GRAFICOS_HOST as $k => [$clase, $minutos]) {
            foreach ($variantes($clase) as [$svc, $def]) {
                foreach (array_merge(...array_values($def)) as $m) {
                    $pedidos["{$k}|{$svc}|{$m}"] = ['host' => $host, 'servicio' => $svc, 'metrica' => $m,
                                                    'desde' => $hasta - $minutos * 60, 'hasta' => $hasta];
                }
            }
        }
        $series = $this->cmk->seriesHistoricas($pedidos);

        $graficos = [];
        foreach (self::GRAFICOS_HOST as $k => [$clase, $minutos]) {
            foreach ($variantes($clase) as [$svc, $def]) {
                $salida = ['clase' => $clase, 'servicio' => $svc, 'inicio' => null, 'paso' => null, 'series' => []];
                foreach ($def as $nombre => $metricas) {
                    $partes = array_map(fn($m) => $series["{$k}|{$svc}|{$m}"] ?? null, $metricas);
                    if (in_array(null, $partes, true)) continue;
                    // Servicio inexistente: CheckMK responde, pero sin un solo punto.
                    if (!array_filter($partes[0]['datos'], fn($v) => $v !== null)) continue;

                    $salida['inicio'] ??= $partes[0]['inicio'];
                    $salida['paso']   ??= $partes[0]['paso'];
                    $salida['series'][] = ['nombre' => $nombre, 'datos' => self::sumar(array_column($partes, 'datos'))];
                }
                if ($salida['series']) { $graficos[$k] = $salida; break; }
            }
        }

        $filtro = ['op' => '=', 'left' => 'name', 'right' => $host];
        $h = $this->cmk->consultarHosts([
            'alias', 'address', 'plugin_output', 'last_check',
            'num_services', 'num_services_ok', 'num_services_warn', 'num_services_crit', 'num_services_unknown',
        ], $filtro)->first() ?? [];

        $problemas = $this->cmk->consultarServicios(
            ['description', 'state', 'plugin_output', 'last_state_change'],
            ['op' => 'and', 'expr' => [['op' => '=', 'left' => 'host_name', 'right' => $host], ['op' => '!=', 'left' => 'state', 'right' => '0']]]
        )->map(fn($s) => [
            'servicio' => $s['description'],
            'estado'   => self::ESTADO_SERVICIO[(int) $s['state']] ?? 'unknown',
            'salida'   => $s['plugin_output'] ?? '',
            'desde'    => (int) ($s['last_state_change'] ?? 0) ?: null,
        ])->sortByDesc(fn($s) => ['crit' => 3, 'unknown' => 2, 'warn' => 1][$s['estado']] ?? 0)->values()->all();

        return [
            'host'      => $host,
            'alias'     => ($h['alias'] ?? $host) !== $host ? $h['alias'] : null,
            'ip'        => $h['address'] ?? null,
            'salida'    => $h['plugin_output'] ?? '',
            'servicios' => [
                'total' => (int) ($h['num_services'] ?? 0), 'ok' => (int) ($h['num_services_ok'] ?? 0),
                'warn'  => (int) ($h['num_services_warn'] ?? 0), 'crit' => (int) ($h['num_services_crit'] ?? 0),
                'unknown' => (int) ($h['num_services_unknown'] ?? 0),
            ],
            'problemas' => $problemas,
            'graficos'  => $graficos,
        ];
    }

    /** Carpetas de todos los paneles de un tipo. */
    private function carpetasDeTipo(string $tipo): Collection
    {
        return $this->panelesDeTipo($tipo)->pluck('carpeta')->unique()->values();
    }

    /** Todos los paneles de un tipo, recorriendo las filas anidadas. */
    private function panelesDeTipo(string $tipo): Collection
    {
        $res = collect();
        $recorrer = function (array $paneles) use (&$recorrer, &$res, $tipo) {
            foreach ($paneles as $p) {
                if (($p['tipo'] ?? null) === 'fila') { $recorrer($p['paneles']); continue; }
                if (($p['tipo'] ?? null) === $tipo)  { $res->push($p); }
            }
        };
        foreach (config('muro.areas', []) as $paneles) $recorrer($paneles);

        return $res;
    }

    /* ── Línea de tiempo de incidentes (7 días) ───────────────────────────── */

    private const LINEA_DIAS  = 7;
    private const LINEA_HOSTS = 30;     // tope; la pantalla muestra las que quepan
    private const LINEA_CACHE = 300;    // el historial de 7 días es la consulta más pesada a CheckMK

    /**
     * Caídas de los hosts del muro en los últimos 7 días, para ver patrones
     * (un sitio que se cae todas las noches): tramos por host, hosts caídos a
     * la vez por hora y, si lo hay, el horario en que el host suele caer.
     *
     * Solo cuentan los hosts que el muro muestra (tablas, listas, anillos,
     * hexágonos de hosts y enlaces) y que tuvieron algún cambio en la ventana:
     * uno caído desde antes de los 7 días sería una franja roja fija que no
     * dice nada nuevo, y ya está en rojo en su panel.
     */
    public function lineaTiempo(): array
    {
        $guardado = Cache::get('muro_linea');
        if ($guardado !== null) return $guardado;

        try {
            $resultado = ['ok' => true] + $this->leerLinea($this->cmk->eventosHost(self::LINEA_DIAS * 24));
            $ttl = self::LINEA_CACHE;
        } catch (\Throwable $e) {
            report($e);
            $resultado = ['ok' => false, 'error' => $e->getMessage()];
            $ttl = 60;
        }

        Cache::put('muro_linea', $resultado, $ttl);

        return $resultado;
    }

    /** Carpetas de todos los paneles que muestran hosts, y la de los enlaces. */
    private function carpetasDelMuro(): Collection
    {
        return $this->carpetasConHosts()
            ->concat($this->carpetasDeTipo('hexagono_hosts'))
            ->push('/' . trim((string) config('muro.enlaces.carpeta', ''), '/'))
            ->filter(fn($c) => $c !== '/')->unique()->values();
    }

    /**
     * @param list<array{0:int,1:string,2:string}> $eventos  de CheckMkClient::eventosHost()
     */
    public function leerLinea(array $eventos, ?int $hasta = null): array
    {
        $hasta ??= now()->timestamp;
        $desde = $hasta - self::LINEA_DIAS * 86400;

        // Carpeta de cada host, para quedarse con los que el muro muestra.
        $hosts = $this->recordar('muro_hosts', self::CACHE_HOSTS, fn() => $this->hosts());
        $carpetas = $this->carpetasDelMuro();
        $delMuro = function (string $host) use ($hosts, $carpetas) {
            $c = $hosts['ok'] ? ($hosts['datos'][$host]['carpeta'] ?? null) : null;
            return $c !== null && $carpetas->contains(fn($x) => $c === $x || str_starts_with($c, "{$x}/"));
        };

        $porHost = [];
        foreach ($eventos as [$ts, $host, $estado]) {
            if ($ts >= $desde && $ts <= $hasta && $delMuro($host)) $porHost[$host][] = [$ts, $estado];
        }

        $res = [];
        foreach ($porHost as $host => $evs) {
            $tramos = [];
            $inicio = null;
            // Si lo primero que se ve es una subida, estaba caído desde antes de la ventana.
            if ($evs[0][1] === 'arriba') $inicio = $desde;
            foreach ($evs as [$ts, $estado]) {
                if ($estado === 'caido' && $inicio === null) $inicio = $ts;
                if ($estado === 'arriba' && $inicio !== null) { $tramos[] = [$inicio, $ts]; $inicio = null; }
            }
            // Resguardo: si CheckMK dice que ahora está arriba, el último tramo
            // se cierra en el último evento aunque el historial termine en caída.
            $estadoActual = $hosts['ok'] ? ($hosts['datos'][$host]['estado'] ?? null) : null;
            if ($inicio !== null && $estadoActual === 'up') {
                $tramos[] = [$inicio, max($inicio, end($evs)[0])];
                $inicio = null;
            }
            $ahora = $inicio !== null;
            if ($ahora) $tramos[] = [$inicio, $hasta];
            if (!$tramos) continue;

            $caidas = array_values(array_map(fn($e) => $e[0], array_filter($evs, fn($e) => $e[1] === 'caido')));
            $res[] = [
                'host'   => $host,
                'carpeta'=> $hosts['datos'][$host]['carpeta'] ?? null,
                'tramos' => $tramos,
                'caidas' => count($caidas),
                'total'  => array_sum(array_map(fn($t) => $t[1] - $t[0], $tramos)),
                'ahora'  => $ahora,
                'patron' => self::patronHorario($caidas),
            ];
        }

        // Hosts caídos a la vez, por hora.
        $bloques = array_fill(0, self::LINEA_DIAS * 24, 0);
        foreach ($res as $h) {
            $marcados = [];
            foreach ($h['tramos'] as [$a, $b]) {
                for ($i = max(0, intdiv($a - $desde, 3600)); $i <= min(count($bloques) - 1, intdiv($b - 1 - $desde, 3600)); $i++) {
                    $marcados[$i] = true;
                }
            }
            foreach (array_keys($marcados) as $i) $bloques[$i]++;
        }

        // Primero los que siguen caídos, después los que repiten horario y los que más caen.
        usort($res, fn($a, $b) => [$b['ahora'], $b['patron']['dias'] ?? 0, $b['caidas'], $b['total']]
                              <=> [$a['ahora'], $a['patron']['dias'] ?? 0, $a['caidas'], $a['total']]);

        return [
            'desde'    => $desde,
            'hasta'    => $hasta,
            'bloques'  => $bloques,
            'n_hosts'  => count($res),
            'n_caidas' => array_sum(array_column($res, 'caidas')),
            'n_patron' => count(array_filter($res, fn($h) => $h['patron'] !== null)),
            'hosts'    => array_slice($res, 0, self::LINEA_HOSTS),
        ];
    }

    /**
     * Horario en que un host suele caer: la ventana de 3 horas (hora de Chile,
     * dando la vuelta a medianoche) en la que cayó más días distintos. Cuenta
     * como patrón desde 3 días.
     *
     * @param list<int> $caidas  timestamps de cada caída
     * @return array{desde:int,hasta:int,dias:int}|null  horas 0-23; `hasta` exclusiva
     */
    private static function patronHorario(array $caidas): ?array
    {
        $diasPorHora = array_fill(0, 24, []);
        foreach ($caidas as $ts) {
            $t = \Carbon\Carbon::createFromTimestamp($ts, 'America/Santiago');
            $diasPorHora[$t->hour][$t->toDateString()] = true;
        }

        $mejor = null;
        for ($h = 0; $h < 24; $h++) {
            $dias = [];
            for ($k = 0; $k < 3; $k++) {
                // Pasada la medianoche sigue siendo la misma noche: cuenta como el día anterior.
                $vuelta = $h + $k >= 24;
                foreach (array_keys($diasPorHora[($h + $k) % 24]) as $fecha) {
                    $dias[$vuelta ? date('Y-m-d', strtotime("{$fecha} -1 day")) : $fecha] = true;
                }
            }
            if (count($dias) >= 3 && (!$mejor || count($dias) > $mejor['dias'])) {
                $mejor = ['desde' => $h, 'hasta' => ($h + 3) % 24, 'dias' => count($dias)];
            }
        }

        return $mejor;
    }

    /* ── Gráficos históricos ──────────────────────────────────────────────── */

    /**
     * Qué se dibuja en cada clase de gráfico: el servicio de CheckMK y sus
     * series. Una serie con varias métricas es su suma; la CPU total va así
     * porque la API no entrega `util` como serie (ver seriesHistoricas()).
     */
    private const CLASES_GRAFICO = [
        'cpu'         => ['servicio' => 'CPU utilization', 'series' => ['CPU utilization' => ['user', 'privileged']]],
        'ram'         => ['servicio' => 'Memory',          'series' => ['RAM used' => ['mem_used']]],
        'ancho_banda' => ['servicio' => 'Interface 1',     'series' => ['Entrada' => ['if_in_bps'], 'Salida' => ['if_out_bps']]],
        'perdida'     => ['servicio' => 'PING',            'series' => ['Packet loss' => ['pl']]],
    ];

    /**
     * Series de todos los gráficos del muro, por título del panel.
     *
     * Se piden todas en paralelo y se cachean un minuto: los gráficos de
     * CheckMK avanzan de a un punto por minuto, así que pedirlas más seguido
     * no muestra nada nuevo.
     */
    public function graficos(): array
    {
        $guardado = Cache::get('muro_graficos');
        if ($guardado !== null) return $guardado;

        try {
            $resultado = ['ok' => true, 'graficos' => $this->leerGraficos()];
            $ttl = 60;
        } catch (\Throwable $e) {
            report($e);
            $resultado = ['ok' => false, 'error' => $e->getMessage()];
            $ttl = 30;
        }

        Cache::put('muro_graficos', $resultado, $ttl);

        return $resultado;
    }

    private function leerGraficos(): array
    {
        $hasta    = now()->timestamp;
        // Los paneles «servidor» piden las mismas cinco series que antes eran
        // cinco gráficos sueltos: CPU y RAM de 30 min y 8 h, y ancho de banda.
        $paneles  = $this->panelesDeTipo('grafico')->filter(fn($p) => isset($p['clase'], $p['host']))
            ->concat($this->panelesDeTipo('servidor')->flatMap(fn($p) => array_map(
                fn($g) => ['titulo' => "srv:{$p['host']}:{$g[0]}", 'clase' => $g[1], 'host' => $p['host'], 'minutos' => $g[2]],
                [['cpu30', 'cpu', 30], ['cpu480', 'cpu', 480], ['ram30', 'ram', 30], ['ram480', 'ram', 480], ['bw60', 'ancho_banda', 60]]
            )))
            ->values();
        $pedidos  = [];

        foreach ($paneles as $i => $p) {
            $clase = self::CLASES_GRAFICO[$p['clase']];
            foreach ($clase['series'] as $metricas) {
                foreach ($metricas as $m) {
                    $pedidos["{$i}|{$m}"] = [
                        'host' => $p['host'], 'servicio' => $clase['servicio'], 'metrica' => $m,
                        'desde' => $hasta - $p['minutos'] * 60, 'hasta' => $hasta,
                    ];
                }
            }
        }

        $series = $this->cmk->seriesHistoricas($pedidos);

        $res = [];
        foreach ($paneles as $i => $p) {
            $clase  = self::CLASES_GRAFICO[$p['clase']];
            $salida = ['clase' => $p['clase'], 'inicio' => null, 'paso' => null, 'series' => []];

            foreach ($clase['series'] as $nombre => $metricas) {
                $partes = array_map(fn($m) => $series["{$i}|{$m}"] ?? null, $metricas);
                if (in_array(null, $partes, true)) continue;   // falta alguna métrica: la serie no se dibuja

                $salida['inicio'] ??= $partes[0]['inicio'];
                $salida['paso']   ??= $partes[0]['paso'];
                $salida['series'][] = ['nombre' => $nombre, 'datos' => self::sumar(array_column($partes, 'datos'))];
            }

            $res[$p['titulo']] = $salida;
        }

        return $res;
    }

    /** Suma punto a punto; si a una métrica le falta un punto, ese punto queda vacío. */
    private static function sumar(array $listas): array
    {
        if (count($listas) === 1) return $listas[0];

        $largo = min(array_map('count', $listas));
        $res   = [];
        for ($k = 0; $k < $largo; $k++) {
            $valores = array_column($listas, $k);
            $res[]   = in_array(null, $valores, true) ? null : array_sum($valores);
        }

        return $res;
    }
}
