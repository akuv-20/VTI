<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\MigracionGlpiEquipo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carga a Helpdesk los equipos que siguen solo en el GLPI en retiro, sin
 * esperar a que se les instale el agente (equipos sin red, de bodega, de
 * etiquetado). Provisorio, parte de Migración GLPI.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  Por qué no quedan duplicados: las reglas de importación de Helpdesk buscan
 *  el equipo por serial + UUID, después por serial y al final por nombre, y
 *  actualizan la ficha que encuentran. Por eso un serial o UUID de relleno
 *  («Default string»…) se carga VACÍO: con él, un agente podría actualizar la
 *  ficha de otro equipo.
 *
 *  Qué se carga: nombre, serial, UUID, marca, modelo, tipo, sistema operativo,
 *  usuario (si está en Helpdesk por su correo), ubicación, usuario alternativo
 *  y una nota con el origen. Software, discos y antivirus los trae el agente.
 *
 *  Todo se escribe por la API, con el token de quien carga. La ficha creada se
 *  guarda en `cargado_id` apenas GLPI responde: si se corta a medias, lo ya
 *  cargado no se repite.
 * ─────────────────────────────────────────────────────────────────────────────
 */
class CargaHelpdesk
{
    /** Equipos que se pueden marcar de una vez. */
    public const MAXIMO = 50;

    /**
     * La pantalla los manda en tandas: cada equipo tarda 1 o 2 segundos en
     * GLPI y nginx corta a los 60 (504). Si GLPI está lento, la tanda termina
     * antes y lo que faltó va en la siguiente.
     */
    public const TANDA    = 5;
    private const SEGUNDOS = 20;

    private const CLAVE_UBICACIONES = 'migracion_carga_ubicaciones';

    /** Catálogos: campo => [tabla, tipo en la API]. El sistema no es campo del equipo: va aparte. */
    private const CATALOGOS = [
        'manufacturers_id'  => ['glpi_manufacturers',  'Manufacturer'],
        'computermodels_id' => ['glpi_computermodels', 'ComputerModel'],
        'computertypes_id'  => ['glpi_computertypes',  'ComputerType'],
        'operatingsystems_id' => ['glpi_operatingsystems', 'OperatingSystem'],
    ];

    /** @var array<string, array<string,int>> tabla => [nombre normalizado => id en Helpdesk] */
    private array $catalogos = [];

    public function __construct(private MigracionGlpi $mig, private AsignacionEquipos $asignacion) {}

    /** Los que se pueden cargar: vivos en el viejo y sin ficha en Helpdesk. */
    public function candidatos(): Collection
    {
        return $this->mig->equipos()
            ->filter(fn($e) => !$e->helpdesk_id && !$e->origen_eliminado_at)
            ->values();
    }

    /* ── Qué se cargaría ─────────────────────────────────────────────────── */

