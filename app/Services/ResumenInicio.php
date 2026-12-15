<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Resúmenes por área del panel de inicio que dependen de sistemas externos
 * (CheckMK, GLPI, AD, Entra ID).
 *
 * El inicio los pide por AJAX, uno por bloque, después de dibujarse: así una
 * integración lenta o caída no demora ni tumba la página. Cada bloque:
 *  - revisa el permiso del usuario (null = no le corresponde),
 *  - reutiliza la caché del módulo de origen cuando existe,
 *  - devuelve siempre un array con 'ok' (también cuando falla).
 *
 * Además de los datos, cada bloque entrega sus `alertas`, que la página suma
 * al centro de "Requiere atención".
 */
class ResumenInicio
{
    private const CACHE_GLPI  = 300;
    private const CACHE_ERROR = 60;

    public const BLOQUES = ['servidores', 'asistencia', 'inventario', 'licencias', 'ad', 'entra'];

    /** Conexión AD → gate y ruta de su pantalla. */
    private const AD = [
        'default'    => ['acceso_ad',  'admin.active_directory.index'],
        'secondary'  => ['acceso_ad2', 'admin.active_directory2.index'],
        'tertiary'   => ['acceso_ad3', 'admin.active_directory3.index'],
        'quaternary' => ['acceso_ad4', 'admin.active_directory4.index'],
    ];

    public function __construct(private User $user) {}

    /** Bloques que este usuario puede ver, en el orden del panel. */
    public function disponibles(): array
    {
        return array_values(array_filter(self::BLOQUES, fn($b) => $this->permitido($b)));
    }

    public function permitido(string $bloque): bool
    {
        $u = $this->user;

        return match ($bloque) {
            'servidores' => $u->can('acceso_monitoreo'),
            'asistencia' => $u->can('acceso_asistencia'),
            'inventario' => DominioInventario::permitidos()->isNotEmpty(),
            'licencias'  => $u->can('acceso_licencias'),
            'ad'         => $this->conexionesAd() !== [],
            'entra'      => $u->can('acceso_entra'),
            default      => false,
        };
    }

    public function bloque(string $bloque): array
    {
        try {
            return match ($bloque) {
                'servidores' => $this->servidores(),
                'asistencia' => $this->asistencia(),
                'inventario' => $this->inventario(),
                'licencias'  => $this->licencias(),
                'ad'         => $this->ad(),
                'entra'      => $this->entra(),
            };
        } catch (\Throwable $e) {
            report($e);
            return ['ok' => false, 'error' => $e->getMessage(), 'alertas' => []];
        }
    }

    /* ── Servidores (muro de CheckMK) ─────────────────────────────────────── */

    private function servidores(): array
    {
        $e = (new MuroCheckMk())->estado();
        if (!$e['ok']) return ['ok' => false, 'error' => $e['error'] ?? 'Sin conexión a CheckMK', 'alertas' => []];

        $hosts = collect($e['hosts']);
        $vivos = $hosts->reject(fn($h) => $h['mant']);

        $estados = [
            'up'      => $vivos->where('estado', 'up')->count(),
            'down'    => $vivos->where('estado', 'down')->count(),
            'unreach' => $vivos->where('estado', 'unreach')->count(),
            'mant'    => $hosts->where('mant', true)->count(),
        ];

        // Hosts arriba pero con servicios en problema: los que más críticos tienen primero.
        $problemas = $vivos->where('estado', 'up')
            ->filter(fn($h) => $h['cr'] > 0 || $h['wa'] > 0)
            ->map(fn($h, $n) => ['host' => $n, 'cr' => $h['cr'], 'wa' => $h['wa']])
            ->sortByDesc(fn($h) => $h['cr'] * 1000 + $h['wa'])
            ->values();

        $caidos = $vivos->whereIn('estado', ['down', 'unreach'])
            ->map(fn($h, $n) => ['host' => $n, 'desde' => $h['cambio']])
            ->sortByDesc('desde')->values();

        // Discos en crítico firme y fuera de mantención: lo que de verdad hay que mirar.
        $discos = [];
        foreach ($e['metricas'] ?? [] as $host => $m) {
            if ($hosts[$host]['mant'] ?? false) continue;
            foreach ($m['discos'] ?? [] as $d) {
                if ($d['estado'] === 'crit' && $d['firme'] && !$d['mant']) {
                    $discos[] = ['host' => $host, 'disco' => $d['nombre'], 'pct' => $d['pct'], 'libre' => $d['libre_gib']];
                }
            }
        }
        usort($discos, fn($a, $b) => ($b['pct'] ?? 0) <=> ($a['pct'] ?? 0));

        $url = route('admin.monitoreo.muro');
        $total = $hosts->count();

        return [
            'ok'          => true,
            'total'       => $total,
            'estados'     => $estados,
            'pct'         => $vivos->count() ? round($estados['up'] / $vivos->count() * 100, 1) : 0,
            'serv_crit'   => $vivos->sum('cr'),
            'serv_warn'   => $vivos->sum('wa'),
            'caidos'      => $caidos->take(5)->all(),
            'problemas'   => $problemas->take(5)->all(),
            'discos'      => array_slice($discos, 0, 4),
            'n_discos'    => count($discos),
            'url'         => $url,
            // Los hosts caídos ya los avisa el panel "Red en vivo" (mismo CheckMK).
            'alertas'     => array_values(array_filter([
                $this->alerta(count($discos), 'discos en estado crítico', $url, 'rojo', 'bi-device-hdd-fill'),
            ])),
        ];
    }

