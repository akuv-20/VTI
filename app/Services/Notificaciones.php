<?php

namespace App\Services;

use App\Models\Notificacion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * La campana: avisos de lo que PASA (no del estado crónico, que ya está en el
 * centro de alertas del inicio).
 *
 * Fuentes, cada una sola y dentro de try/catch:
 *  - CheckMK: un host deja de responder o vuelve (se compara con la vuelta
 *    anterior; la primera vuelta solo anota la base, no avisa).
 *  - Licencias de GLPI: a 30, 7 y 1 día del vencimiento (una vez al día).
 *  - Tickets de GLPI: uno nuevo asignado a ti (por tu correo).
 *  - Importaciones de facturas: las avisa el propio controlador al guardar.
 *
 * Quién recibe qué sale de los mismos permisos de cada pantalla. Una fila por
 * destinatario; la clave del evento, única por usuario, evita duplicados.
 *
 * revisar() corre desde el scheduler cada minuto (`notificaciones:revisar`) y,
 * si el scheduler no estuviera andando, desde la propia consulta de la
 * campana cuando la última vuelta tiene más de unos minutos.
 */
class Notificaciones
{
    /** Más caídas que esto en una misma vuelta se avisan como una sola (corte general). */
    private const CAIDAS_AGRUPAR = 5;
    private const UMBRALES_LICENCIA = [30, 7, 1];
    private const CLAVE_ULTIMA = 'notificaciones_ultima_revision';

    // ── Envío ───────────────────────────────────────────────────────────

    /**
     * Crea la notificación para cada destinatario. Si alguno ya la tenía (misma
     * clave), se omite en silencio. Devuelve cuántas se crearon.
     */
    public static function enviar(iterable $usuarios, array $n): int
    {
        $ahora = now();
        $filas = [];
        foreach ($usuarios as $u) {
            $filas[] = [
                'user_id' => $u instanceof User ? $u->id : (int) $u,
                'tipo'    => $n['tipo'],
                'titulo'  => Str::limit($n['titulo'], 197),
                'detalle' => isset($n['detalle']) ? Str::limit($n['detalle'], 297) : null,
                'url'     => $n['url'] ?? null,
                'icono'   => $n['icono'] ?? 'bi-bell',
                'tono'    => $n['tono'] ?? 'info',
                'clave'   => Str::limit($n['clave'], 150, ''),
                'created_at' => $ahora, 'updated_at' => $ahora,
            ];
        }

        return $filas ? DB::table('notificaciones')->insertOrIgnore($filas) : 0;
    }

    /** Usuarios activos que cumplen el filtro (normalmente un permiso). */
    public static function destinatarios(callable $filtro): Collection
    {
        return User::with('modulos')->where('activo', true)->get()->filter($filtro)->values();
    }

    // ── Revisión de fuentes ─────────────────────────────────────────────

    /** Una vuelta por todas las fuentes. Nunca lanza: cada fuente falla sola. */
    public static function revisar(): array
    {
        $lock = Cache::lock('notificaciones_revisando', 120);
        if (!$lock->get()) return ['omitida' => true];

        try {
            $res = [];
            foreach (['hosts', 'licencias', 'tickets'] as $fuente) {
                try {
                    $res[$fuente] = self::$fuente();
                } catch (\Throwable $e) {
                    $res[$fuente] = 'error: ' . $e->getMessage();
                    Log::warning("Notificaciones: falló la fuente {$fuente}", ['error' => $e->getMessage()]);
                }
            }
            Cache::forever(self::CLAVE_ULTIMA, now()->getTimestamp());

            return $res;
        } finally {
            $lock->release();
        }
    }

    /** Para la campana: revisa solo si nadie lo hizo hace rato (scheduler detenido). */
    public static function revisarSiHaceFalta(int $segundos = 180): void
    {
        $ultima = (int) Cache::get(self::CLAVE_ULTIMA, 0);
        if (now()->getTimestamp() - $ultima >= $segundos) self::revisar();
    }

    /** CheckMK: hosts que dejaron de responder o volvieron desde la vuelta anterior. */
    private static function hosts(): string
    {
        $estados = (new SitiosCheckMk())->estados();
        if ($estados->isEmpty()) return 'sin datos';

        // Caído = no OK y sin downtime programado (lo mismo que cuenta el inicio).
        $caidos = $estados->filter(fn($h) => !$h['downtime'] && $h['state'] !== 0);
        $antes  = Cache::get('notificaciones_hosts_caidos');
        Cache::forever('notificaciones_hosts_caidos', $caidos->keys()->all());
        if ($antes === null) return 'base anotada: ' . $caidos->count() . ' caídos';

        $caen    = $caidos->keys()->diff($antes)->values();
        $vuelven = collect($antes)->diff($caidos->keys())->filter(fn($h) => ($estados[$h]['state'] ?? null) === 0)->values();
        if ($caen->isEmpty() && $vuelven->isEmpty()) return 'sin cambios';

        $para = self::destinatarios(fn($u) => $u->can('acceso_monitoreo'));
        $url  = route('admin.monitoreo.muro', [], false);

        if ($caen->count() > self::CAIDAS_AGRUPAR) {
            self::enviar($para, [
                'tipo' => 'host_caida', 'tono' => 'peligro', 'icono' => 'bi-exclamation-octagon-fill', 'url' => $url,
                'titulo'  => "{$caen->count()} hosts dejaron de responder a la vez",
                'detalle' => 'Posible corte general: ' . $caen->take(6)->implode(', ') . ($caen->count() > 6 ? '…' : ''),
                'clave'   => 'hosts:caida:' . md5($caen->implode(',')) . ':' . now()->format('YmdHi'),
            ]);
        } else {
            foreach ($caen as $h) {
                $e = $estados[$h];
                self::enviar($para, [
                    'tipo' => 'host_caida', 'tono' => 'peligro', 'icono' => 'bi-exclamation-octagon-fill', 'url' => $url,
                    'titulo'  => "{$h} dejó de responder",
                    'detalle' => trim(($e['address'] ? "{$e['address']} · " : '') . Str::limit($e['output'], 140)),
                    'clave'   => "host:{$h}:caida:" . ($e['since'] ?? now()->getTimestamp()),
                ]);
            }
        }
        foreach ($vuelven as $h) {
            $e = $estados[$h];
            self::enviar($para, [
                'tipo' => 'host_vuelve', 'tono' => 'exito', 'icono' => 'bi-check-circle-fill', 'url' => $url,
                'titulo'  => "{$h} volvió a responder",
                'detalle' => $e['address'] ?: null,
                'clave'   => "host:{$h}:vuelve:" . ($e['since'] ?? now()->getTimestamp()),
            ]);
        }

        return "caen {$caen->count()}, vuelven {$vuelven->count()}";
    }

