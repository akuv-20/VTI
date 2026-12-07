<?php

namespace App\Services;

use App\Models\Sitio;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * La ficha 360° de un sitio: su estado en vivo, cómo le fue la última semana
 * y lo que le ha pasado, en una sola pantalla de lectura. La ficha de edición
 * (admin.sitios.show) sigue siendo donde se cambian los datos.
 *
 * La disponibilidad sale de las alertas de CheckMK de los últimos 7 días (una
 * sola consulta para todos los sitios, cacheada), no de la vista de
 * disponibilidad: esa pide dos viajes por host y tarda.
 */
class FichaSitio
{
    public const DIAS = 7;
    private const CACHE_EVENTOS = 600;

    public function __construct(
        private SitiosCheckMk $puente = new SitiosCheckMk(),
        private CheckMkClient $cmk = new CheckMkClient(),
    ) {}

    public function datos(Sitio $sitio): array
    {
        $sitio->loadMissing(['equipos', 'hosts', 'fotos', 'tecnico', 'levantadoPor', 'mapa', 'empresa', 'isp', 'zona']);

        $hosts   = $sitio->todosLosHosts();
        $estados = $this->puente->estadoDeSitio($sitio);
        $eventos = $this->eventos();

        $porHost = [];
        foreach ($hosts as $h) {
            $propios = $eventos['ok'] ? array_values(array_filter($eventos['datos'], fn($e) => $e[1] === $h)) : [];
            $porHost[$h] = [
                'host'    => $h,
                'rol'     => $this->rolDe($sitio, $h),
                'estado'  => $estados[$h]['estado'] ?? 'na',
                'detalle' => $estados[$h]['detalle'] ?? null,
                'desde'   => $estados[$h]['desde'] ?? null,
                'eventos' => $propios,
                'caidas'  => count(array_filter($propios, fn($e) => $e[2] === 'caido')),
                'pct'     => $eventos['ok'] ? $this->disponibilidad($propios, $estados[$h]['estado'] ?? null) : null,
            ];
        }

        // El que manda es el primer host del sitio (los de enlace van antes que los de equipos).
        $principal = $porHost ? reset($porHost) : null;
        $arriba    = count(array_filter($porHost, fn($h) => $h['estado'] === 'up'));

        return [
            'hosts'      => $porHost,
            'principal'  => $principal,
            'arriba'     => $arriba,
            'caidas'     => array_sum(array_column($porHost, 'caidas')),
            'cmk_ok'     => $eventos['ok'],
            'cmk_error'  => $eventos['error'] ?? null,
            'linea'      => $this->lineaTiempo($sitio, $porHost),
        ];
    }

    /** Alertas firmes de host de los últimos 7 días, de todo CheckMK. El fallo se cachea igual que el éxito. */
    private function eventos(): array
    {
        $guardado = Cache::get('ficha_sitio_eventos');
        if ($guardado !== null) return $guardado;

        try {
            $r = ['ok' => true, 'datos' => $this->cmk->eventosHost(self::DIAS * 24)];
            $ttl = self::CACHE_EVENTOS;
        } catch (\Throwable $e) {
            report($e);
            $r = ['ok' => false, 'datos' => [], 'error' => $e->getMessage()];
            $ttl = 60;
        }
        Cache::put('ficha_sitio_eventos', $r, $ttl);

        return $r;
    }

    /**
     * Porcentaje del tiempo arriba en la ventana, a partir de los cambios de
     * estado. El estado al inicio se deduce del primer evento (si lo primero
     * que pasó fue «volvió», estaba caído); sin eventos, vale el estado actual.
     */
    private function disponibilidad(array $eventos, ?string $estadoActual): ?float
    {
        if (in_array($estadoActual, ['ausente', 'na', null], true) && !$eventos) return null;

        $fin    = now()->timestamp;
        $inicio = $fin - self::DIAS * 86400;
        $caido  = $eventos ? $eventos[0][2] === 'arriba' : $estadoActual === 'down';
        $abajo  = 0;
        $t      = $inicio;

        foreach ($eventos as [$ts, , $estado]) {
            $ts = max($inicio, min($fin, $ts));
            if ($caido) $abajo += $ts - $t;
            $t = $ts;
            $caido = $estado === 'caido';
        }
        if ($caido) $abajo += $fin - $t;

        return round(100 - $abajo / ($fin - $inicio) * 100, 2);
    }

