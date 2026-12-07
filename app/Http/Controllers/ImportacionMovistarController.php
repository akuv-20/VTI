<?php

namespace App\Http\Controllers;

use App\Models\ImportacionMovistar;
use App\Models\ImportacionMovistarDetalle;
use App\Models\LineaTelefonica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\Importaciones\AsistenteImportacion;
use App\Services\Importaciones\ErrorImportacion;
use App\Services\Importaciones\LectorMovistar;

/** Facturas de Movistar. La lectura del ZIP está en LectorMovistar; el asistente, en AsistenteImportacion. */
class ImportacionMovistarController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $importaciones = ImportacionMovistar::withSum('detalles as total_monto', 'monto')
            ->orderByDesc('periodo_anio')
            ->orderByDesc('periodo_mes')
            ->orderByDesc('id')
            ->paginate(20);

        return view('importaciones_movistar.index', compact('importaciones'));
    }

    public function create()
    {
        return view('importaciones_movistar.create');
    }

    /**
     * Paso 2 del asistente: sube el ZIP, lo lee y devuelve la vista previa
     * (JSON) sin guardar nada. El archivo queda aparte hasta confirmar.
     */
    public function previsualizar(Request $request)
    {
        $request->validate(['archivo' => 'required|file|mimes:zip|max:20480']);
        $token  = AsistenteImportacion::guardarTemporal($request->file('archivo'), 'movistar');
        $previa = AsistenteImportacion::recuperar($token, 'movistar');

        try {
            $leido = LectorMovistar::leer($previa['absoluta']);
        } catch (ErrorImportacion $e) {
            AsistenteImportacion::olvidar($token);
            return response()->json(['mensaje' => $e->getMessage()], 422);
        }
        $leido['filas'] = AsistenteImportacion::cruzar($leido['filas']);
        $vista = AsistenteImportacion::vistaPrevia($leido, 'Movistar', ImportacionMovistar::class, ImportacionMovistarDetalle::class, 'importaciones_movistar.show');
        $vista['meta'] += [
            'archivo' => $previa['nombre'],
            'periodo' => $leido['periodo_cobro'],
            'emision' => \Carbon\Carbon::parse($leido['fecha_emision'])->format('d-m-Y'),
        ];

        return response()->json(['token' => $token] + $vista);
    }

    /**
     * Paso 3: guarda la importación. Con `token` usa el archivo de la vista
     * previa; sin él acepta el ZIP directo (el formulario de siempre).
     */
    public function store(Request $request)
    {
        $token = $request->input('token');
        if ($token) {
            $previa = AsistenteImportacion::recuperar($token, 'movistar');
            if (!$previa) {
                return redirect()->route('importaciones_movistar.create')->withErrors(['archivo' => 'La vista previa venció. Vuelve a subir el archivo.']);
            }
            [$ruta, $nombre] = [$previa['absoluta'], $previa['nombre']];
        } else {
            $request->validate(['archivo' => 'required|file|mimes:zip|max:20480']);
            [$ruta, $nombre] = [$request->file('archivo')->getRealPath(), $request->file('archivo')->getClientOriginalName()];
        }

        try {
            $leido = LectorMovistar::leer($ruta);
        } catch (ErrorImportacion $e) {
            return back()->withErrors(['archivo' => $e->getMessage()]);
        }
        if (ImportacionMovistar::where('folio', $leido['folio'])->where('tipo_servicio', $leido['tipo_servicio'])->exists()) {
            return back()->withErrors(['archivo' => "El folio {$leido['folio']} ({$leido['tipo_servicio']}) ya fue importado anteriormente."]);
        }
        $filas = AsistenteImportacion::cruzar($leido['filas']);

        $importacion = DB::transaction(function () use ($leido, $filas, $nombre) {
            $importacion = ImportacionMovistar::create([
                'folio'           => $leido['folio'],
                'tipo_servicio'   => $leido['tipo_servicio'],
                'codigo_servicio' => $leido['codigo_servicio'],
                'fecha_emision'   => $leido['fecha_emision'],
                'periodo_cobro'   => $leido['periodo_cobro'],
                'periodo_anio'    => $leido['periodo_anio'],
                'periodo_mes'     => $leido['periodo_mes'],
                'archivo_nombre'  => $nombre,
                'total_lineas'    => count($filas),
            ]);
            $ahora = now();
            $detalles = array_map(fn($f) => [
                'id_importacion'      => $importacion->id,
                'numero_servicio'     => $f['numero'],
                'plan_tarifario'      => $f['plan'],
                'producto'            => $f['producto'],
                'monto'               => $f['monto'],
                'id_linea_telefonica' => $f['id_linea'],
                'created_at'          => $ahora,
                'updated_at'          => $ahora,
            ], $filas);
            foreach (array_chunk($detalles, 200) as $chunk) {
                ImportacionMovistarDetalle::insert($chunk);
            }
            return $importacion;
        });
        if ($token) AsistenteImportacion::olvidar($token);
        AsistenteImportacion::avisar('Movistar', $importacion, $filas, 'importaciones_movistar.show', 'importaciones_movistar.index');

        return redirect()->route('importaciones_movistar.show', $importacion)
            ->with('success', "Importación procesada: {$leido['folio']} ({$leido['tipo_servicio']}).");
    }

    public function show(ImportacionMovistar $importaciones_movistar)
    {
        $importacion = $importaciones_movistar;
        $detalles = $importacion->detalles()
            ->with('lineaTelefonica.usuario', 'lineaTelefonica.empresa')
            ->orderBy('numero_servicio')
            ->paginate(50);

        $totalEncontradas   = $importacion->detalles()->whereNotNull('id_linea_telefonica')->count();
        $totalNoEncontradas = $importacion->total_lineas - $totalEncontradas;

        // IDs de líneas cruzadas en esta importación
        $idsEnImportacion = $importacion->detalles()
            ->whereNotNull('id_linea_telefonica')
            ->pluck('id_linea_telefonica');

        // IDs de líneas que alguna vez aparecieron en importaciones del mismo tipo (Movil o BAM)
        $idsConHistorial = ImportacionMovistarDetalle::whereHas(
                'importacion', fn($q) => $q->where('tipo_servicio', $importacion->tipo_servicio)
            )
            ->whereNotNull('id_linea_telefonica')
            ->pluck('id_linea_telefonica')
            ->unique();

        // IDs de líneas presentes en la última importación del OTRO tipo (BAM ⇄ Móvil).
        // Si una línea migró de tipo (p. ej. de BAM a Móvil), se factura allí y no debe
        // marcarse como "faltante" en este tipo.
        $otroTipo = $importacion->tipo_servicio === 'BAM' ? 'Movil' : 'BAM';
        $ultimaOtroTipo = ImportacionMovistar::ultimaPorTipo($otroTipo);
        $idsEnOtroTipo = $ultimaOtroTipo
            ? $ultimaOtroTipo->detalles()->whereNotNull('id_linea_telefonica')->pluck('id_linea_telefonica')
            : collect();

        // Líneas Movistar activas del mismo tipo que NO aparecen en esta importación
        // (las inactivas se excluyen: si fueron dadas de baja, es esperado que no estén;
        //  y las que migraron al otro tipo tampoco, porque se facturan allí).
        $lineasSinImportar = LineaTelefonica::with(['usuario', 'empresa'])
            ->whereHas('emisor', fn($q) => $q->where('nombre', 'like', '%Movistar%'))
            ->whereIn('id', $idsConHistorial)
            ->whereNotIn('id', $idsEnImportacion)
            ->whereNotIn('id', $idsEnOtroTipo)
            ->where('estado', 'Activo')
            ->orderBy('linea')
            ->get();

        // Líneas inactivas en el sistema que SÍ aparecen en esta importación
        $lineasInactivasFacturadas = $importacion->detalles()
            ->whereNotNull('id_linea_telefonica')
            ->whereHas('lineaTelefonica', fn($q) => $q->where('estado', 'Inactivo'))
            ->with('lineaTelefonica.usuario', 'lineaTelefonica.empresa')
            ->get();

        return view('importaciones_movistar.show', compact(
            'importacion', 'detalles', 'totalEncontradas', 'totalNoEncontradas',
            'lineasSinImportar', 'lineasInactivasFacturadas'
        ));
    }

    public function recruzar(ImportacionMovistar $importaciones_movistar)
    {
        $detalles = $importaciones_movistar->detalles()->get();

        foreach ($detalles as $detalle) {
            $numeroNormalizado = preg_match('/^56(\d{9})$/', $detalle->numero_servicio, $nm)
                ? $nm[1]
                : $detalle->numero_servicio;

            $linea = LineaTelefonica::where('linea', $numeroNormalizado)->first()
                  ?? LineaTelefonica::where('linea', $detalle->numero_servicio)->first();

            $detalle->update(['id_linea_telefonica' => $linea?->id]);
        }

        return redirect()->route('importaciones_movistar.show', $importaciones_movistar)
            ->with('success', 'Cruce re-procesado correctamente.');
    }

    public function destroy(ImportacionMovistar $importaciones_movistar)
    {
        $importaciones_movistar->delete();
        return redirect()->route('importaciones_movistar.index')
            ->with('success', 'Importación eliminada.');
    }
}
