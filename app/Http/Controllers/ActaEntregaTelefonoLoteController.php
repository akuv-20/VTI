<?php

namespace App\Http\Controllers;

use App\Models\ActaEntregaTelefono;
use App\Models\Aparato;
use App\Models\Equipo;
use App\Models\LineaTelefonica;
use App\Models\Marca;
use App\Models\UsuarioTelefonico;
use App\Support\ZonaHoraria;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Varias actas de entrega para una misma persona en un solo paso: los datos
 * comunes se escriben una vez y cada fila es un teléfono, con su propia acta.
 * Una fila con número de teléfono sale como «Equipo + SIM»; sin él, «Solo equipo».
 */
class ActaEntregaTelefonoLoteController extends Controller
{
    private const MAX_FILAS = 100;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function create()
    {
        return view('actas_entrega_telefono.lote', [
            'personas' => UsuarioTelefonico::orderBy('nombre')->pluck('nombre')->unique()->values(),
            'marcas'   => Marca::orderBy('nombre')->pluck('nombre')->unique()->values(),
            'modelos'  => Aparato::orderBy('modelo')->pluck('modelo')->filter()->unique()->values(),
            'hoy'      => now(ZonaHoraria::actual())->toDateString(),
            'maxFilas' => self::MAX_FILAS,
        ]);
    }

    /** Equipos del inventario a nombre de la persona, para cargarlos como filas. */
    public function equipos(Request $request)
    {
        $nombre = trim((string) $request->query('persona'));
        if ($nombre === '') return response()->json([]);

        $equipos = Equipo::with([
                'aparato.marca', 'ubicacion', 'lineaTelefonica.emisor',
                'lineaTelefonica.empresa', 'lineaTelefonica.ubicacion',
            ])
            ->where('estado', '!=', 'De baja')
            ->where(function ($q) use ($nombre) {
                $q->whereHas('usuario', fn($q2) => $q2->where('nombre', $nombre))
                  ->orWhereHas('lineaTelefonica.usuario', fn($q2) => $q2->where('nombre', $nombre));
            })
            ->orderBy('id')
            ->limit(self::MAX_FILAS)
            ->get();

        $filas = $equipos->map(function (Equipo $e) {
            $linea = $e->lineaTelefonica;
            $ubic  = $linea?->ubicacion?->nombre ?? $e->ubicacion?->nombre;

            return [
                'imei'      => $e->imei ?? '',
                'mac'       => $e->mac_wifi ?? '',
                'numero'    => $linea?->linea ?? '',
                'imei_sim'  => $linea?->imei_sim ?? '',
                'marca'     => $e->aparato?->marca?->nombre ?? '',
                'modelo'    => $e->aparato?->modelo ?? '',
                'propiedad' => $e->propiedad ?? '',
                'compania'  => $linea?->emisor?->nombre ?? '',
                'zona'      => trim(($linea?->empresa?->nombre ?? '') . ' - ' . ($ubic ?? ''), ' -'),
            ];
        });

        // Los que ya tienen acta no se cargan: la pantalla los nombra aparte.
        $previas = $this->actasPrevias($filas);

        return response()->json($filas->map(function ($f) use ($previas) {
            $acta = $previas['imei'][self::soloDatos($f['imei'])] ?? $previas['mac'][self::soloDatos($f['mac'])] ?? null;
            return $f + ['acta' => $acta?->id];
        })->values());
    }

    /** Revisión en vivo mientras se llena la lista. No guarda nada. */
    public function revisar(Request $request)
    {
        $filas = $this->leerFilas($request);

        return response()->json($this->revisarFilas($filas));
    }