    private function rolDe(Sitio $sitio, string $host): string
    {
        $h = $sitio->hosts->firstWhere('host_name', $host);
        if ($h) return $h->rol_label;
        $eq = $sitio->equipos->firstWhere('host_name', $host);

        return $eq ? ($eq->tipo_label . ($eq->nombre ? " · {$eq->nombre}" : '')) : '';
    }

    private function lineaTiempo(Sitio $sitio, array $porHost): array
    {
        $ev = [];

        // Caídas y vueltas de la última semana. Una caída que se recupera se
        // muestra como un solo evento con su duración, que es lo que importa.
        foreach ($porHost as $h) {
            $abierta = null;
            foreach ($h['eventos'] as [$ts, , $estado]) {
                if ($estado === 'caido') { $abierta = $ts; continue; }
                $fecha = $this->fecha($ts);
                if ($abierta !== null) {
                    $ev[] = ['fecha' => $this->fecha($abierta), 'icono' => 'bi-arrow-down-circle', 'tono' => 'peligro',
                             'titulo' => "{$h['host']} estuvo caído " . $this->duracion($ts - $abierta),
                             'detalle' => "Volvió a las {$fecha->format('H:i')}" . ($h['rol'] ? " · {$h['rol']}" : '')];
                } else {
                    $ev[] = ['fecha' => $fecha, 'icono' => 'bi-arrow-up-circle', 'tono' => 'exito',
                             'titulo' => "{$h['host']} volvió", 'detalle' => $h['rol'] ?: null];
                }
                $abierta = null;
            }
            if ($abierta !== null) {
                $ev[] = ['fecha' => $this->fecha($abierta), 'icono' => 'bi-exclamation-octagon', 'tono' => 'peligro',
                         'titulo' => "{$h['host']} se cayó y sigue caído", 'detalle' => $h['rol'] ?: null];
            }
        }

        // Hitos de la ficha.
        $ev[] = ['fecha' => $sitio->created_at, 'icono' => 'bi-plus-circle', 'tono' => 'info', 'titulo' => 'Se creó la ficha'];
        if ($sitio->levantado_at) {
            $ev[] = ['fecha' => $sitio->levantado_at, 'icono' => 'bi-clipboard-check', 'tono' => 'info',
                     'titulo' => 'Levantamiento en terreno', 'detalle' => $sitio->levantadoPor?->name];
        }
        if ($sitio->fecha_instalacion) {
            $ev[] = ['fecha' => $sitio->fecha_instalacion, 'solo_fecha' => true, 'icono' => 'bi-ethernet', 'tono' => 'exito',
                     'titulo' => 'Instalación del enlace', 'detalle' => $sitio->isp?->nombre];
        }
        foreach ($sitio->equipos as $eq) {
            $ev[] = ['fecha' => $eq->created_at, 'icono' => $eq->icono, 'tono' => 'neutro',
                     'titulo' => 'Se registró ' . mb_strtolower($eq->tipo_label) . ($eq->nombre ? " «{$eq->nombre}»" : ''),
                     'detalle' => $eq->marca_modelo];
        }
        // Las fotos se suben en tandas: una línea por día.
        foreach ($sitio->fotos->groupBy(fn($f) => $f->created_at?->toDateString()) as $dia => $fotos) {
            if (!$dia) continue;
            $ev[] = ['fecha' => $fotos->max('created_at'), 'icono' => 'bi-camera', 'tono' => 'neutro',
                     'titulo' => $fotos->count() === 1 ? 'Se subió una foto' : "Se subieron {$fotos->count()} fotos"];
        }

        return $ev;
    }

    private function fecha(int $ts): Carbon
    {
        return Carbon::createFromTimestamp($ts)->setTimezone(\App\Support\ZonaHoraria::actual());
    }

    private function duracion(int $seg): string
    {
        if ($seg < 60)    return "menos de un minuto";   // CheckMK a veces anota la caída y la vuelta en el mismo segundo
        if ($seg < 3600)  return round($seg / 60) . ' min';
        if ($seg < 86400) return floor($seg / 3600) . ' h ' . str_pad((string) round(($seg % 3600) / 60), 2, '0', STR_PAD_LEFT) . ' min';

        return floor($seg / 86400) . ' d ' . floor(($seg % 86400) / 3600) . ' h';
    }
}
