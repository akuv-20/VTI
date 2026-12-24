<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * El listado de Inventario TI → Equipos: filtros, orden y conteos.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  Lo usan la tabla y el Excel, para que se exporte justo lo que se ve.
 *
 *  Los filtros por columna (FACETAS) admiten varios valores: dentro de uno se
 *  suman («Dell» o «HP») y entre distintos se cruzan (Dell y Windows 10). El
 *  número junto a cada opción cuenta con todos los demás filtros puestos, así
 *  que dice cuántos equipos quedarían al marcarla.
 *
 *  Todo ocurre en PHP sobre el inventario ya cacheado: son cientos de equipos.
 * ─────────────────────────────────────────────────────────────────────────────
 */
class ListadoEquipos
{
    /** Valor en la URL de «no tiene» (sin marca, sin ubicación…). */
    public const VACIO = '-';

    public const POR_PAGINA = [25, 50, 100, 200];

    /** Filtros por columna: parámetro => [etiqueta, icono]. */
    public const FACETAS = [
        'tipo'           => ['Tipo',              'bi-laptop'],
        'marca'          => ['Marca',             'bi-tag'],
        'modelo'         => ['Modelo',            'bi-pc-display'],
        'so'             => ['Sistema operativo', 'bi-windows'],
        'ubicacion'      => ['Ubicación',         'bi-geo-alt'],
        'antivirus'      => ['Antivirus',         'bi-shield-check'],
        'forti'          => ['FortiClient',       'bi-shield-lock'],
        'logon_ad'       => ['Logon AD',          'bi-person-badge'],
        'logon_glpi'     => ['Logon GLPI',        'bi-hdd-network'],
        'version_agente' => ['Versión del agente', 'bi-cpu'],
        'glpi'           => ['GLPI',              'bi-database'],
    ];

    /** Opciones con nombre propio, en el orden en que se ofrecen. */
    private const OPCIONES = [
        'antivirus' => [
            'protegido' => 'Protegido', 'inactivo' => 'Instalado pero inactivo', 'sin' => 'Sin antivirus',
            'exceptuado' => 'Exceptuado', 'sin_datos' => 'Sin datos (sin agente)',
        ],
        'forti' => [
            'ultima' => 'Al día', 'desactualizada' => 'Desactualizado', 'obsoleta' => 'Obsoleto', 'sin' => 'Sin FortiClient',
        ],
        'logon_ad' => [
            '0-14' => 'Hace 14 días o menos', '15-29' => '15 a 29 días', '30-89' => '30 a 89 días', '90' => '90 días o más',
            'nunca' => 'Nunca inició sesión', 'deshabilitado' => 'Deshabilitado en el AD', 'no_esta' => 'No está en el AD',
            'sin_dominio' => 'Sin dominio con AD', 'sin_respuesta' => 'El AD no respondió',
        ],
        'logon_glpi' => [
            '0-14' => 'Hace 14 días o menos', '15-29' => '15 a 29 días', '30-89' => '30 a 89 días', '90' => '90 días o más',
            'sin_agente' => 'Sin agente',
        ],
    ];

    /** Columnas por las que se puede ordenar: parámetro => nombre para el texto. */
    public const ORDENES = [
        'nombre' => 'Nombre', 'dominio' => 'Dominio', 'usuario' => 'Usuario asignado', 'alternativo' => 'Usuario alternativo',
        'modelo' => 'Marca / Modelo', 'serie' => 'N° Serie', 'so' => 'Sistema Operativo', 'ubicacion' => 'Ubicación',
        'antivirus' => 'Antivirus', 'forti' => 'FortiClient', 'logon_ad' => 'Logon AD', 'logon_glpi' => 'Logon GLPI',
    ];

    /** Atajos que llegan desde el panel: parámetro => [texto del chip, icono]. */
    private const ATAJOS = [
        'sin_agente'      => ['Sin agente',            'bi-plugin'],
        'agente_inactivo' => ['Agente inactivo +%dd',  'bi-wifi-off'],
        'duplicados'      => ['Duplicados por serial', 'bi-copy'],
    ];