    public function store(Request $request)
    {
        $comun = $request->validate([
            'nombre_receptor'  => 'required|string|max:150',
            'fecha_emision'    => 'required|date',
            'zona'             => 'nullable|string|max:150',
            'marca'            => 'nullable|string|max:100',
            'modelo'           => 'nullable|string|max:100',
            'propiedad'        => 'nullable|in:Empresa,Personal',
            'compania'         => 'nullable|string|max:100',
            'condicion'        => 'required|in:Nuevo,Usado',
            'accesorios'       => 'nullable|array:cargador_usb,cargador_auto,manos_libres,cd_informacion',
            'accesorios.*'     => 'in:SI,NO',
            'documentacion'    => 'nullable|array:manual_propietario,procedimiento_uso',
            'documentacion.*'  => 'in:SI,NO',
            'observacion'      => 'nullable|string|max:500',
        ], [
            'nombre_receptor.required' => 'Indica la persona que recibe.',
            'fecha_emision.required'   => 'Indica la fecha de entrega.',
        ]);

        $filas = $this->leerFilas($request);
        if ($filas->isEmpty()) {
            return response()->json(['message' => 'Agrega al menos un teléfono.'], 422);
        }

        $revision = $this->revisarFilas($filas);
        if ($revision['errores']) {
            return response()->json(['message' => 'Hay filas por corregir.'] + $revision, 422);
        }
        if ($revision['avisos'] && !$request->boolean('confirmar')) {
            return response()->json([
                'message' => 'Revisa los avisos. Si están bien, marca «Generar aunque haya avisos».',
            ] + $revision, 409);
        }

        $equipos = $this->equiposPorDato($filas);
        $lineas  = LineaTelefonica::with('emisor')
            ->whereIn('linea', $filas->pluck('numero')->filter())->get()->keyBy('linea');

        $ids = DB::transaction(fn() => $filas->map(function ($f) use ($comun, $equipos, $lineas) {
            $conSim = $f['numero'] !== '';
            $linea  = $conSim ? $lineas->get($f['numero']) : null;
            $equipo = $equipos['imei'][$f['imei']] ?? $equipos['mac'][self::soloDatos($f['mac'])] ?? null;

            return ActaEntregaTelefono::create([
                'id_linea_telefonica' => $linea?->id,
                'id_equipo'           => $equipo?->id,
                'tipo_acta'           => $conSim ? 'equipo_sim' : 'solo_equipo',
                'fecha_emision'       => $comun['fecha_emision'],
                'numero_telefono'     => $f['numero'] ?: null,
                'nombre_receptor'     => $comun['nombre_receptor'],
                'zona'                => $comun['zona'] ?? null,
                'marca'               => $f['marca'] ?: ($comun['marca'] ?? null),
                'modelo'              => $f['modelo'] ?: ($comun['modelo'] ?? null),
                'propiedad'           => $comun['propiedad'] ?? null,
                'compania'            => $conSim ? (($comun['compania'] ?? null) ?: $linea?->emisor?->nombre) : null,
                'imei_equipo'         => $f['imei'] ?: null,
                'mac_wifi'            => $f['mac'] ?: null,
                'imei_sim'            => $conSim ? ($f['imei_sim'] ?: $linea?->imei_sim) : null,
                'condicion'           => $comun['condicion'],
                'accesorios'          => $comun['accesorios'] ?? [],
                'documentacion'       => $comun['documentacion'] ?? [],
                'observacion'         => $comun['observacion'] ?? null,
                'impreso_por'         => auth()->user()->name,
            ])->id;
        }));

        return response()->json([
            'url' => route('actas_entrega_telefono.imprimir_varias', ['ids' => $ids->implode(',')]),
        ]);
    }

    /* ── Lectura y revisión de las filas ─────────────────────────────────── */

    /** Filas con algún dato, limpias. `n` es el número que se ve en pantalla. */
    private function leerFilas(Request $request): Collection
    {
        $request->validate([
            'filas'            => 'nullable|array|max:' . self::MAX_FILAS,
            'filas.*.n'        => 'required|integer',
            'filas.*.imei'     => 'nullable|string|max:100',
            'filas.*.mac'      => 'nullable|string|max:40',
            'filas.*.numero'   => 'nullable|string|max:50',
            'filas.*.imei_sim' => 'nullable|string|max:100',
            'filas.*.marca'    => 'nullable|string|max:100',
            'filas.*.modelo'   => 'nullable|string|max:100',
        ], ['filas.max' => 'Son demasiadas filas: el máximo es ' . self::MAX_FILAS . ' por vez.']);

        return collect($request->input('filas', []))->map(function ($f) {
            $mac = trim((string) ($f['mac'] ?? ''));

            return [
                'n'        => (int) $f['n'],
                'imei'     => preg_replace('/[\s\-]+/', '', (string) ($f['imei'] ?? '')),
                // Mismo formato que el inventario y el DHCP; si no es válida queda como vino.
                'mac'      => Equipo::normalizarMac($mac) ?? $mac,
                // Las líneas se guardan sin el +56.
                'numero'   => preg_replace(['/\s+/', '/^\+?56(?=\d{9}$)/'], '', (string) ($f['numero'] ?? '')),
                'imei_sim' => preg_replace('/\s+/', '', (string) ($f['imei_sim'] ?? '')),
                'marca'    => trim((string) ($f['marca'] ?? '')),
                'modelo'   => trim((string) ($f['modelo'] ?? '')),
            ];
        })->filter(fn($f) => implode('', array_diff_key($f, ['n' => 0])) !== '')->values();
    }

