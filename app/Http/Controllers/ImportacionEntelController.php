<?php

namespace App\Http\Controllers;

use App\Models\ImportacionEntel;
use App\Models\ImportacionEntelDetalle;
use App\Models\LineaTelefonica;
use App\Services\Importaciones\AsistenteImportacion;
use App\Services\Importaciones\ErrorImportacion;
use App\Services\Importaciones\LectorEntel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Facturas de Entel. La lectura del archivo está en LectorEntel; el asistente, en AsistenteImportacion. */
class ImportacionEntelController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $importaciones = ImportacionEntel::withSum('detalles as total_monto', 'monto')
            ->orderByDesc('periodo_anio')
            ->orderByDesc('periodo_mes')
            ->orderByDesc('id')
            ->paginate(20);

        return view('importaciones_entel.index', compact('importaciones'));
    }

    public function create()
    {
        return view('importaciones_entel.create');
    }

    /**
     * Paso 2 del asistente: sube el archivo, lo lee y devuelve la vista previa
     * (JSON) sin guardar nada. El archivo queda aparte hasta confirmar.
     */
    public function previsualizar(Request $request)
    {
        $datos = $this->validarPeriodo($request) + $request->validate([
            'archivo' => 'required|file|mimes:xls,xlsx,application/vnd.ms-excel|max:20480',
        ]);
        $token = AsistenteImportacion::guardarTemporal($request->file('archivo'), 'entel', [
            'periodo_mes' => (int) $datos['periodo_mes'], 'periodo_anio' => (int) $datos['periodo_anio'],
        ]);
        $previa = AsistenteImportacion::recuperar($token, 'entel');

        try {
            $leido = LectorEntel::leer($previa['absoluta'], $previa['nombre']);
        } catch (ErrorImportacion $e) {
            AsistenteImportacion::olvidar($token);
            return response()->json(['mensaje' => $e->getMessage()], 422);
        }
        $leido['filas'] = AsistenteImportacion::cruzar($leido['filas']);
        $vista = AsistenteImportacion::vistaPrevia($leido, 'Entel', ImportacionEntel::class, ImportacionEntelDetalle::class, 'importaciones_entel.show');
        $vista['meta'] += ['archivo' => $previa['nombre'], 'periodo' => $this->periodoTexto((int) $datos['periodo_mes'], (int) $datos['periodo_anio'])];

        return response()->json(['token' => $token] + $vista);
    }

    /**
     * Paso 3: guarda la importación. Con `token` usa el archivo de la vista
     * previa; sin él acepta el archivo directo (el formulario de siempre).
     */
    public function store(Request $request)
    {
        $periodo = $this->validarPeriodo($request);
        $token   = $request->input('token');
        if ($token) {
            $previa = AsistenteImportacion::recuperar($token, 'entel');
            if (!$previa) {
                return redirect()->route('importaciones_entel.create')->withErrors(['archivo' => 'La vista previa venció. Vuelve a subir el archivo.']);
            }
            [$ruta, $nombre] = [$previa['absoluta'], $previa['nombre']];
        } else {
            $request->validate(['archivo' => 'required|file|mimes:xls,xlsx,application/vnd.ms-excel|max:20480']);
            [$ruta, $nombre] = [$request->file('archivo')->getRealPath(), $request->file('archivo')->getClientOriginalName()];
        }

        try {
            $leido = LectorEntel::leer($ruta, $nombre);
        } catch (ErrorImportacion $e) {
            return back()->withErrors(['archivo' => $e->getMessage()]);
        }
        if (ImportacionEntel::where('folio', $leido['folio'])->where('tipo_servicio', $leido['tipo_servicio'])->exists()) {
            return back()->withErrors(['archivo' => "Ya existe una importación {$leido['tipo_servicio']} con el folio {$leido['folio']}."]);
        }
        $filas = AsistenteImportacion::cruzar($leido['filas']);
        $mes = (int) $periodo['periodo_mes'];
        $anio = (int) $periodo['periodo_anio'];

        $importacion = DB::transaction(function () use ($leido, $filas, $mes, $anio, $nombre) {
            $importacion = ImportacionEntel::create([
                'folio'           => $leido['folio'],
                'tipo_servicio'   => $leido['tipo_servicio'],
                'codigo_servicio' => $leido['codigo_servicio'],
                'periodo_cobro'   => $this->periodoTexto($mes, $anio),
                'periodo_anio'    => $anio,
                'periodo_mes'     => $mes,
                'archivo_nombre'  => $nombre,
                'total_lineas'    => count($filas),
            ]);
            $ahora = now();
            $detalles = array_map(fn($f) => [
                'id_importacion'      => $importacion->id,
                'numero_servicio'     => $f['numero'],
                'plan_tarifario'      => $f['plan'],
                'monto'               => $f['monto'],
                'id_linea_telefonica' => $f['id_linea'],
                'created_at'          => $ahora,
                'updated_at'          => $ahora,
            ], $filas);
            foreach (array_chunk($detalles, 500) as $chunk) {
                ImportacionEntelDetalle::insert($chunk);
            }
            return $importacion;
        });
        if ($token) AsistenteImportacion::olvidar($token);
        AsistenteImportacion::avisar('Entel', $importacion, $filas, 'importaciones_entel.show', 'importaciones_entel.index');

        return redirect()->route('importaciones_entel.show', $importacion)
            ->with('success', "Importación Entel {$leido['tipo_servicio']} procesada: " . count($filas) . ' líneas.');
    }

    private function validarPeriodo(Request $request): array
    {
        return $request->validate([
            'periodo_anio' => 'required|integer|min:2020|max:2099',
            'periodo_mes'  => 'required|integer|min:1|max:12',
        ]);
    }

    private function periodoTexto(int $mes, int $anio): string
    {
        $meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        return $meses[$mes] . ' ' . $anio;
    }

    public function show(ImportacionEntel $importaciones_entel)
    {
        $importacion = $importaciones_entel->load('detalles.lineaTelefonica.usuario', 'detalles.lineaTelefonica.empresa');
        $enSistema   = $importacion->detalles->whereNotNull('id_linea_telefonica')->count();
        $sinSistema  = $importacion->detalles->whereNull('id_linea_telefonica')->count();

        // IDs de líneas que ya están cruzadas en esta importación
        $idsEnImportacion = $importacion->detalles
            ->whereNotNull('id_linea_telefonica')
            ->pluck('id_linea_telefonica');

        // IDs de líneas que alguna vez aparecieron en importaciones del mismo tipo (Movil o BAM)
        // Así no mezclamos líneas Móvil con BAM ni viceversa
        $idsConHistorial = ImportacionEntelDetalle::whereHas(
                'importacion', fn($q) => $q->where('tipo_servicio', $importacion->tipo_servicio)
            )
            ->whereNotNull('id_linea_telefonica')
            ->pluck('id_linea_telefonica')
            ->unique();

        // IDs de líneas presentes en la última importación del OTRO tipo (BAM ⇄ Móvil).
        // Si una línea migró de tipo, se factura allí y no debe marcarse como "faltante" aquí.
        $otroTipo = $importacion->tipo_servicio === 'BAM' ? 'Movil' : 'BAM';
        $ultimaOtroTipo = ImportacionEntel::ultimaPorTipo($otroTipo);
        $idsEnOtroTipo = $ultimaOtroTipo
            ? $ultimaOtroTipo->detalles()->whereNotNull('id_linea_telefonica')->pluck('id_linea_telefonica')
            : collect();

        // Líneas Entel activas del mismo tipo que NO aparecen en esta importación
        // (las inactivas se excluyen; y las que migraron al otro tipo tampoco).
        $lineasSinImportar = LineaTelefonica::with(['usuario', 'empresa'])
            ->whereHas('emisor', fn($q) => $q->where('nombre', 'like', '%Entel%'))
            ->whereIn('id', $idsConHistorial)
            ->whereNotIn('id', $idsEnImportacion)
            ->whereNotIn('id', $idsEnOtroTipo)
            ->where('estado', 'Activo')
            ->orderBy('linea')
            ->get();

        // Líneas inactivas en el sistema que SÍ aparecen en esta importación
        // (se las siguen cobrando aunque estén dadas de baja)
        $lineasInactivasFacturadas = $importacion->detalles
            ->whereNotNull('id_linea_telefonica')
            ->filter(fn($d) => $d->lineaTelefonica?->estado === 'Inactivo');

        return view('importaciones_entel.show', compact(
            'importacion', 'enSistema', 'sinSistema', 'lineasSinImportar', 'lineasInactivasFacturadas'
        ));
    }

    public function recruzar(ImportacionEntel $importaciones_entel)
    {
        foreach ($importaciones_entel->detalles()->get() as $detalle) {
            $numeroNormalizado = preg_match('/^56(\d{9})$/', $detalle->numero_servicio, $nm)
                ? $nm[1] : $detalle->numero_servicio;

            $linea = LineaTelefonica::where('linea', $numeroNormalizado)->first()
                  ?? LineaTelefonica::where('linea', $detalle->numero_servicio)->first();

            $detalle->update(['id_linea_telefonica' => $linea?->id]);
        }

        return redirect()->route('importaciones_entel.show', $importaciones_entel)
            ->with('success', 'Cruce re-procesado correctamente.');
    }

    public function destroy(ImportacionEntel $importaciones_entel)
    {
        $importaciones_entel->delete();
        return redirect()->route('importaciones_entel.index')
            ->with('success', 'Importación eliminada correctamente.');
    }
}