    public readonly string $q;
    public readonly string $filtro;
    public readonly string $orden;
    public readonly string $dir;
    public readonly int $por;

    /** «Producto|versión» o «sin»: llega del panel de FortiClient. */
    public readonly ?string $fortiExacto;

    /** @var array<string,string[]> facetas con algo elegido */
    private array $elegidas = [];

    /** @var string[] */
    private array $atajos = [];

    /** Equipos del dominio y la búsqueda que pasan los atajos del panel. */
    private Collection $base;

    /** @var array<int,string[]> posición en $base => facetas que ese equipo no cumple */
    private array $falla = [];

    /**
     * @param Collection            $equipos    los del dominio elegido
     * @param array<string,?array>  $logonAd    [fuente-id => logon del AD]
     * @param string[]              $adCaidos   claves de dominio cuyo AD no respondió
     * @param array<string,string>  $fortiMax   última versión de cada producto en el parque
     * @param string[]              $indicadores claves válidas de los indicadores
     */
    public function __construct(
        Request $request, Collection $equipos, array $logonAd, array $adCaidos, array $fortiMax,
        array $indicadores, private readonly string $dominio, private readonly int $diasAgente,
    ) {
        $texto = fn(string $k) => is_scalar($v = $request->input($k, '')) ? trim((string) $v) : '';

        $this->q      = $texto('q');
        $this->filtro = in_array($texto('filtro'), $indicadores, true) ? $texto('filtro') : 'todos';
        $this->orden  = isset(self::ORDENES[$texto('orden')]) ? $texto('orden') : 'nombre';
        $this->dir    = $texto('dir') === 'desc' ? 'desc' : 'asc';
        $this->por    = in_array((int) $texto('por'), self::POR_PAGINA, true) ? (int) $texto('por') : self::POR_PAGINA[0];
        $this->fortiExacto = $texto('forticlient') ?: null;

        foreach (array_keys(self::ATAJOS) as $k) {
            if ($request->boolean($k)) $this->atajos[] = $k;
        }
        foreach (array_keys(self::FACETAS) as $k) {
            // Desde el panel llega un solo valor (so=…); desde los filtros, una lista (so[]=…).
            $v = array_filter(Arr::wrap($request->input($k)), fn($x) => is_scalar($x) && trim((string) $x) !== '');
            if ($v) $this->elegidas[$k] = array_values(array_unique(array_map(fn($x) => trim((string) $x), $v)));
        }

        foreach ($equipos as $e) $this->completar($e, $logonAd, $adCaidos, $fortiMax);

        // Los duplicados se buscan en todo el dominio, no en lo ya filtrado:
        // si no, un par con uno de cada marca dejaría de ser un par.
        $duplicados = in_array('duplicados', $this->atajos, true) ? InventarioUnificado::serialesDuplicados($equipos) : [];

        $this->base = InventarioUnificado::buscar($equipos, $this->q)
            ->filter(fn($e) => $this->pasaAtajos($e, $duplicados))->values();

        foreach ($this->base as $i => $e) {
            $this->falla[$i] = [];
            foreach ($this->elegidas as $k => $valores) {
                if (!in_array($e->facetas[$k], $valores, true)) $this->falla[$i][] = $k;
            }
        }
    }

    /* ── Datos derivados de cada equipo ──────────────────────────────────── */

