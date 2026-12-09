<?php

namespace App\Models;

use App\Models\Concerns\HoraLocal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un servicio contratado al proveedor (enlace, internet, trama telefónica…),
 * sobre el que se reportan incidencias. El código de servicio puede repetirse
 * entre servicios: la llave es el id.
 */
class EnlaceServicio extends Model
{
    use HoraLocal;

    protected $table = 'enlaces_servicios';

    protected $guarded = ['id'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    /** Tipos que usa Entel en sus contratos; el campo acepta cualquier otro. */
    public const TIPOS_SUGERIDOS = ['ACCE MPGD', 'ACCE MVST', 'ACCE MPLS', 'Internet', 'Firewall', 'Trama telefónica', 'Trunk IP'];

    public function compania(): BelongsTo
    {
        return $this->belongsTo(Compania::class, 'compania_id');
    }

    public function sitio(): BelongsTo
    {
        return $this->belongsTo(Sitio::class, 'sitio_id');
    }

    public function incidencias(): HasMany
    {
        return $this->hasMany(EnlaceIncidencia::class, 'enlace_servicio_id');
    }

    /** «Nueva Esperanza · 10000013029», para los selectores. */
    public function getEtiquetaAttribute(): string
    {
        return $this->nombre . ($this->codigo_servicio ? ' · ' . $this->codigo_servicio : '');
    }
}
