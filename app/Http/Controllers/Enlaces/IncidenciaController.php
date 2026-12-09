<?php

namespace App\Http\Controllers\Enlaces;

use App\Http\Controllers\Controller;
use App\Models\EnlaceIncidencia;
use App\Models\EnlaceServicio;
use App\Models\User;
use App\Support\ZonaHoraria;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Incidencias de enlaces: los reclamos al proveedor (Entel) cuando un servicio
 * falla. Se registran, se les anota cada llamada (seguimientos) y se cierran
 * con la solución que dio el proveedor.
 *
 * Las fechas llegan del formulario en la zona horaria de quien registra
 * (datetime-local) y el modelo las guarda en UTC (HoraLocal).
 */
class IncidenciaController extends Controller
{
    public function index(Request $request)
    {
        $zona   = ZonaHoraria::actual();
        $estado = in_array($request->input('estado'), ['abierta', 'cerrada'], true) ? $request->input('estado') : null;
        $anio   = (int) $request->input('anio') ?: null;

        $q = EnlaceIncidencia::query()
            ->with(['servicio:id,nombre,codigo_servicio', 'reportadoPor:id,name'])
            ->conReiterada()
            ->when($estado, fn ($q) => $q->where('estado', $estado))
            ->when($request->filled('servicio'), fn ($q) => $q->where('enlace_servicio_id', (int) $request->input('servicio')))
            ->when($request->filled('categoria'), fn ($q) => $request->input('categoria') === 'sin'
                ? $q->whereNull('categoria')
                : $q->where('categoria', $request->input('categoria')))
            ->when($anio, function ($q) use ($anio, $zona) {
                $desde = Carbon::create($anio, 1, 1, 0, 0, 0, $zona);
                $q->whereBetween('abierta_at', [$desde->copy()->utc(), $desde->copy()->addYear()->utc()]);
            })
            ->when($request->filled('buscar'), function ($q) use ($request) {
                $t = '%' . trim($request->input('buscar')) . '%';
                $q->where(fn ($w) => $w->where('numero_ticket', 'like', $t)
                    ->orWhere('motivo', 'like', $t)
                    ->orWhere('solucion', 'like', $t)
                    ->orWhere('tecnico_proveedor', 'like', $t)
                    ->orWhere('tecnico_terreno', 'like', $t)
                    ->orWhere('reportado_por_texto', 'like', $t)
                    ->orWhereHas('servicio', fn ($s) => $s->where('nombre', 'like', $t)->orWhere('codigo_servicio', 'like', $t)));
            });

        if ($request->boolean('reiteradas')) {
            $q->having('reiterada', 1);
        }

        // Las abiertas primero; después, lo más reciente. Las del histórico sin
        // fecha quedan al final.
        $incidencias = $q->orderByRaw("estado = 'abierta' desc")
            ->orderByRaw('abierta_at is null')
            ->orderByDesc('abierta_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $ahora = now($zona);
        $kpi = [
            'abiertas'   => EnlaceIncidencia::abiertas()->count(),
            'mes'        => EnlaceIncidencia::where('abierta_at', '>=', $ahora->copy()->startOfMonth()->utc())->count(),
            'anio'       => EnlaceIncidencia::where('abierta_at', '>=', $ahora->copy()->startOfYear()->utc())->count(),
            'reiteradas' => EnlaceIncidencia::query()->conReiterada()
                ->where('abierta_at', '>=', $ahora->copy()->startOfYear()->utc())
                ->having('reiterada', 1)->get()->count(),
        ];

        $anios = EnlaceIncidencia::whereNotNull('abierta_at')
            ->selectRaw('distinct year(abierta_at) as a')->orderByDesc('a')->pluck('a');

        return view('enlaces.incidencias.index', [
            'incidencias' => $incidencias,
            'kpi'         => $kpi,
            'anios'       => $anios,
            'servicios'   => EnlaceServicio::orderBy('nombre')->get(['id', 'nombre', 'activo']),
            'estado'      => $estado,
            'anio'        => $anio,
        ]);
    }

    public function create(Request $request)
    {
        $incidencia = new EnlaceIncidencia([
            'enlace_servicio_id' => $request->integer('servicio') ?: null,
            'reportado_por_id'   => auth()->id(),
        ]);

        return view('enlaces.incidencias.create', ['incidencia' => $incidencia] + $this->selects());
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        $incidencia = EnlaceIncidencia::create($datos + [
            'estado'        => 'abierta',
            'origen'        => 'manual',
            'creado_por_id' => auth()->id(),
        ]);

        return redirect()->route('enlaces.incidencias.show', $incidencia)
            ->with('success', 'Incidencia registrada.');
    }

    public function show(EnlaceIncidencia $incidencia)
    {
        $incidencia->load(['servicio.compania', 'servicio.sitio', 'reportadoPor', 'cerradaPor', 'creadoPor', 'seguimientos.user']);

        $reiterada = $incidencia->abierta_at && EnlaceIncidencia::where('enlace_servicio_id', $incidencia->enlace_servicio_id)
            ->where('id', '<>', $incidencia->id)
            ->where('abierta_at', '<', $incidencia->abierta_at)
            ->where('abierta_at', '>=', $incidencia->abierta_at->copy()->subDays(EnlaceIncidencia::DIAS_REITERADA))
            ->exists();

        // Las otras incidencias del mismo servicio, para ver si es un problema que vuelve.
        $otras = EnlaceIncidencia::where('enlace_servicio_id', $incidencia->enlace_servicio_id)
            ->where('id', '<>', $incidencia->id)
            ->orderByRaw('abierta_at is null')->orderByDesc('abierta_at')
            ->limit(6)->get();
        $totalServicio = EnlaceIncidencia::where('enlace_servicio_id', $incidencia->enlace_servicio_id)->count();

        return view('enlaces.incidencias.show', [
            'incidencia'    => $incidencia,
            'reiterada'     => $reiterada,
            'otras'         => $otras,
            'totalServicio' => $totalServicio,
            'eventos'       => $this->eventos($incidencia),
            'ahoraLocal'    => now(ZonaHoraria::actual())->format('Y-m-d\TH:i'),
        ]);
    }

    public function edit(EnlaceIncidencia $incidencia)
    {
        return view('enlaces.incidencias.edit', ['incidencia' => $incidencia] + $this->selects());
    }

    public function update(Request $request, EnlaceIncidencia $incidencia)
    {
        $datos = $this->validar($request, $incidencia);
        $incidencia->update($datos);

        return redirect()->route('enlaces.incidencias.show', $incidencia)
            ->with('success', 'Incidencia actualizada.');
    }

    public function cerrar(Request $request, EnlaceIncidencia $incidencia)
    {
        $request->validate([
            'cerrada_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'solucion'   => ['nullable', 'string', 'max:5000'],
        ]);

        $cierre = $this->fechaLocal($request->input('cerrada_at'));
        if ($incidencia->abierta_at && $cierre->lt($incidencia->abierta_at)) {
            return back()->withErrors(['cerrada_at' => 'El cierre no puede ser anterior a la apertura.'])->withInput();
        }

        $incidencia->update([
            'estado'                  => 'cerrada',
            'cerrada_at'              => $cierre,
            'cierre_hora_desconocida' => false,
            'solucion'                => $request->input('solucion'),
            'cerrada_por_id'          => auth()->id(),
        ]);

        return redirect()->route('enlaces.incidencias.show', $incidencia)->with('success', 'Incidencia cerrada.');
    }

    public function reabrir(EnlaceIncidencia $incidencia)
    {
        $antes = $incidencia->cerrada_at;
        $incidencia->update([
            'estado'                  => 'abierta',
            'cerrada_at'              => null,
            'cierre_hora_desconocida' => false,
            'cerrada_por_id'          => null,
        ]);
        // Queda constancia en el seguimiento; la solución anterior se conserva.
        $incidencia->seguimientos()->create([
            'user_id'  => auth()->id(),
            'fecha_at' => now(),
            'texto'    => 'Se reabrió la incidencia' . ($antes ? ' (estaba cerrada desde el ' . $antes->format('d-m-Y H:i') . ')' : '') . '.',
        ]);

        return redirect()->route('enlaces.incidencias.show', $incidencia)->with('success', 'Incidencia reabierta.');
    }

    public function seguimiento(Request $request, EnlaceIncidencia $incidencia)
    {
        $request->validate([
            'texto'    => ['required', 'string', 'max:5000'],
            'fecha_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);

        $incidencia->seguimientos()->create([
            'user_id'  => auth()->id(),
            'fecha_at' => $request->filled('fecha_at') ? $this->fechaLocal($request->input('fecha_at')) : now(),
            'texto'    => $request->input('texto'),
        ]);

        return redirect()->route('enlaces.incidencias.show', $incidencia)->with('success', 'Seguimiento agregado.');
    }

    public function destroy(EnlaceIncidencia $incidencia)
    {
        abort_unless(Gate::allows('admin'), 403);
        $incidencia->delete();

        return redirect()->route('enlaces.incidencias.index')->with('success', 'Incidencia eliminada.');
    }

    // ─────────────────────────────────────────────────────────────────────

    private function selects(): array
    {
        return [
            'servicios'  => EnlaceServicio::where('activo', true)->orderBy('nombre')->get(),
            'usuarios'   => User::where('activo', true)->orderBy('name')->get(['id', 'name']),
            // Para autocompletar: los técnicos de Entel ya anotados, el más reciente primero.
            'tecnicos'   => EnlaceIncidencia::whereNotNull('tecnico_proveedor')
                ->groupBy('tecnico_proveedor')
                ->orderByRaw('max(abierta_at) desc')
                ->limit(200)->pluck('tecnico_proveedor'),
        ];
    }

    private function validar(Request $request, ?EnlaceIncidencia $incidencia = null): array
    {
        $cerrada = $incidencia?->estado === 'cerrada';

        $v = $request->validate([
            'enlace_servicio_id' => ['required', 'exists:enlaces_servicios,id'],
            'abierta_at'         => [$incidencia && !$incidencia->abierta_at ? 'nullable' : 'required', 'date_format:Y-m-d\TH:i'],
            'numero_ticket'      => ['nullable', 'string', 'max:40'],
            'categoria'          => ['required', Rule::in(array_keys(EnlaceIncidencia::CATEGORIAS))],
            'motivo'             => ['nullable', 'string', 'max:255'],
            'reportado_por_id'   => ['nullable', 'exists:users,id'],
            'tecnico_proveedor'  => ['nullable', 'string', 'max:80'],
            'tecnico_terreno'    => ['nullable', 'string', 'max:80'],
            'cerrada_at'         => [$cerrada ? 'required' : 'nullable', 'date_format:Y-m-d\TH:i'],
            'solucion'           => ['nullable', 'string', 'max:5000'],
        ], [
            'enlace_servicio_id.required' => 'Elige el servicio afectado.',
            'categoria.required'          => 'Elige la categoría.',
            'abierta_at.required'         => 'Indica cuándo se reportó.',
        ]);

        $datos = collect($v)->except(['abierta_at', 'cerrada_at', 'solucion'])->all();
        $datos['numero_ticket'] = isset($datos['numero_ticket']) ? trim($datos['numero_ticket']) : null;

        // La fecha solo se toca si cambió: así una fecha sin hora del Excel no
        // queda «con hora 00:00» por el solo hecho de guardar el formulario.
        $apertura = $request->filled('abierta_at') ? $this->fechaLocal($request->input('abierta_at')) : null;
        if (!$incidencia || $this->cambio($incidencia->abierta_at, $apertura)) {
            $datos['abierta_at'] = $apertura;
            $datos['hora_desconocida'] = false;
        }

        if ($cerrada) {
            $cierre = $this->fechaLocal($request->input('cerrada_at'));
            if ($this->cambio($incidencia->cerrada_at, $cierre)) {
                $datos['cerrada_at'] = $cierre;
                $datos['cierre_hora_desconocida'] = false;
            }
            $datos['solucion'] = $request->input('solucion');
        }

        $finApertura = $datos['abierta_at'] ?? $incidencia?->abierta_at;
        $finCierre   = $datos['cerrada_at'] ?? $incidencia?->cerrada_at;
        if ($cerrada && $finApertura && $finCierre && $finCierre->lt($finApertura)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cerrada_at' => 'El cierre no puede ser anterior a la apertura.']);
        }

        return $datos;
    }

    private function fechaLocal(string $valor): Carbon
    {
        return Carbon::createFromFormat('Y-m-d\TH:i', $valor, ZonaHoraria::actual());
    }

    /** ¿La fecha del formulario (al minuto) es distinta de la guardada? */
    private function cambio(?\Carbon\CarbonInterface $guardada, ?Carbon $nueva): bool
    {
        if (!$guardada || !$nueva) return $guardada != $nueva;

        return $guardada->copy()->setTimezone(ZonaHoraria::actual())->format('Y-m-d H:i') !== $nueva->format('Y-m-d H:i');
    }

    /** Línea de tiempo de la ficha: apertura, cada seguimiento y el cierre. */
    private function eventos(EnlaceIncidencia $i): array
    {
        $ev = [];
        if ($i->abierta_at) {
            $ev[] = [
                'fecha'      => $i->abierta_at,
                'solo_fecha' => $i->hora_desconocida,
                'titulo'     => 'Se reportó a ' . (\Illuminate\Support\Str::before($i->servicio->compania->nombre ?? '', ' - ') ?: 'el proveedor') . ($i->numero_ticket ? ' · ticket ' . $i->numero_ticket : ''),
                'detalle'    => collect([$i->nombre_reportado_por, $i->tecnico_proveedor ? 'atendió ' . $i->tecnico_proveedor : null])->filter()->implode(' · ') ?: null,
                'icono'      => 'bi-telephone-outbound-fill',
                'tono'       => 'aviso',
            ];
        }
        foreach ($i->seguimientos as $s) {
            $ev[] = [
                'fecha'   => $s->fecha_at,
                'titulo'  => $s->texto,
                'detalle' => $s->autor,
                'icono'   => 'bi-chat-left-text',
                'tono'    => 'info',
            ];
        }
        if ($i->estado === 'cerrada' && $i->cerrada_at) {
            $ev[] = [
                'fecha'      => $i->cerrada_at,
                'solo_fecha' => $i->cierre_hora_desconocida,
                'titulo'     => 'Cerrada' . ($i->solucion ? ': ' . $i->solucion : ''),
                'detalle'    => $i->cerradaPor?->name,
                'icono'      => 'bi-check-circle-fill',
                'tono'       => 'exito',
            ];
        }

        return $ev;
    }
}