    /** Deja en la fila lo que la tabla, los filtros y el Excel calculan igual. */
    private function completar(object $e, array $logonAd, array $adCaidos, array $fortiMax): void
    {
        $dias = fn($fecha) => $fecha ? max(0, (int) floor($fecha->diffInDays(now()))) : null;

        $e->ultimo_glpi = InventarioUnificado::fecha($e->last_contact);
        $e->dias_glpi   = $dias($e->ultimo_glpi);

        $ad = $logonAd["{$e->fuente}-{$e->id}"] ?? null;
        $e->ultimo_ad = $ad['ultimo_login'] ?? null;
        $e->dias_ad   = $dias($e->ultimo_ad);
        $e->estado_ad = match (true) {
            $e->dominio === null                       => 'sin_dominio',
            in_array($e->dominio, $adCaidos, true)     => 'sin_respuesta',
            $ad === null                               => 'no_esta',
            $ad['deshabilitada']                       => 'deshabilitado',
            $e->ultimo_ad === null                     => 'nunca',
            default                                    => self::tramo($e->dias_ad),
        };

        // FortiClient: la versión más alta de las instaladas.
        $e->forti = collect($e->forti_lista)
            ->map(fn($p) => array_pad(explode('|', $p, 2), 2, ''))
            ->sort(fn($a, $b) => version_compare($b[1], $a[1]))->values()->all();
        $e->estado_forti = $e->forti ? InventarioGlpi::estadoForti($e->forti[0][0], $e->forti[0][1], $fortiMax) : 'sin';

        $e->estado_av = match (true) {
            $e->av_activo === 1 || $e->av_software => 'protegido',
            $e->av_version !== null                => 'inactivo',
            $e->exceptuado                         => 'exceptuado',
            $e->sin_antivirus                      => 'sin',
            // Una ficha sin agente: no se sabe, y no se da por desprotegida.
            default                                => 'sin_datos',
        };

        $texto = fn(?string $v) => trim((string) $v) !== '' ? trim((string) $v) : self::VACIO;
        $e->facetas = [
            'tipo'           => $texto($e->tipo),
            'marca'          => $texto($e->marca),
            'modelo'         => $texto($e->modelo),
            'so'             => $texto($e->sistema_operativo),
            'ubicacion'      => $texto($e->ubicacion),
            'antivirus'      => $e->estado_av,
            'forti'          => $e->estado_forti,
            'logon_ad'       => $e->estado_ad,
            'logon_glpi'     => $e->ultimo_glpi ? self::tramo($e->dias_glpi) : 'sin_agente',
            'version_agente' => $texto($e->agente_version),
            'glpi'           => $e->fuente,
        ];
    }

    private static function tramo(int $dias): string
    {
        return match (true) {
            $dias >= 90 => '90',
            $dias >= 30 => '30-89',
            $dias >= 15 => '15-29',
            default     => '0-14',
        };
    }

    private function pasaAtajos(object $e, array $duplicados): bool
    {
        if ($this->fortiExacto !== null) {
            $ok = $this->fortiExacto === 'sin' ? !$e->forti_lista : in_array($this->fortiExacto, $e->forti_lista, true);
            if (!$ok) return false;
        }
        foreach ($this->atajos as $k) {
            $ok = match ($k) {
                'sin_agente'      => !$e->tiene_agente,
                'agente_inactivo' => $e->last_contact && $e->last_contact < now()->subDays($this->diasAgente)->toDateTimeString(),
                'duplicados'      => isset($duplicados[strtoupper(trim($e->numero_serie))]),
            };
            if (!$ok) return false;
        }
        return true;
    }

    /* ── Resultado ───────────────────────────────────────────────────────── */

    /** Los equipos que pasan todos los filtros, ya ordenados. */
    public function filas(): Collection
    {
        return $this->ordenar(InventarioUnificado::indicador($this->conFacetas(), $this->filtro)->values());
    }

    private function conFacetas(): Collection
    {
        return $this->base->filter(fn($e, $i) => !$this->falla[$i]);
    }

    /** Cuántos equipos quedarían con cada indicador, con los demás filtros puestos. */
    public function conteos(array $indicadores): array
    {
        $filas = $this->conFacetas();

        return collect($indicadores)
            ->mapWithKeys(fn($k) => [$k => InventarioUnificado::indicador($filas, $k)->count()])->all();
    }