    /**
     * Prepara cada equipo con lo que tiene hoy en el GLPI viejo, ya traducido
     * a Helpdesk. No escribe nada: es lo que muestra la pantalla y lo mismo
     * que después se carga.
     *
     * @return Collection<int, object> id de la fila => {equipo, input, so, faltan, usuario, ubicacion…, avisos}
     */
    public function preparar(Collection $equipos): Collection
    {
        $viejo    = DB::connection($this->mig->origen()->conexion());
        $helpdesk = DB::connection($this->mig->destino()->conexion());
        $ids      = $equipos->pluck('origen_id');

        $datos = $viejo->table('glpi_computers as c')
            ->leftJoin('glpi_manufacturers as ma', 'ma.id', '=', 'c.manufacturers_id')
            ->leftJoin('glpi_computermodels as mo', 'mo.id', '=', 'c.computermodels_id')
            ->leftJoin('glpi_computertypes as ti', 'ti.id', '=', 'c.computertypes_id')
            ->leftJoin('glpi_locations as lo', 'lo.id', '=', 'c.locations_id')
            ->whereIn('c.id', $ids)->where('c.is_deleted', 0)
            ->get(['c.id', 'c.name', 'c.serial', 'c.otherserial', 'c.uuid', 'c.contact', 'c.users_id', 'c.comment',
                   'ma.name as marca', 'mo.name as modelo', 'ti.name as tipo', 'lo.completename as ubicacion'])
            ->keyBy('id');

        $correos = $viejo->table('glpi_useremails')->whereIn('users_id', $datos->pluck('users_id')->filter()->unique())
            ->get(['users_id', 'email'])->groupBy('users_id')
            ->map(fn($g) => $g->map(fn($m) => strtolower(trim($m->email)))->all());
        $usuarios = $this->asignacion->usuariosGlpi()['ids'];

        // Nombres de Helpdesk, para avisar de los que parecen reemplazados.
        $porBase = $helpdesk->table('glpi_computers')->where('is_deleted', 0)->where('is_template', 0)
            ->pluck('name')->groupBy(fn($n) => self::nombreBase($n));
        $repetidos = $equipos->countBy(fn($e) => Str::upper(trim($e->nombre)));

        $ubicaciones = $this->ubicaciones();

        return $equipos->filter(fn($e) => isset($datos[$e->origen_id]))->keyBy('id')->map(function ($e) use (
            $datos, $correos, $usuarios, $porBase, $repetidos, $ubicaciones
        ) {
            $c      = $datos[$e->origen_id];
            $serial = InventarioUnificado::claveSerial($c->serial) !== '' ? trim($c->serial) : '';
            $uuid   = InventarioUnificado::claveUuid($c->uuid) !== '' ? trim($c->uuid) : '';
            $avisos = [];

            $parecidos = $porBase->get(self::nombreBase($c->name));
            if ($parecidos) {
                $iguales = $parecidos->contains(fn($n) => Str::upper(trim($n)) === Str::upper(trim($c->name)));
                $avisos[] = $iguales
                    ? 'En Helpdesk ya hay otro equipo con ese nombre'
                    : 'Nombre parecido en Helpdesk: ' . $parecidos->unique()->implode(', ') . ' (¿reemplazado?)';
            }
            if (($repetidos[Str::upper(trim($e->nombre))] ?? 0) > 1) $avisos[] = 'Nombre repetido en el GLPI viejo';

            $usuarioId = collect($correos[$c->users_id] ?? [])->map(fn($m) => $usuarios[$m] ?? null)->first(fn($x) => $x);
            $ubicacion = $ubicaciones[$c->ubicacion ?? ''] ?? null;

            // Marca, modelo, tipo y sistema: los que no estén en Helpdesk se crean al cargar.
            $catalogos = $faltan = [];
            foreach (['manufacturers_id' => $c->marca, 'computermodels_id' => $c->modelo, 'computertypes_id' => $c->tipo, 'operatingsystems_id' => $e->so] as $campo => $nombre) {
                if (InventarioUnificado::claveSerial($nombre) === '') continue;   // vacío o de relleno
                $id = $this->catalogo(self::CATALOGOS[$campo][0])[self::norm($nombre)] ?? null;
                if ($id) $catalogos[$campo] = $id;
                else     $faltan[$campo] = trim($nombre);
            }

            $so = $catalogos['operatingsystems_id'] ?? null;
            unset($catalogos['operatingsystems_id']);

            return (object) [
                'equipo'    => $e,
                'marca'     => collect([$c->marca, $c->modelo])->filter(fn($x) => InventarioUnificado::claveSerial($x) !== '')->implode(' '),
                'serial'    => $serial,
                'relleno'   => $serial === '' && trim((string) $c->serial) !== '' ? trim($c->serial) : null,
                'ubicacion' => $c->ubicacion,
                'usuario'   => $usuarioId,
                'avisos'    => $avisos,
                'so'        => $so,
                'faltan'    => $faltan,
                'input'     => $catalogos + array_filter([
                    'name'         => $c->name,
                    'entities_id'  => 0,
                    'serial'       => $serial,
                    'otherserial'  => trim((string) $c->otherserial),
                    'uuid'         => $uuid,
                    'contact'      => trim((string) $c->contact),
                    'users_id'     => $usuarioId,
                    'locations_id' => $ubicacion,
                    'comment'      => $this->nota($e, $c),
                ], fn($v) => $v !== null && $v !== ''),
            ];
        });
    }

    /** La marca del origen permite reconocer la ficha aunque se pierda la respuesta de GLPI. */
    private function marca(int $origenId): string
    {
        return '[' . $this->mig->origen()->host() . " #{$origenId}]";
    }