    /**
     * Errores (impiden generar) y avisos (se pueden aceptar), por número de fila.
     * Dentro de la lista un dato repetido es error: cada teléfono lleva una sola
     * acta. En otra acta es aviso: el teléfono puede estar cambiando de manos.
     */
    private function revisarFilas(Collection $filas): array
    {
        $errores = $avisos = [];
        $nombres = ['imei' => 'El IMEI', 'mac' => 'La MAC', 'numero' => 'El número', 'imei_sim' => 'El IMEI SIM'];

        foreach ($filas as $f) {
            if ($f['imei'] === '' && $f['mac'] === '') {
                $errores[$f['n']][] = 'Falta el IMEI o la MAC.';
            }
            if ($f['imei'] !== '' && !ctype_digit($f['imei'])) {
                $errores[$f['n']][] = preg_match('/^\d+([.,]\d+)?E\+?\d+$/i', $f['imei'])
                    ? 'Excel recortó el IMEI: da formato Número sin decimales a la columna y cópiala de nuevo.'
                    : 'El IMEI debe tener solo números.';
            } elseif ($f['imei'] !== '' && strlen($f['imei']) !== 15) {
                $avisos[$f['n']][] = 'El IMEI tiene ' . strlen($f['imei']) . ' dígitos (lo normal son 15).';
            }
            if ($f['mac'] !== '' && Equipo::normalizarMac($f['mac']) === null) {
                $errores[$f['n']][] = 'La MAC debe tener 12 dígitos hexadecimales.';
            }
            if ($f['imei_sim'] !== '' && $f['numero'] === '') {
                $errores[$f['n']][] = 'Trae IMEI SIM pero falta el número de teléfono.';
            }
        }

        foreach ($nombres as $campo => $nombre) {
            $grupos = $filas->filter(fn($f) => $f[$campo] !== '')->groupBy(fn($f) => strtolower($f[$campo]));
            foreach ($grupos as $grupo) {
                if ($grupo->count() < 2) continue;
                foreach ($grupo as $f) {
                    $otras = $grupo->pluck('n')->reject(fn($n) => $n === $f['n'])->implode(', ');
                    $errores[$f['n']][] = "{$nombre} se repite en la fila {$otras}.";
                }
            }
        }

        $previas = $this->actasPrevias($filas);
        foreach ($filas as $f) {
            // Si el IMEI y la MAC llevan a la misma acta, basta con decirlo una vez.
            $porActa = [];
            foreach (['imei' => 'IMEI', 'mac' => 'MAC'] as $campo => $etiqueta) {
                $acta = $previas[$campo][self::soloDatos($f[$campo])] ?? null;
                if ($acta) $porActa[$acta->id] = ['acta' => $acta, 'datos' => [...($porActa[$acta->id]['datos'] ?? []), $etiqueta]];
            }
            foreach ($porActa as $p) {
                $avisos[$f['n']][] = implode(' y ', $p['datos']) . " ya en el acta N° {$p['acta']->id}, del "
                    . $p['acta']->fecha_emision->format('d/m/Y') . ' (' . ($p['acta']->nombre_receptor ?? 'sin receptor') . ').';
            }
        }

        // La clave es el N° de fila que se ve en pantalla (desde 1).
        return ['errores' => $errores, 'avisos' => $avisos];
    }

    /** Última acta de entrega por IMEI y por MAC, sin importar cómo se escribieron. */
    private function actasPrevias(Collection $filas): array
    {
        $previas = ['imei' => [], 'mac' => []];
        foreach (['imei' => 'imei_equipo', 'mac' => 'mac_wifi'] as $campo => $columna) {
            $valores = $filas->pluck($campo)->map(fn($v) => self::soloDatos($v))->filter()->unique();
            if ($valores->isEmpty()) continue;

            ActaEntregaTelefono::whereIn(DB::raw(self::sqlSoloDatos($columna)), $valores)
                ->orderBy('id')->get()
                ->each(function ($a) use (&$previas, $campo, $columna) {
                    $previas[$campo][self::soloDatos($a->$columna)] = $a;
                });
        }
        return $previas;
    }

    /** Equipos del inventario que calzan por IMEI o MAC, para dejar el acta enlazada. */
    private function equiposPorDato(Collection $filas): array
    {
        $porDato = ['imei' => [], 'mac' => []];
        foreach (['imei' => 'imei', 'mac' => 'mac_wifi'] as $campo => $columna) {
            $valores = $filas->pluck($campo)->map(fn($v) => self::soloDatos($v))->filter()->unique();
            if ($valores->isEmpty()) continue;

            Equipo::whereIn(DB::raw(self::sqlSoloDatos($columna)), $valores)->orderBy('id')->get()
                ->each(function ($e) use (&$porDato, $campo, $columna) {
                    $porDato[$campo][self::soloDatos($e->$columna)] = $e;
                });
        }
        return $porDato;
    }

    /** IMEI o MAC sin separadores y en minúsculas, para comparar. */
    private static function soloDatos(?string $v): string
    {
        return strtolower(str_replace([' ', '-', ':', '.'], '', (string) $v));
    }

    /** Lo mismo que soloDatos(), en SQL. $columna es siempre una constante de esta clase. */
    private static function sqlSoloDatos(string $columna): string
    {
        return "LOWER(REPLACE(REPLACE(REPLACE(REPLACE({$columna}, ' ', ''), '-', ''), ':', ''), '.', ''))";
    }
}
