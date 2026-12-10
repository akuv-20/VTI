<?php

namespace App\Http\Controllers\Enlaces;

use App\Http\Controllers\Controller;
use App\Support\InformacionEntel;
use Illuminate\Http\Request;

/** Guarda la ficha de contacto con Entel (solo administradores). */
class InformacionController extends Controller
{
    public function guardar(Request $request)
    {
        $data = $request->validate([
            'datos'            => 'array|max:30',
            'datos.*.etiqueta' => 'nullable|string|max:80',
            'datos.*.valor'    => 'nullable|string|max:300',
            'pasos'            => 'nullable|string|max:5000',
            'notas'            => 'nullable|string|max:5000',
        ]);

        // Una fila sin etiqueta ni valor es una que se dejó en blanco: fuera.
        $datos = collect($data['datos'] ?? [])
            ->map(fn($d) => ['etiqueta' => trim((string) ($d['etiqueta'] ?? '')), 'valor' => trim((string) ($d['valor'] ?? ''))])
            ->filter(fn($d) => $d['etiqueta'] !== '' || $d['valor'] !== '')
            ->values()
            ->all();

        InformacionEntel::guardar($datos, trim((string) ($data['pasos'] ?? '')), trim((string) ($data['notas'] ?? '')), $request->user()->name);

        return back()->with('success', 'Información de Entel actualizada.');
    }
}