    private function nota(MigracionGlpiEquipo $e, object $c): string
    {
        return implode("\n", array_filter([
            trim((string) $c->comment),
            'Cargado desde VTI ' . $this->marca($e->origen_id) . ' el ' . now()->format('d/m/Y') . ', sin agente.',
            'Último reporte allá: ' . ($e->ultimo_reporte_origen?->format('d/m/Y') ?? 'sin agente') . '.',
            $e->usuario_origen ? "Usuario allá: {$e->usuario_origen}." : null,
            $c->ubicacion ? "Ubicación allá: {$c->ubicacion}." : null,
        ]));
    }

    /** VLP082-2308, VLP082n y VLP082 → VLP082 (el sufijo es la fecha de compra o «nuevo»). */
    public static function nombreBase(string $nombre): string
    {
        return preg_replace(['/-\d{4,6}$/', '/(?<=\d)N+$/'], '', Str::upper(trim($nombre)));
    }

    /* ── Ubicaciones ─────────────────────────────────────────────────────── */

    /** Ubicaciones de Helpdesk: id => nombre completo. */
    public function ubicacionesHelpdesk(): Collection
    {
        return DB::connection($this->mig->destino()->conexion())->table('glpi_locations')
            ->orderBy('completename')->pluck('completename', 'id');
    }

    /**
     * Ubicación del GLPI viejo => id en Helpdesk, o null si no tiene. Vale lo
     * que se eligió en la pantalla; si no, la única del mismo nombre
     * («Zona Centro > Planta Rapel» → «Chile > Plantas > Planta Rapel»).
     *
     * @param  Collection|null $nombres ubicaciones viejas; sin ella, las de los equipos por cargar
     * @return array<string, int|null>
     */
    public function ubicaciones(?Collection $nombres = null): array
    {
        $destino  = $this->ubicacionesHelpdesk();
        $elegidas = json_decode((string) Configuracion::get(self::CLAVE_UBICACIONES), true) ?: [];
        $hoja     = fn($n) => self::norm(Str::afterLast($n, '>'));
        $porHoja  = $destino->keys()->groupBy(fn($id) => $hoja($destino[$id]));

        $out = [];
        foreach (($nombres ?? $this->candidatos()->pluck('ubicacion'))->filter()->unique()->sort() as $u) {
            $iguales = $porHoja->get($hoja($u));
            // Un «sin ubicación» guardado no cuenta: después pudo crearse la que faltaba.
            $id = !empty($elegidas[$u])
                ? (int) $elegidas[$u]
                : ($iguales && $iguales->count() === 1 ? (int) $iguales[0] : 0);
            $out[$u] = $id && isset($destino[$id]) ? $id : null;
        }

        return $out;
    }

    /**
     * Guarda lo elegido en pantalla.
     *
     * @param array<string,int> $porHash md5(ubicación vieja) => id en Helpdesk (0 = sin ubicación)
     * @param string[]          $nombres las ubicaciones viejas que se mostraban
     */
    public function guardarElegidas(array $porHash, array $nombres): void
    {
        $elegidas = [];
        foreach ($nombres as $u) {
            if (isset($porHash[md5($u)])) $elegidas[$u] = (int) $porHash[md5($u)];
        }
        if (!$elegidas) return;

        $antes = json_decode((string) Configuracion::get(self::CLAVE_UBICACIONES), true) ?: [];
        Configuracion::set(self::CLAVE_UBICACIONES, json_encode($elegidas + $antes, JSON_UNESCAPED_UNICODE));
    }

    /* ── Cargar ──────────────────────────────────────────────────────────── */

