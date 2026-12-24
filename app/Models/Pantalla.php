<?php

namespace App\Models;

use App\Models\Concerns\HoraLocal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Un equipo que muestra una web a pantalla completa. El agente instalado en él
 * (resources/pantallas/agente.sh) consulta a VTI qué mostrar e informa su
 * estado; VTI nunca se conecta al equipo.
 */
class Pantalla extends Model
{
    use HoraLocal;

    protected $guarded = ['id'];

    protected $hidden = ['codigo_hash', 'token_hash'];

    protected $casts = [
        'codigo_vence_at' => 'datetime',
        'instalada_at'    => 'datetime',
        'visto_at'        => 'datetime',
        'encendido_at'    => 'datetime',
        'reabierto_at'    => 'datetime',
        'navegador'       => 'boolean',
        'aplicada'        => 'boolean',
        'desviada'        => 'boolean',
    ];

    /** Cada cuántos segundos consulta el equipo. */
    public const INTERVALO = 30;

    /** Segundos sin consultar para darla por perdida (unas cuatro vueltas). */
    public const SIN_SENAL = 130;

    /** Versión del agente que entrega VTI: subirla al cambiar agente.sh. */
    public const VERSION_AGENTE = '3';

    /**
     * Pantallas de VTI que se abren sin usuario. Se guarda cuál es, no su URL:
     * así, si se regenera el token de TV, los equipos toman el nuevo solos.
     */
    public const DESTINOS = [
        'muro'       => ['texto' => 'Muro de monitoreo',         'ruta' => 'monitoreo.tv.muro'],
        'asistencia' => ['texto' => 'Monitor de asistencia',     'ruta' => 'asistencia.tv'],
        'mapas'      => ['texto' => 'Mapas de red (rotando)',    'ruta' => 'monitoreo.tv'],
        'url'        => ['texto' => 'Otra página web',           'ruta' => null],
    ];

    /** La URL que el equipo debe abrir ahora; null si el modo TV no tiene token. */
    public function urlDestino(): ?string
    {
        $ruta = self::DESTINOS[$this->destino]['ruta'] ?? null;
        if ($ruta === null) return $this->url;

        $token = (string) Configuracion::get('monitoreo_tv_token', '');

        return $token !== '' ? route($ruta, $token) : null;
    }

    public function getDestinoTextoAttribute(): string
    {
        return $this->destino === 'url'
            ? self::sinSecretos($this->url)
            : (self::DESTINOS[$this->destino]['texto'] ?? '—');
    }

    /** Código de alta de un uso, válido 24 horas. Se devuelve una sola vez. */
    public function nuevoCodigo(): string
    {
        // Sin 0/O ni 1/I: se teclea a mano en el equipo.
        $letras = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $codigo = '';
        for ($i = 0; $i < 8; $i++) $codigo .= $letras[random_int(0, strlen($letras) - 1)];

        $this->update(['codigo_hash' => self::hash($codigo), 'codigo_vence_at' => now()->addDay()]);

        return $codigo;
    }

    public static function porCodigo(string $codigo): ?self
    {
        return self::where('codigo_hash', self::hash(strtoupper(trim($codigo))))
            ->where('codigo_vence_at', '>', now())->first();
    }

    public static function hash(string $valor): string
    {
        return hash('sha256', $valor);
    }

    /** Dirección para mostrar: sin parámetros ni el token del modo TV. */
    public static function sinSecretos(?string $url): string
    {
        $url = preg_replace('~[?#].*$~', '', (string) $url);

        return (string) preg_replace('~(/tv/)[^/]+~', '$1…', $url);
    }

    public function conSenal(): bool
    {
        return $this->visto_at !== null && $this->visto_at->gt(now()->subSeconds(self::SIN_SENAL));
    }

    /**
     * Qué le pasa, en una frase. CheckMK dice si el equipo responde y el agente
     * si la web se ve: juntos separan «está apagado» de «falla el agente».
     *
     * @param  string|null $host  up | down | downtime | ausente; null si no se sabe
     * @return array{clave:string,tono:string,icono:string,texto:string,detalle:?string}
     */
    public function estado(?string $host = null): array
    {
        $e = fn ($clave, $tono, $icono, $texto, $detalle = null) => compact('clave', 'tono', 'icono', 'texto', 'detalle');

        if (!$this->token_hash) {
            return $e('pendiente', 'neutro', 'bi-download', 'Sin instalar', 'Falta ejecutar el instalador en el equipo');
        }
        if (!$this->visto_at) {
            return $e('pendiente', 'neutro', 'bi-hourglass-split', 'Instalada, sin iniciar', 'Reinicia el equipo para que empiece');
        }
        if (!$this->conSenal()) {
            return $e('sin_senal', 'peligro', 'bi-wifi-off', 'Sin señal', match ($host) {
                'up'    => 'El equipo responde, pero el agente no informa',
                'down'  => 'El equipo está apagado o sin red',
                default => 'Apagado, sin red o con el agente detenido',
            });
        }
        if (!$this->urlDestino()) {
            return $e('problema', 'aviso', 'bi-key', 'Sin web que mostrar', 'El modo TV no tiene token: genéralo en Mapa de red');
        }
        if (!$this->navegador) {
            return $e('problema', 'peligro', 'bi-window-x', 'Navegador cerrado', 'El agente lo está volviendo a abrir');
        }
        if (!$this->aplicada) {
            return $e('ok', 'info', 'bi-arrow-repeat', 'Cambiando la web', 'La toma en la próxima consulta');
        }
        if ($falla = $this->fallaWeb()) {
            return $e('problema', 'peligro', 'bi-exclamation-triangle-fill', 'La web no abre', $falla);
        }
        if ($this->desviada) {
            return $e('problema', 'aviso', 'bi-box-arrow-in-right', 'Muestra otra página', match (true) {
                $this->destino === 'url'        => 'Puede estar pidiendo iniciar sesión',
                (int) $this->version_agente < 2 => 'Reinstala el agente para que vuelva sola',
                default                         => 'Vuelve sola en unos minutos',
            });
        }
        if ($this->video === 'desconectado') {
            return $e('problema', 'aviso', 'bi-plug', 'Sin TV conectada', 'La TV está apagada, sin cable o en otra entrada');
        }
        if ($this->video === 'apagado') {
            return $e('problema', 'aviso', 'bi-display', 'Imagen apagada', 'El equipo dejó de mandar imagen a la TV');
        }

        return $e('ok', 'exito', 'bi-check-circle-fill', 'Mostrando', $this->titulo);
    }

    private function fallaWeb(): ?string
    {
        if ($this->web_codigo === null) return null;

        if ($this->web_codigo === 0) {
            return match ($this->web_error) {
                6       => 'El equipo no encuentra ese nombre (DNS)',
                7       => 'El servidor rechaza la conexión',
                28      => 'El servidor no respondió a tiempo',
                35, 60  => 'El certificado de la web no es válido para el equipo',
                default => 'El equipo no logra conectarse a la web',
            };
        }

        // 401/403 no cuentan: muchas webs rechazan a curl y se ven bien en el navegador.
        return $this->web_codigo >= 500 || in_array($this->web_codigo, [404, 410], true)
            ? "La web responde con error {$this->web_codigo}" : null;
    }

    public function agenteAntiguo(): bool
    {
        return $this->version_agente !== null && $this->version_agente !== self::VERSION_AGENTE;
    }

    /** Se guarda corto: los títulos de algunas webs son larguísimos. */
    public function setTituloAttribute(?string $v): void
    {
        $this->attributes['titulo'] = $v !== null && $v !== '' ? Str::limit($v, 190) : null;
    }
}
