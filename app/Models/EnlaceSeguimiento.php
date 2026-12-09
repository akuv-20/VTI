<?php

namespace App\Models;

use App\Models\Concerns\HoraLocal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una llamada o novedad sobre una incidencia ya abierta. */
class EnlaceSeguimiento extends Model
{
    use HoraLocal;

    protected $table = 'enlaces_seguimientos';

    protected $guarded = ['id'];

    protected $casts = [
        'fecha_at' => 'datetime',
    ];

    public function incidencia(): BelongsTo
    {
        return $this->belongsTo(EnlaceIncidencia::class, 'enlace_incidencia_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getAutorAttribute(): ?string
    {
        return $this->user?->name ?? $this->autor_texto;
    }
}
