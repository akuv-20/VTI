<?php

namespace App\Http\Controllers;

use App\Support\VersionDespliegue;

/**
 * Versión desplegada, para que las pantallas sin interacción se recarguen
 * solas tras un despliegue. Pública: la piden también las TV sin sesión, y
 * solo entrega el commit abreviado.
 */
class VersionController extends Controller
{
    public function __invoke()
    {
        return response()->json(['v' => VersionDespliegue::actual()])
            ->header('Cache-Control', 'no-store');
    }
}