    /**
     * Filtros por columna listos para dibujar.
     *
     * @return array<string,array{etiqueta:string,icono:string,elegidos:int,opciones:array<int,array{valor:string,texto:string,n:int,on:bool}>}>
     */
    public function facetas(): array
    {
        $conIndicador = InventarioUnificado::indicador($this->base, $this->filtro);

        $r = [];
        foreach (self::FACETAS as $k => [$etiqueta, $icono]) {
            $n = [];
            foreach ($conIndicador as $i => $e) {
                if ($this->falla[$i] === [] || $this->falla[$i] === [$k]) {
                    $n[$e->facetas[$k]] = ($n[$e->facetas[$k]] ?? 0) + 1;
                }
            }
            $elegidos = $this->elegidas[$k] ?? [];
            // Lo elegido se sigue mostrando aunque los otros filtros lo dejen en cero.
            foreach ($elegidos as $v) $n[$v] ??= 0;

            $opciones = [];
            foreach ($n as $valor => $total) {
                $valor = (string) $valor;   // '90' como clave de arreglo vuelve como entero
                $opciones[] = ['valor' => $valor, 'texto' => $this->textoDe($k, $valor), 'n' => $total, 'on' => in_array($valor, $elegidos, true)];
            }

            $fijas = array_flip(array_map('strval', array_keys(self::OPCIONES[$k] ?? [])));
            usort($opciones, fn($a, $b) => match (true) {
                (bool) $fijas                                                 => ($fijas[$a['valor']] ?? 99) <=> ($fijas[$b['valor']] ?? 99),
                ($a['valor'] === self::VACIO) !== ($b['valor'] === self::VACIO) => ($a['valor'] === self::VACIO) <=> ($b['valor'] === self::VACIO),
                $k === 'version_agente'                                       => version_compare($b['valor'], $a['valor']),
                default                                                       => strnatcasecmp(Str::ascii($a['texto']), Str::ascii($b['texto'])),
            });

            $r[$k] = ['etiqueta' => $etiqueta, 'icono' => $icono, 'elegidos' => count($elegidos), 'opciones' => $opciones];
        }

        // Con un solo GLPI ya no hay qué elegir (al terminar la migración).
        if (count($r['glpi']['opciones']) < 2 && !$r['glpi']['elegidos']) unset($r['glpi']);

        return $r;
    }

    public function textoDe(string $faceta, string $valor): string
    {
        if (isset(self::OPCIONES[$faceta])) return self::OPCIONES[$faceta][$valor] ?? $valor;
        if ($faceta === 'glpi') return config("inventario.glpis.{$valor}.label") ?? $valor;

        return $valor === self::VACIO ? '(sin dato)' : $valor;
    }

    /* ── Orden ───────────────────────────────────────────────────────────── */

