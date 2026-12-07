<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Combinación de filtros de un listado guardada con nombre (ver <x-vistas>). */
class VistaGuardada extends Model
{
    protected $table = 'vistas_guardadas';

    protected $fillable = ['user_id', 'ruta', 'nombre', 'consulta'];

    /** URL del listado con los filtros de la vista. */
    public function url(): string
    {
        return route($this->ruta) . ($this->consulta !== '' ? '?' . $this->consulta : '');
    }
}
