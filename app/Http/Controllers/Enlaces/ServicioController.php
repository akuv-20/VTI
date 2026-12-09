<?php

namespace App\Http\Controllers\Enlaces;

use App\Http\Controllers\Controller;
use App\Models\Compania;
use App\Models\EnlaceServicio;
use App\Models\Sitio;
use App\Support\ZonaHoraria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Mantenedor de los servicios contratados sobre los que se reportan incidencias. */
class ServicioController extends Controller
{
    public function index(Request $request)
    {
        $inicioAnio = now(ZonaHoraria::actual())->startOfYear()->utc();
        $activo = $request->input('activo', 'si');

        $servicios = EnlaceServicio::query()
            ->with(['compania:id,nombre', 'sitio:id,nombre'])
            ->withCount([
                'incidencias',
                'incidencias as incidencias_anio' => fn ($q) => $q->where('abierta_at', '>=', $inicioAnio),
                'incidencias as incidencias_abiertas' => fn ($q) => $q->where('estado', 'abierta'),
            ])
            ->withMax('incidencias as ultima_at', 'abierta_at')
            ->when($activo === 'si', fn ($q) => $q->where('activo', true))
            ->when($activo === 'no', fn ($q) => $q->where('activo', false))
            ->when($request->filled('buscar'), function ($q) use ($request) {
                $t = '%' . trim($request->input('buscar')) . '%';
                $q->where(fn ($w) => $w->where('nombre', 'like', $t)->orWhere('codigo_servicio', 'like', $t)
                    ->orWhere('otc', 'like', $t)->orWhere('tipo', 'like', $t));
            })
            ->orderBy('nombre')
            ->get();

        return view('enlaces.servicios.index', compact('servicios', 'activo'));
    }

    public function create()
    {
        return view('enlaces.servicios.create', ['servicio' => new EnlaceServicio(['activo' => true, 'compania_id' => $this->entelId()])] + $this->selects());
    }

    public function store(Request $request)
    {
        EnlaceServicio::create($this->validar($request));

        return redirect()->route('enlaces.servicios.index')->with('success', 'Servicio creado.');
    }

    public function edit(EnlaceServicio $servicio)
    {
        return view('enlaces.servicios.edit', ['servicio' => $servicio] + $this->selects());
    }

    public function update(Request $request, EnlaceServicio $servicio)
    {
        $servicio->update($this->validar($request, $servicio));

        return redirect()->route('enlaces.servicios.index')->with('success', 'Servicio actualizado.');
    }

    public function destroy(EnlaceServicio $servicio)
    {
        // Con historial no se borra: se desactiva, para no perder las incidencias.
        if ($servicio->incidencias()->exists()) {
            return back()->with('error', 'El servicio tiene incidencias registradas: desactívalo en vez de eliminarlo.');
        }
        $servicio->delete();

        return redirect()->route('enlaces.servicios.index')->with('success', 'Servicio eliminado.');
    }

    private function selects(): array
    {
        return [
            'companias' => Compania::orderBy('nombre')->get(['id', 'nombre']),
            'sitios'    => Sitio::orderBy('nombre')->get(['id', 'nombre']),
        ];
    }

    private function validar(Request $request, ?EnlaceServicio $servicio = null): array
    {
        $v = $request->validate([
            'nombre'          => ['required', 'string', 'max:120', Rule::unique('enlaces_servicios', 'nombre')->ignore($servicio?->id)],
            'codigo_servicio' => ['nullable', 'string', 'max:40'],
            'compania_id'     => ['nullable', 'exists:companias,id'],
            'tipo'            => ['nullable', 'string', 'max:40'],
            'velocidad'       => ['nullable', 'string', 'max:20'],
            'otc'             => ['nullable', 'string', 'max:40'],
            'sitio_id'        => ['nullable', 'exists:sitios,id'],
            'host_checkmk'    => ['nullable', 'string', 'max:120'],
            'notas'           => ['nullable', 'string', 'max:5000'],
        ], [
            'nombre.unique' => 'Ya hay un servicio con ese nombre.',
        ]);
        $v['activo'] = $request->boolean('activo');

        return $v;
    }

    /** Proveedor por defecto de un servicio nuevo: Entel (fijo). */
    private function entelId(): ?int
    {
        return Compania::where('nombre', 'like', 'Entel%Fijo%')->value('id')
            ?? Compania::where('nombre', 'like', 'Entel%')->value('id');
    }
}
