<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un equipo del GLPI viejo en el seguimiento de la migración a Helpdesk.
 * El estado no se guarda: se calcula (ver estado()), igual que la «reiterada»
 * de las incidencias. Módulo provisorio (ver MigracionGlpi).
 */
class MigracionGlpiEquipo extends Model
{
    protected $table = 'migracion_glpi_equipos';

    protected $guarded = ['id'];

    protected $casts = [
        'excluido_auto'         => 'boolean',
        'decision_at'           => 'datetime',
        'ultimo_reporte_origen' => 'datetime',
        'migrado_at'            => 'datetime',
        'origen_eliminado_at'   => 'datetime',
        'helpdesk_sin_agente'   => 'boolean',
        'cargado_at'            => 'datetime',
    ];

    public const ESTADOS = [
        'migrado'     => ['Migrado',              'bi-check-circle-fill',     '#16a34a'],
        'cargado'     => ['Cargado, falta agente', 'bi-cloud-check',          '#0284c7'],
        'pendiente'   => ['Pendiente',            'bi-hourglass-split',       '#d97706'],
        'sin_reporte' => ['Pendiente sin reportar','bi-wifi-off',             '#dc2626'],
        'baja'        => ['Dado de baja',         'bi-trash3',                '#64748b'],
        'no_migrar'   => ['No se migra',          'bi-slash-circle',          '#7c3aed'],
    ];

    /** No se migra: lo decidió alguien, o es de etiquetado y nadie dijo lo contrario. */
    public function noSeMigra(): bool
    {
        return $this->decision === 'no_migrar' || ($this->excluido_auto && $this->decision !== 'migrar');
    }

    public function estado(int $diasSinReporte): string
    {
        if ($this->helpdesk_id)          return $this->helpdesk_sin_agente ? 'cargado' : 'migrado';
        if ($this->noSeMigra())          return 'no_migrar';
        if ($this->origen_eliminado_at)  return 'baja';

        $limite = now()->subDays($diasSinReporte);

        return (!$this->ultimo_reporte_origen || $this->ultimo_reporte_origen->lt($limite)) ? 'sin_reporte' : 'pendiente';
    }
}