    /* ── Mesa de ayuda ────────────────────────────────────────────────────── */

    private function asistencia(): array
    {
        $v = (new MonitorAsistencia())->vivo();
        if (!$v['ok']) return ['ok' => false, 'error' => $v['error'] ?? 'Sin conexión a GLPI', 'alertas' => []];

        $c = $v['cola'];
        $h = $v['hoy'];
        $urlMonitor = route('asistencia.monitor');

        $espera = $c['sin_tecnico_desde'] ? Carbon::createFromTimestamp($c['sin_tecnico_desde']) : null;

        return [
            'ok'           => true,
            'cola'         => $c['total'],
            'nuevos'       => $c['nuevos'],
            'en_curso'     => $c['en_curso'],
            'espera'       => $c['espera'],
            'sin_tecnico'  => $c['sin_tecnico'],
            'mas_antiguo'  => $espera ? $espera->locale('es')->diffForHumans(null, true) : null,
            'estancados'   => $c['estancados'],
            'por_cerrar'   => $c['por_cerrar'],
            'por_pais'     => $c['por_pais'],
            'tramos'       => $c['tramos'],
            'creados'      => $h['creados'],
            'solucionados' => $h['solucionados'],
            'creados_ayer' => $h['creados_ayer'],
            'soluc_ayer'   => $h['solucionados_ayer'],
            'creados_hora' => $h['creados_hora'],
            'soluc_hora'   => $h['solucionados_hora'],
            'url'          => $urlMonitor,
            'url_ranking'  => route('asistencia.ranking'),
            'alertas'      => array_values(array_filter([
                $this->alerta($c['sin_tecnico'], 'tickets abiertos sin técnico asignado', $urlMonitor, 'rojo', 'bi-person-exclamation'),
                $this->alerta($c['estancados'], 'tickets sin movimiento hace más de ' . MonitorAsistencia::ESTANCADO_DIAS . ' días', $urlMonitor, 'ambar', 'bi-hourglass-split'),
            ])),
        ];
    }

    /* ── Inventario (un resumen por dominio permitido) ────────────────────── */

