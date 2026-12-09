<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Pestanas;

/**
 * Entrada única de Active Directory en el menú: elige el dominio.
 *
 * Los dominios son las pestañas de la sección «ad» (config/pestanas.php), así
 * que se ven solo los que el usuario tiene permitidos. Con uno solo no hay
 * nada que elegir y se entra directo; al unificar los AD pasa siempre eso.
 */
class SelectorAdController extends Controller
{
    private const DETALLE = [
        'admin.active_directory.index'  => ['#00695a', 'Chile'],
        'admin.active_directory2.index' => ['#c2410c', 'Perú'],
        'admin.active_directory3.index' => ['#0078d4', 'Dominio de destino de la unificación'],
        'admin.active_directory4.index' => ['#7c3aed', 'Cuentas del dominio'],
        'admin.ad_consolidado.index'    => ['#33433e', 'Las cuentas de todos los dominios juntas'],
    ];

    public function __invoke()
    {
        $dominios = Pestanas::permitidas('ad');
        abort_if($dominios->isEmpty(), 403);

        if ($dominios->count() === 1) {
            return redirect()->route($dominios->first()['ruta']);
        }

        return view('admin.ad.selector', [
            'dominios' => $dominios->map(fn ($t) => $t + [
                'color'   => self::DETALLE[$t['ruta']][0] ?? '#00695a',
                'detalle' => self::DETALLE[$t['ruta']][1] ?? '',
            ]),
        ]);
    }
}