    /**
     * Crea en Helpdesk una tanda de equipos, uno a uno. Un rechazo de GLPI a
     * un equipo no detiene a los demás; un token malo, la falta de permiso o
     * una caída de conexión sí, y van en `corte`: lo cargado antes queda
     * anotado. Los que no alcanzó a ver no salen en `ok` ni en `errores`.
     *
     * @return array{ok: int[], errores: array<int,string>, sinCatalogo: string[], corte: ?\Throwable} por id de la fila
     */
    public function cargar(GlpiApi $api, Collection $equipos, string $por): array
    {
        $ok = $errores = $sinCatalogo = [];
        $corte  = null;
        $hasta  = microtime(true) + self::SEGUNDOS;
        $planes = $this->preparar($equipos->take(self::TANDA));

        // Fichas de una carga anterior cuya respuesta no llegó.
        $yaCreadas = DB::connection($this->mig->destino()->conexion())->table('glpi_computers')
            ->where('is_deleted', 0)->where('comment', 'like', '%[' . $this->mig->origen()->host() . ' #%')
            ->pluck('comment', 'id');

        try {
            $api->lote(function (GlpiApi $api) use ($planes, $yaCreadas, $por, $hasta, &$ok, &$errores, &$sinCatalogo) {
                foreach ($planes as $p) {
                    if (microtime(true) > $hasta) break;
                    $e  = $p->equipo;
                    $so = $p->so;
                    try {
                        $id = $yaCreadas->search(fn($nota) => str_contains($nota, $this->marca($e->origen_id)))
                           ?: null;
                        $nuevo = !$id;
                        if ($nuevo) {
                            $creados = $this->crearFaltantes($api, $p->faltan, $sinCatalogo);
                            $so ??= $creados['operatingsystems_id'] ?? null;
                            unset($creados['operatingsystems_id']);
                            $id = $api->crear('Computer', $p->input + $creados);
                        }
                    } catch (GlpiApiException $ex) {
                        if ($ex->esTokenInvalido() || $ex->esAppTokenMalo() || $ex->esFaltaDePermiso()) throw $ex;
                        report($ex);
                        $errores[$e->id] = Str::after($ex->getMessage(), '»: ');
                        continue;
                    }

                    // Por consulta: el modelo trae `estado`, que no es columna. El
                    // helpdesk_id lo saca de la lista ya, sin esperar a sincronizar.
                    MigracionGlpiEquipo::whereKey($e->id)->update([
                        'helpdesk_id' => $id, 'helpdesk_sin_agente' => true,
                        'cargado_id' => $id, 'cargado_at' => now(), 'cargado_por' => $por,
                    ]);
                    $ok[] = $e->id;

                    if ($so && $nuevo) {
                        try {
                            $api->crear('Item_OperatingSystem', ['itemtype' => 'Computer', 'items_id' => $id, 'operatingsystems_id' => $so]);
                        } catch (GlpiApiException $ex) {
                            report($ex);   // la ficha ya está: el sistema lo pondrá el agente
                        }
                    }
                }
            });
        } catch (\Throwable $ex) {
            report($ex);
            $corte = $ex;
        }

        if ($ok) {
            Cache::forget('asignacion_glpi_usuarios');   // cuántos equipos tiene cada usuario
            $this->mig->caducar();
        }

        return ['ok' => $ok, 'errores' => $errores, 'sinCatalogo' => array_values(array_unique($sinCatalogo)), 'corte' => $corte];
    }

    /** Crea la marca, el modelo, el tipo o el sistema que falta; si GLPI no deja, el equipo va sin ese dato. */
    private function crearFaltantes(GlpiApi $api, array $faltan, array &$sinCatalogo): array
    {
        $ids = [];
        foreach ($faltan as $campo => $nombre) {
            [$tabla, $tipo] = self::CATALOGOS[$campo];
            $clave = self::norm($nombre);
            if (!array_key_exists($clave, $this->catalogo($tabla))) {
                try {
                    $this->catalogos[$tabla][$clave] = $api->crear($tipo, ['name' => $nombre]);
                } catch (GlpiApiException $ex) {
                    if ($ex->esTokenInvalido() || $ex->esAppTokenMalo()) throw $ex;
                    report($ex);
                    $this->catalogos[$tabla][$clave] = 0;   // no insistir con cada equipo
                }
            }
            if ($id = $this->catalogos[$tabla][$clave]) $ids[$campo] = $id;
            else $sinCatalogo[] = $nombre;
        }

        return $ids;
    }

    private function catalogo(string $tabla): array
    {
        return $this->catalogos[$tabla] ??= DB::connection($this->mig->destino()->conexion())->table($tabla)
            ->orderByDesc('id')->get(['id', 'name'])
            ->mapWithKeys(fn($x) => [self::norm($x->name) => (int) $x->id])->all();
    }

    private static function norm(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii((string) $s))));
    }
}
