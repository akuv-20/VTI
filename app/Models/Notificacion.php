<?php

namespace App\Models;

use App\Models\Concerns\HoraLocal;
use Illuminate\Database\Eloquent\Model;

/** Un aviso de la campana para un usuario (ver App\Services\Notificaciones). */
class Notificacion extends Model
{
    /** Las horas se guardan en UTC y se muestran en la zona de cada usuario. */
    use HoraLocal;

    protected $table = 'notificaciones';

    protected $fillable = ['user_id', 'tipo', 'titulo', 'detalle', 'url', 'icono', 'tono', 'clave', 'leida_en'];

    protected $casts = ['leida_en' => 'datetime'];

    public function scopeNoLeidas($q)
    {
        return $q->whereNull('leida_en');
    }
}