    /** Licencias que cruzan los 30, 7 o 1 día antes de vencer. Una vez al día. */
    private static function licencias(): string
    {
        if (!Cache::add('notificaciones_licencias_' . now()->format('Ymd'), 1, 86400)) return 'ya revisadas hoy';

        $para = self::destinatarios(fn($u) => $u->can('acceso_licencias'));
        if ($para->isEmpty()) return 'sin destinatarios';

        $n = 0;
        foreach ((new LicenciasGlpi())->listado() as $l) {
            $dias = $l['dias'];
            if ($dias === null || $dias < 0 || $dias > max(self::UMBRALES_LICENCIA)) continue;
            $umbral = collect(self::UMBRALES_LICENCIA)->sort()->first(fn($u) => $dias <= $u);
            $cuando = match (true) { $dias === 0 => 'vence hoy', $dias === 1 => 'vence mañana', default => "vence en {$dias} días" };
            $n += self::enviar($para, [
                'tipo' => 'licencia', 'tono' => $dias <= 7 ? 'peligro' : 'aviso', 'icono' => 'bi-key-fill',
                'titulo'  => "{$l['nombre']} {$cuando}",
                'detalle' => 'Vencimiento: ' . \Carbon\Carbon::parse($l['vence'])->format('d-m-Y'),
                'url'     => route('licencias.show', $l['id'], false),
                'clave'   => "licencia:{$l['id']}:{$umbral}:{$l['vence']}",
            ]);
        }

        return "{$n} avisos";
    }

    /**
     * Tickets abiertos recién asignados a cada usuario en GLPI. Por usuario se
     * guarda qué tickets ya tenía; la primera vez solo se anota la base.
     */
    private static function tickets(): string
    {
        $usuarios = self::destinatarios(fn($u) => $u->email && $u->can('acceso_asistencia'));
        if ($usuarios->isEmpty()) return 'sin destinatarios';

        $dominio = DominioInventario::de(RankingTickets::DOMINIO);
        if (!$dominio) return 'sin dominio GLPI';
        $db  = DB::connection($dominio->glpi());
        $web = GlpiApi::urlWeb();
        $n   = 0;

        foreach ($usuarios as $u) {
            // El usuario de GLPI con el mismo correo (se recuerda un día, también si no hay).
            $glpiId = Cache::remember("notificaciones_glpi_usuario_{$u->id}", 86400, function () use ($db, $u) {
                $id = $db->table('glpi_users')->where('name', $u->email)->where('is_deleted', 0)->value('id')
                    ?? $db->table('glpi_users as g')->join('glpi_useremails as e', 'e.users_id', '=', 'g.id')
                        ->where('e.email', $u->email)->where('g.is_deleted', 0)->value('g.id');
                return $id ? (int) $id : 0;
            });
            if (!$glpiId) continue;

            $tickets = $db->table('glpi_tickets as t')
                ->join('glpi_tickets_users as tu', fn($j) => $j->on('tu.tickets_id', '=', 't.id')->where('tu.type', 2))
                ->where('tu.users_id', $glpiId)->where('t.is_deleted', 0)->whereIn('t.status', [1, 2, 3, 4])
                ->pluck('t.name', 't.id');

            $clave = "notificaciones_tickets_{$u->id}";
            $antes = Cache::get($clave);
            Cache::forever($clave, $tickets->keys()->all());
            if ($antes === null) continue;

            foreach ($tickets->except($antes) as $id => $titulo) {
                $n += self::enviar([$u], [
                    'tipo' => 'ticket', 'tono' => 'info', 'icono' => 'bi-ticket-detailed-fill',
                    'titulo'  => "Te asignaron el ticket #{$id}",
                    'detalle' => $titulo,
                    'url'     => "{$web}/front/ticket.form.php?id={$id}",
                    'clave'   => "ticket:{$id}:asignado",
                ]);
            }
        }

        return "{$n} avisos";
    }

    /** Borra lo viejo: leídas de más de 30 días y cualquiera de más de 90. */
    public static function limpiar(): int
    {
        return Notificacion::where(fn($q) => $q->whereNotNull('leida_en')->where('created_at', '<', now()->subDays(30)))
            ->orWhere('created_at', '<', now()->subDays(90))
            ->delete();
    }
}
