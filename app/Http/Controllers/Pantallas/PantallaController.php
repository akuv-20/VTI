<?php

namespace App\Http\Controllers\Pantallas;

use App\Http\Controllers\Controller;
use App\Models\Configuracion;
use App\Models\Pantalla;
use App\Services\SitiosCheckMk;
use App\Support\FondoPantallas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** Administración de las pantallas: qué muestra cada una y cómo está. */
class PantallaController extends Controller
{
    public function index()
    {
        return view('pantallas.index', [
            'hay'   => Pantalla::exists(),
            'fondo' => FondoPantallas::actual(),
            // El fondo lo entiende el agente desde la versión 3.
            'sinFondo' => Pantalla::whereNotNull('version_agente')->orderBy('nombre')->get()
                ->filter(fn (Pantalla $p) => (int) $p->version_agente < 3)->pluck('nombre'),
        ]);
    }

    public function verFondo()
    {
        $fondo = FondoPantallas::actual() ?? abort(404);

        return response()->file($fondo['ruta']);
    }

    public function subirFondo(Request $request)
    {
        $request->validate([
            // Solo JPG y PNG: Ubuntu 22.04 no muestra WebP como fondo.
            'fondo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:10240',
                'dimensions:min_width=1024,min_height=576,max_width=7680,max_height=4320'],
        ], [
            'fondo.required'   => 'Elige la imagen del fondo.',
            'fondo.uploaded'   => 'La imagen no se pudo subir: puede ser muy pesada para el servidor.',
            'fondo.image'      => 'El fondo debe ser una imagen JPG o PNG.',
            'fondo.mimes'      => 'El fondo debe ser una imagen JPG o PNG.',
            'fondo.max'        => 'La imagen no puede pesar más de 10 MB.',
            'fondo.dimensions' => 'La imagen debe medir entre 1024×576 y 7680×4320. Lo ideal es 1920×1080.',
        ]);

        return FondoPantallas::guardar($request->file('fondo'))
            ? back()->with('success', 'Fondo guardado. Las pantallas encendidas lo toman en menos de un minuto.')
            : back()->with('error', 'No se pudo guardar el fondo en el servidor.');
    }

    public function quitarFondo()
    {
        FondoPantallas::quitar();

        return back()->with('success', 'Fondo quitado. Las pantallas vuelven al de Ubuntu.');
    }

    /** La tabla, aparte: la página la pide al abrir y la refresca sola. */
    public function lista()
    {
        $hosts = $this->hosts();

        $filas = Pantalla::orderBy('nombre')->get()->map(function (Pantalla $p) use ($hosts) {
            $host = $this->estadoHost($p->host_checkmk, $hosts);

            return ['p' => $p, 'host' => $host, 'estado' => $p->estado($host)];
        });

        return view('pantallas._lista', [
            'filas'  => $filas,
            'cuenta' => $filas->countBy(fn ($f) => $f['estado']['clave']),
            'cmk'    => $hosts !== null,
        ]);
    }

    public function create()
    {
        return view('pantallas.form', $this->formulario(new Pantalla(['destino' => 'muro'])));
    }

    public function store(Request $request)
    {
        $pantalla = Pantalla::create($this->validar($request));

        return $this->conCodigo($pantalla);
    }

    public function edit(Pantalla $pantalla)
    {
        return view('pantallas.form', $this->formulario($pantalla));
    }

    public function update(Request $request, Pantalla $pantalla)
    {
        $pantalla->fill($this->validar($request, $pantalla));
        $cambia = $pantalla->isDirty(['destino', 'url']);
        if ($cambia) $pantalla->aplicada = false;
        $pantalla->save();

        return redirect()->route('pantallas.index')->with('success', $cambia && $pantalla->conSenal()
            ? "«{$pantalla->nombre}» cambiará de web en menos de un minuto."
            : 'Pantalla actualizada.');
    }

    /** Al borrarla, su clave deja de servir; el equipo se queda con lo último que mostraba. */
    public function destroy(Pantalla $pantalla)
    {
        $pantalla->delete();

        return redirect()->route('pantallas.index')->with('success', "Se eliminó «{$pantalla->nombre}».");
    }

    public function instalacion(Pantalla $pantalla)
    {
        $codigo = session('pantalla_codigo');

        return view('pantallas.instalacion', [
            'pantalla' => $pantalla,
            'comando'  => $codigo ? 'wget -qO- ' . route('pantallas.agente.instalar', $codigo) . ' | sudo bash' : null,
        ]);
    }

    public function codigo(Pantalla $pantalla)
    {
        return $this->conCodigo($pantalla);
    }

    private function conCodigo(Pantalla $pantalla)
    {
        return redirect()->route('pantallas.instalacion', $pantalla)->with('pantalla_codigo', $pantalla->nuevoCodigo());
    }

    private function formulario(Pantalla $pantalla): array
    {
        return [
            'pantalla' => $pantalla,
            'hosts'    => $this->hosts(),
            'hayTv'    => (string) Configuracion::get('monitoreo_tv_token', '') !== '',
        ];
    }

    private function validar(Request $request, ?Pantalla $pantalla = null): array
    {
        $v = $request->validate([
            'nombre'       => ['required', 'string', 'max:120', Rule::unique('pantallas', 'nombre')->ignore($pantalla?->id)],
            'lugar'        => ['nullable', 'string', 'max:160'],
            'host_checkmk' => ['nullable', 'string', 'max:120'],
            'destino'      => ['required', Rule::in(array_keys(Pantalla::DESTINOS)), function ($campo, $valor, $falla) {
                if ($valor !== 'url' && (string) Configuracion::get('monitoreo_tv_token', '') === '') {
                    $falla('El modo TV no tiene token: genéralo primero en Mapa de red.');
                }
            }],
            // \S+: un salto de línea en la dirección rompería la respuesta al agente.
            'url'          => ['nullable', 'required_if:destino,url', 'string', 'max:2000', 'url:http,https', 'regex:/^\S+$/'],
        ], [
            'nombre.unique'   => 'Ya hay una pantalla con ese nombre.',
            'url.required_if' => 'Escribe la dirección que debe mostrar.',
            'url.url'         => 'Escribe la dirección completa, con https:// o http://.',
        ]);
        if ($v['destino'] !== 'url') $v['url'] = null;

        return $v;
    }

    /** Hosts de CheckMK, o null si no responde. La caída se recuerda un minuto. */
    private function hosts(): ?Collection
    {
        if (Cache::has('pantallas_checkmk_caido')) return null;

        try {
            return (new SitiosCheckMk())->estados();
        } catch (\Throwable) {
            Cache::put('pantallas_checkmk_caido', true, 60);

            return null;
        }
    }

    private function estadoHost(?string $nombre, ?Collection $hosts): ?string
    {
        if (!$nombre || $hosts === null) return null;

        $h = $hosts->get($nombre);
        if (!$h) return 'ausente';

        return $h['downtime'] ? 'downtime' : ($h['state'] === 0 ? 'up' : 'down');
    }
}