    private function inventario(): array
    {
        $dominios = [];
        $alertas  = [];

        foreach (DominioInventario::permitidos() as $dom) {
            // Del inventario único: el dominio es el que informa el agente,
            // no el GLPI donde esté (se mantiene igual al migrar).
            $d = $this->recordar("inicio_inv_{$dom->clave}", self::CACHE_GLPI, function () use ($dom) {
                $inv = app(InventarioUnificado::class);
                if ($inv->errores() && $inv->todos()->isEmpty()) {
                    throw new \RuntimeException(implode('; ', $inv->errores()));
                }
                $e = InventarioUnificado::delDominio($inv->todos(), $dom->clave);
                $hace30 = now()->subDays(30)->toDateTimeString();

                return [
                    'total'         => $e->count(),
                    'sin_antivirus' => $dom->antivirus() ? InventarioUnificado::indicador($e, 'sin_antivirus')->count() : null,
                    'sin_usuario'   => InventarioUnificado::indicador($e, 'sin_usuario')->count(),
                    'sin_ubicacion' => InventarioUnificado::indicador($e, 'sin_ubicacion')->count(),
                    'agente_viejo'  => $e->filter(fn($x) => $x->last_contact && $x->last_contact < $hace30)->count(),
                    'forti'         => $e->filter(fn($x) => $x->forti_lista)->count(),
                    'por_so'        => $e->countBy(fn($x) => $x->sistema_operativo ?: 'Sin SO')->sortDesc()->take(4)->all(),
                ];
            });

            $equipos = fn(array $q = []) => route('inventario.todos.equipos', ['dominio' => $dom->clave] + $q);
            $d += [
                'clave'     => $dom->clave,
                'label'     => $dom->label(),
                'color'     => $dom->color(),
                'icono'     => $dom->icono(),
                'antivirus' => $dom->antivirus(),
                'url'       => route('inventario.todos.dashboard', ['dominio' => $dom->clave]),
                'url_equipos'       => $equipos(),
                'url_sin_antivirus' => $equipos(['filtro' => 'sin_antivirus']),
                'url_sin_usuario'   => $equipos(['filtro' => 'sin_usuario']),
                'url_sin_ubicacion' => $equipos(['filtro' => 'sin_ubicacion']),
            ];

            // Solo el antivirus va al centro de alertas: "sin usuario" es crónico
            // en Unifrutti (GLPI no asigna dueño) y sería un aviso permanente.
            if ($d['ok'] && ($a = $this->alerta((int) $d['sin_antivirus'], "equipos {$dom->label()} sin {$dom->antivirus()}", $d['url_sin_antivirus'], 'rojo', 'bi-shield-exclamation'))) {
                $alertas[] = $a;
            }

            $dominios[] = $d;
        }

        return ['ok' => true, 'dominios' => $dominios, 'alertas' => $alertas];
    }

    /* ── Licencias ────────────────────────────────────────────────────────── */

    private function licencias(): array
    {
        $d = $this->recordar('inicio_licencias', self::CACHE_GLPI, function () {
            $l = (new LicenciasGlpi())->listado();

            return [
                'total'      => $l->count(),
                'vigente'    => $l->where('estado', 'vigente')->count(),
                'por_vencer' => $l->where('estado', 'por_vencer')->count(),
                'vencida'    => $l->where('estado', 'vencida')->count(),
                'perpetua'   => $l->where('estado', 'perpetua')->count(),
                'proximas'   => $l->whereIn('estado', ['vencida', 'por_vencer'])
                    ->sortBy('dias')->take(5)
                    ->map(fn($x) => ['id' => $x['id'], 'nombre' => $x['nombre'], 'dias' => $x['dias'], 'estado' => $x['estado']])
                    ->values()->all(),
            ];
        });

        $url = route('licencias.index');
        $d['url'] = $url;
        $d['alertas'] = $d['ok'] ? array_values(array_filter([
            $this->alerta($d['vencida'], 'licencias vencidas', $url, 'rojo', 'bi-key-fill'),
            $this->alerta($d['por_vencer'], 'licencias vencen en los próximos ' . LicenciasGlpi::AVISO_DIAS . ' días', $url, 'ambar', 'bi-calendar-x'),
        ])) : [];

        return $d;
    }

    /* ── Active Directory ─────────────────────────────────────────────────── */

    /** Conexiones con credenciales que este usuario puede ver. */
    private function conexionesAd(): array
    {
        $todas = $this->user->can('acceso_ad_consolidado');
        $out = [];

        foreach ((new ConsolidadoAd())->conexiones() as $c => $meta) {
            [$gate, $ruta] = self::AD[$c] ?? [null, null];
            if ($todas || ($gate && $this->user->can($gate))) {
                $out[$c] = $meta + ['ruta' => $this->user->can($gate) ? $ruta : null];
            }
        }

        return $out;
    }

