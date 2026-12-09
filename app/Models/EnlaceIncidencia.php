<?php

namespace App\Models;

use App\Models\Concerns\HoraLocal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un reclamo al proveedor por una falla de un servicio.
 *
 * «Reiterada» no se guarda: es que el mismo servicio haya tenido otra
 * incidencia en los 30 días anteriores (ver scopeConReiterada). Así se
 * mantiene sola aunque se corrija una fecha o se borre un registro.
 */
class EnlaceIncidencia extends Model
{
    use HoraLocal;

    protected $table = 'enlaces_incidencias';

    protected $guarded = ['id'];

    protected $casts = [
        'abierta_at'              => 'datetime',
        'cerrada_at'              => 'datetime',
        'hora_desconocida'        => 'boolean',
        'cierre_hora_desconocida' => 'boolean',
        'reiterada'               => 'boolean',
    ];

    public const ESTADOS = [
        'abierta' => 'Abierta',
        'cerrada' => 'Cerrada',
    ];

    /** Categorías fijas (las mismas del Excel), con su ícono y tono. */
    public const CATEGORIAS = [
        'caida'         => ['texto' => 'Caída de servicio', 'icono' => 'bi-x-octagon-fill',     'tono' => 'rojo'],
        'intermitencia' => ['texto' => 'Intermitencia',     'icono' => 'bi-activity',           'tono' => 'ambar'],
        'lentitud'      => ['texto' => 'Lentitud',          'icono' => 'bi-hourglass-split',    'tono' => 'azul'],
        'corte_fibra'   => ['texto' => 'Corte de fibra',    'icono' => 'bi-scissors',           'tono' => 'violeta'],
        'telefonia'     => ['texto' => 'Telefonía',         'icono' => 'bi-telephone-x-fill',   'tono' => 'naranja'],
        'otro'          => ['texto' => 'Otro',              'icono' => 'bi-question-circle',    'tono' => 'gris'],
    ];

    /** Motivos que se ofrecen al escribir (la lista del Excel); se puede escribir otro. */
    public const MOTIVOS_SUGERIDOS = [
        'Servicio caído', 'Intermitencia', 'Lentitud', 'Intermitencia y lentitud',
        'Corte de fibra', 'Caída Trunk IP', 'Problema telefonía / anexo', 'Sin Internet',
    ];

    /** Días hacia atrás en que otra incidencia del mismo servicio la vuelve reiterada. */
    public const DIAS_REITERADA = 30;

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(EnlaceServicio::class, 'enlace_servicio_id');
    }

    public function reportadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reportado_por_id');
    }

    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function seguimientos(): HasMany
    {
        return $this->hasMany(EnlaceSeguimiento::class, 'enlace_incidencia_id')->orderBy('fecha_at');
    }

    /** Agrega la columna calculada `reiterada` (0/1). */
    public function scopeConReiterada(Builder $q): Builder
    {
        if (is_null($q->getQuery()->columns)) $q->select('enlaces_incidencias.*');

        return $q->selectRaw(
            'exists (select 1 from enlaces_incidencias ant
                      where ant.enlace_servicio_id = enlaces_incidencias.enlace_servicio_id
                        and ant.id <> enlaces_incidencias.id
                        and ant.abierta_at < enlaces_incidencias.abierta_at
                        and ant.abierta_at >= enlaces_incidencias.abierta_at - interval ? day) as reiterada',
            [self::DIAS_REITERADA]
        );
    }

    public function scopeAbiertas(Builder $q): Builder
    {
        return $q->where('estado', 'abierta');
    }

    public function getNombreReportadoPorAttribute(): ?string
    {
        return $this->reportadoPor?->name ?? $this->reportado_por_texto;
    }

    /** Nombre + primer apellido («Ricardo Alvarado»), para las tablas. */
    public function getNombreCortoReportadoPorAttribute(): ?string
    {
        if (!$this->reportadoPor) return $this->reportado_por_texto;

        $p = preg_split('/\s+/', trim($this->reportadoPor->name), -1, PREG_SPLIT_NO_EMPTY);
        return count($p) >= 4 ? "{$p[0]} {$p[2]}" : implode(' ', array_slice($p, 0, 2));
    }

    public function getCategoriaInfoAttribute(): ?array
    {
        return self::CATEGORIAS[$this->categoria] ?? null;
    }

    /**
     * Minutos entre apertura y cierre; null si falta una de las dos o alguna
     * no tiene hora (una fecha suelta daría un tiempo inventado).
     */
    public function getMinutosResolucionAttribute(): ?int
    {
        if (!$this->abierta_at || !$this->cerrada_at || $this->hora_desconocida || $this->cierre_hora_desconocida) return null;

        return max(0, (int) $this->abierta_at->diffInMinutes($this->cerrada_at));
    }

    /** Hace cuánto está abierta, en minutos (solo las abiertas con hora). */
    public function getMinutosAbiertaAttribute(): ?int
    {
        if ($this->estado !== 'abierta' || !$this->abierta_at) return null;

        return max(0, (int) $this->abierta_at->diffInMinutes(now()));
    }

    /** «3 d 4 h», «5 h 20 min», «12 min». */
    public static function duracion(?int $minutos): ?string
    {
        if ($minutos === null) return null;
        if ($minutos < 60) return $minutos . ' min';
        if ($minutos < 1440) {
            $h = intdiv($minutos, 60);
            $m = $minutos % 60;
            return $h . ' h' . ($m ? ' ' . $m . ' min' : '');
        }
        $d = intdiv($minutos, 1440);
        $h = intdiv($minutos % 1440, 60);
        return $d . ' d' . ($h ? ' ' . $h . ' h' : '');
    }

    /** Fecha para mostrar: sin hora cuando el registro no la tenía. */
    public static function fechaTexto(?CarbonInterface $f, bool $sinHora): string
    {
        if (!$f) return 'Sin fecha';

        return $f->format($sinHora ? 'd-m-Y' : 'd-m-Y H:i');
    }
}