    private function ordenar(Collection $filas): Collection
    {
        $clave = match ($this->orden) {
            'dominio'     => fn($e) => $e->dominio_nombre,
            'usuario'     => fn($e) => $e->nombre_usuario,
            'alternativo' => fn($e) => $e->usuario_alternativo,
            'modelo'      => fn($e) => trim("{$e->marca} {$e->modelo}"),
            'serie'       => fn($e) => $e->numero_serie,
            'so'          => fn($e) => $e->sistema_operativo,
            'ubicacion'   => fn($e) => $e->ubicacion,
            'antivirus'   => fn($e) => array_search($e->estado_av, ['sin', 'inactivo', 'exceptuado', 'sin_datos', 'protegido'], true) . ' ' . $e->av_version,
            'forti'       => fn($e) => $e->forti[0][1] ?? null,
            'logon_ad'    => fn($e) => $e->ultimo_ad?->getTimestamp(),
            'logon_glpi'  => fn($e) => $e->ultimo_glpi?->getTimestamp(),
            default       => fn($e) => $e->nombre_equipo,
        };
        $comparar = match ($this->orden) {
            'forti'                  => fn($a, $b) => version_compare($a, $b),
            'logon_ad', 'logon_glpi' => fn($a, $b) => $a <=> $b,
            default                  => fn($a, $b) => strnatcasecmp($a, $b),
        };
        $signo = $this->dir === 'desc' ? -1 : 1;

        $claves = [];
        foreach ($filas as $i => $e) {
            $v = $clave($e);
            $claves[$i] = is_string($v) ? (trim($v) === '' ? null : Str::ascii(trim($v))) : $v;
        }

        // Los vacíos van siempre al final, se ordene hacia donde se ordene. A
        // igualdad queda el orden por nombre, que es el que trae el inventario.
        uksort($claves, function ($i, $j) use ($claves, $comparar, $signo) {
            [$a, $b] = [$claves[$i], $claves[$j]];
            if ($a === null || $b === null) return (($a === null) <=> ($b === null)) ?: $i <=> $j;

            return ($signo * $comparar($a, $b)) ?: $i <=> $j;
        });

        return collect(array_map(fn($i) => $filas[$i], array_keys($claves)));
    }

    /* ── URL ─────────────────────────────────────────────────────────────── */

    /**
     * Parámetros de la URL con los filtros de ahora, sin los que están por
     * defecto. Con $cambios se arma la de un enlace: null quita el parámetro.
     */
    public function parametros(array $cambios = []): array
    {
        $p = [
            'dominio'     => $this->dominio !== '' ? $this->dominio : 'todos',
            'q'           => $this->q,
            'filtro'      => $this->filtro === 'todos' ? null : $this->filtro,
            'forticlient' => $this->fortiExacto,
        ] + array_fill_keys($this->atajos, 1) + $this->elegidas;

        if ($this->orden !== 'nombre' || $this->dir !== 'asc') $p += ['orden' => $this->orden, 'dir' => $this->dir];
        if ($this->por !== self::POR_PAGINA[0]) $p['por'] = $this->por;

        return array_filter(array_replace($p, $cambios), fn($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** Parámetros para ordenar por una columna: si ya ordena por ella, la da vuelta. */
    public function parametrosOrden(string $columna): array
    {
        return $this->parametros(['orden' => $columna, 'dir' => $this->orden === $columna && $this->dir === 'asc' ? 'desc' : 'asc']);
    }

    /** Parámetros que no son filtros por columna: van ocultos en el formulario. */
    public function ocultos(): array
    {
        return array_diff_key($this->parametros(['q' => null, 'por' => null]), self::FACETAS);
    }

    /**
     * Los filtros puestos, uno por chip.
     *
     * @return array<int,array{texto:string,icono:string,sin:array}> «sin»: parámetros al quitarlo
     */
    public function chips(): array
    {
        $chips = [];
        if ($this->fortiExacto !== null) {
            $chips[] = ['texto' => $this->fortiExacto === 'sin' ? 'Sin FortiClient' : str_replace('|', ' ', $this->fortiExacto),
                        'icono' => 'bi-shield-lock', 'sin' => $this->parametros(['forticlient' => null])];
        }
        foreach ($this->atajos as $k) {
            $chips[] = ['texto' => sprintf(self::ATAJOS[$k][0], $this->diasAgente), 'icono' => self::ATAJOS[$k][1], 'sin' => $this->parametros([$k => null])];
        }
        foreach ($this->elegidas as $k => $valores) {
            foreach ($valores as $v) {
                $chips[] = [
                    'texto' => self::FACETAS[$k][0] . ': ' . $this->textoDe($k, $v),
                    'icono' => self::FACETAS[$k][1],
                    'sin'   => $this->parametros([$k => array_values(array_diff($valores, [$v]))]),
                ];
            }
        }
        return $chips;
    }

    public function hayFiltros(): bool
    {
        return $this->q !== '' || $this->filtro !== 'todos' || $this->chips() !== [];
    }
}