    /**
     * Lee las filas del consolidado (caché de 30 min del propio módulo) y
     * resume por dominio. Columnas: 2 tipo, 6 estado, 10 último inicio.
     */
    private function ad(): array
    {
        $svc = new ConsolidadoAd();
        $dominios = [];
        $alertas  = [];
        $hace90   = now()->subDays(90);

        foreach ($this->conexionesAd() as $c => $meta) {
            $d = $svc->dominio($c);
            $nombre = $d['cuentas'][0][1] ?? null;
            $url = $meta['ruta'] ? route($meta['ruta'])
                : ($this->user->can('acceso_ad_consolidado') ? route('admin.ad_consolidado.index') : null);

            if (!empty($d['error'])) {
                $dominios[] = ['ok' => false, 'grupo' => $meta['grupo'], 'pais' => $meta['pais'], 'url' => $url];
                continue;
            }

            $filas = collect($d['cuentas']);
            $cuentas = $filas->whereIn(2, ['Usuario', 'Administrador', 'Genérica/Compartida', 'Servicio']);
            $personas = $filas->where(2, 'Usuario');
            $equipos  = $filas->where(2, 'Equipo');

            $inactivo = function ($f) use ($hace90) {
                if ($f[6] !== 'Habilitada') return false;
                if ($f[10] === 'Nunca') return true;
                try { return Carbon::createFromFormat('d-m-Y', $f[10])->lt($hace90); } catch (\Throwable) { return false; }
            };

            $r = [
                'ok'             => true,
                'grupo'          => $meta['grupo'],
                'pais'           => $meta['pais'],
                'dominio'        => $nombre,
                'personas'       => $personas->where(6, '!=', 'Deshabilitada')->count(),
                'habilitadas'    => $cuentas->where(6, 'Habilitada')->count(),
                'deshabilitadas' => $cuentas->where(6, 'Deshabilitada')->count(),
                'bloqueadas'     => $cuentas->where(6, 'Bloqueada')->count(),
                'inactivas'      => $personas->filter($inactivo)->count(),
                'admins'         => $filas->where(2, 'Administrador')->where(6, '!=', 'Deshabilitada')->count(),
                'equipos'        => $equipos->where(6, 'Habilitada')->count(),
                'equipos_inact'  => $equipos->filter($inactivo)->count(),
                'generado'       => isset($d['generado']) ? Carbon::parse($d['generado'])->locale('es')->diffForHumans() : null,
                'url'            => $url,
            ];

            if ($a = $this->alerta($r['bloqueadas'], "cuentas bloqueadas en {$nombre}", $url ?? '#', 'ambar', 'bi-lock-fill')) $alertas[] = $a;

            $dominios[] = $r;
        }

        return [
            'ok'       => true,
            'dominios' => $dominios,
            'url_consolidado' => $this->user->can('acceso_ad_consolidado') ? route('admin.ad_consolidado.index') : null,
            'alertas'  => $alertas,
        ];
    }

    /* ── Entra ID: MFA ────────────────────────────────────────────────────── */

    private function entra(): array
    {
        $a = (new RegistroMfa())->analizar();
        $r = $a['resumen'];
        $url = route('admin.entra_id.mfa.dashboard');

        return [
            'ok'           => true,
            'total'        => $r['total'],
            'con_mfa'      => $r['con_mfa'],
            'sin_mfa'      => $r['sin_mfa'],
            'sin_dato'     => $r['sin_dato'],
            'pct'          => $r['con_mfa_pct'],
            'admins'       => $r['admins'],
            'admins_sin'   => $r['admins_sin_mfa'],
            'lic'          => $r['con_licencia'],
            'lic_sin'      => $r['con_licencia_sin_mfa'],
            'sspr_sin'     => $r['sspr_sin'],
            'metodos'      => array_slice($r['metodos'], 0, 4, true),
            'generado'     => $a['generado']->locale('es')->diffForHumans(),
            'url'          => $url,
            'url_entra'    => route('admin.entra_id.dashboard'),
            'url_buzones'  => route('admin.buzones.dashboard'),
            'alertas'      => array_values(array_filter([
                $this->alerta($r['admins_sin_mfa'], 'administradores de Entra ID sin MFA', $url, 'rojo', 'bi-shield-lock-fill'),
            ])),
        ];
    }

    /* ── Helpers ──────────────────────────────────────────────────────────── */

    /** Consulta cacheada; el fallo también se guarda (menos tiempo). */
    private function recordar(string $clave, int $ttl, \Closure $leer): array
    {
        $guardado = Cache::get($clave);
        if ($guardado !== null) return $guardado;

        try {
            $r = ['ok' => true] + $leer();
            Cache::put($clave, $r, $ttl);
        } catch (\Throwable $e) {
            report($e);
            $r = ['ok' => false, 'error' => $e->getMessage()];
            Cache::put($clave, $r, self::CACHE_ERROR);
        }

        return $r;
    }

    private function alerta(int $n, string $texto, string $url, string $color, string $icono): ?array
    {
        if ($n <= 0) return null;

        return [
            'n' => $n, 'texto' => $texto, 'url' => $url, 'icono' => $icono,
            'color' => $color === 'rojo' ? '#dc2626' : '#d97706',
        ];
    }
}
