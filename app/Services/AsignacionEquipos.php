<?php

namespace App\Services;

use App\Models\MigracionGlpiEquipo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Asignación rápida de usuarios de Entra ID a los equipos de Helpdesk.
 *
 * En Helpdesk se entra con la cuenta de Microsoft 365, así que el usuario de
 * GLPI de una persona es el que tiene su UPN como nombre (o su correo). Si
 * todavía no existe (nunca entró a GLPI), se crea con la API al asignarle el
 * primer equipo.
 *
 * Las sugerencias salen del «nombre de usuario alternativo» (glpi_computers.
 * contact), que el agente toma de la sesión de Windows (jperez, juan.perez,
 * VERFRUT\jperez…), y del usuario que tenía el equipo en el GLPI viejo.
 *
 * Todo se escribe por la API (GlpiApi), con el token de quien asigna: la
 * conexión glpi_unifrutti es de solo lectura.
 */
class AsignacionEquipos
{
    private const CACHE_DIRECTORIO = 'asignacion_entra_directorio_v2';
    private const CACHE_USUARIOS   = 'asignacion_glpi_usuarios';

    /** Logins de Windows que no dicen quién es la persona. */
    private const GENERICOS = [
        'administrador', 'administrator', 'admin', 'usuario', 'user', 'soporte', 'ti', 'it', 'invitado', 'guest',
        'test', 'prueba', 'local', 'upadmin', 'adminlocal', 'soporteti', 'etiquetas', 'etiqueta', 'bodega', 'operador', 'packing', 'balanza', 'romana',
        'calidad', 'produccion', 'recepcion', 'despacho', 'sistema', 'system', 'defaultuser0', 'pc', 'equipo',
    ];

    /** El directorio ya leído en esta petición (la caché lo deserializa entero en cada lectura). */
    private ?Collection $directorio = null;

    public function fuente(): FuenteGlpi { return FuenteGlpi::principal(); }

    /* ── Entra ID ────────────────────────────────────────────────────────── */

    /**
     * Personas de Entra ID que pueden tener un equipo: cuentas habilitadas,
     * miembros (no invitados #EXT#). Se apoya en la caché de GraphClient y
     * guarda aparte lo ya normalizado para comparar.
     */
    public function directorio(): Collection
    {
        return $this->directorio ??= collect(Cache::remember(self::CACHE_DIRECTORIO, 3600, function () {
            return app(GraphClient::class)->fichas()
                ->filter(fn($u) => ($u['accountEnabled'] ?? false)
                    && ($u['userType'] ?? 'Member') === 'Member'
                    && !str_contains((string) ($u['userPrincipalName'] ?? ''), '#EXT#'))
                ->map(function ($u) {
                    $upn  = strtolower((string) $u['userPrincipalName']);
                    $mail = strtolower((string) ($u['mail'] ?? ''));
                    return [
                        'id'      => $u['id'],
                        'nombre'  => $u['displayName'] ?: $upn,
                        'nombres' => (string) ($u['givenName'] ?? ''),
                        'apellidos' => (string) ($u['surname'] ?? ''),
                        'upn'     => $upn,
                        'mail'    => $mail,
                        'depto'   => $u['department'] ?? null,
                        'cargo'   => $u['jobTitle'] ?? null,
                        // Para comparar:
                        'l_upn'   => self::norm(Str::before($upn, '@')),
                        'l_mail'  => $mail ? self::norm(Str::before($mail, '@')) : '',
                        'n_nom'   => self::palabras((string) ($u['givenName'] ?? '')),
                        'n_ape'   => self::palabras((string) ($u['surname'] ?? '')),
                        'n_todo'  => self::palabras((string) $u['displayName']),
                        // Cuentas del dominio técnico de Microsoft: suelen duplicar a la real.
                        'tecnica' => str_ends_with($upn, '.onmicrosoft.com'),
                    ];
                })
                ->values()
                ->all();
        }));
    }

    /** Busca en el directorio por nombre, correo, departamento o cargo. */
    public function buscar(string $q, int $max = 15): Collection
    {
        $q = self::norm($q, puntos: true);
        if (mb_strlen($q) < 2) return collect();

        $partes = array_filter(explode(' ', $q));

        return $this->directorio()->filter(function ($u) use ($partes) {
            $heno = self::norm("{$u['nombre']} {$u['upn']} {$u['mail']} {$u['depto']} {$u['cargo']}", puntos: true);
            foreach ($partes as $p) if (!str_contains($heno, $p)) return false;
            return true;
        })->take($max)->values()->map(fn($u) => $this->conGlpi($u));
    }

    public function usuario(string $entraId): ?array
    {
        $u = $this->directorio()->firstWhere('id', $entraId);

        return $u ? $this->conGlpi($u) : null;
    }

    /* ── Usuarios de GLPI ────────────────────────────────────────────────── */

    /**
     * Usuarios vivos de Helpdesk por nombre y por correo (en minúsculas) =>
     * id, y cuántos equipos tiene cada id. Cinco minutos de caché; asignar la
     * vacía.
     *
     * @return array{ids: array<string,int>, equipos: array<int,int>}
     */
    public function usuariosGlpi(): array
    {
        return Cache::remember(self::CACHE_USUARIOS, 300, function () {
            $db  = DB::connection($this->fuente()->conexion());
            $ids = [];
            foreach ($db->table('glpi_useremails as e')->join('glpi_users as u', 'u.id', '=', 'e.users_id')
                         ->where('u.is_deleted', 0)->get(['u.id', 'e.email']) as $r) {
                $ids[strtolower(trim($r->email))] ??= (int) $r->id;
            }
            // El nombre manda sobre el correo: es con lo que se entra.
            foreach ($db->table('glpi_users')->where('is_deleted', 0)->get(['id', 'name']) as $r) {
                $ids[strtolower(trim($r->name))] = (int) $r->id;
            }

            $equipos = $db->table('glpi_computers')->where('is_deleted', 0)->where('is_template', 0)
                ->where('users_id', '>', 0)->groupBy('users_id')
                ->selectRaw('users_id, COUNT(*) as n')->pluck('n', 'users_id')
                ->map(fn($n) => (int) $n)->all();

            return ['ids' => $ids, 'equipos' => $equipos];
        });
    }

    public function idGlpi(array $u): ?int
    {
        $ids = $this->usuariosGlpi()['ids'];

        return $ids[$u['upn']] ?? ($u['mail'] ? ($ids[$u['mail']] ?? null) : null);
    }

    /** El usuario de Entra con lo que GLPI sabe de él (para la vista y el JSON). */
    private function conGlpi(array $u): array
    {
        $id = $this->idGlpi($u);

        return [
            'id'       => $u['id'],
            'nombre'   => $u['nombre'],
            'upn'      => $u['upn'],
            'depto'    => $u['depto'],
            'cargo'    => $u['cargo'],
            'glpi_id'  => $id,
            'equipos'  => $id ? ($this->usuariosGlpi()['equipos'][$id] ?? 0) : 0,
        ];
    }

    /* ── Equipos ─────────────────────────────────────────────────────────── */

    /** Equipos de Helpdesk visibles para el usuario (según dominio). */
    public function equipos(): Collection
    {
        $clave = $this->fuente()->clave;

        return app(InventarioUnificado::class)->visibles()->where('fuente', $clave)->values();
    }

    /**
     * id en Helpdesk => ['usuario' => …, 'contact' => …] que tiene en el GLPI
     * viejo. La tabla de la migración solo dice qué registro viejo corresponde
     * a cada equipo: los datos se leen en vivo del GLPI viejo (la misma caché
     * de 5 minutos del inventario), porque esa tabla se refresca solo al abrir
     * Migración GLPI y un cambio hecho allá no se veía aquí. Lo guardado en la
     * tabla queda de respaldo para el registro que ya se mandó a la papelera
     * o si el GLPI viejo no responde.
     *
     * El `contact` sirve cuando el de Helpdesk viene vacío: el agente
     * inventarió sin nadie con la sesión de Windows abierta.
     *
     * @return array<int, array{usuario: ?string, contact: ?string}>
     */
    public function anteriores(): array
    {
        if (!Schema::hasTable('migracion_glpi_equipos')) return [];

        $enVivo = [];
        if ($origen = FuenteGlpi::enRetiro()) {
            $r = app(InventarioUnificado::class)->crudo($origen);
            if ($r['ok']) foreach ($r['filas'] as $f) $enVivo[$f['id']] = $f;
        }

        $anteriores = $deVivo = [];
        foreach (MigracionGlpiEquipo::whereNotNull('helpdesk_id')->get(['helpdesk_id', 'origen_id', 'usuario_origen', 'contact']) as $m) {
            $vivo = $enVivo[$m->origen_id] ?? null;
            // Un equipo puede tener varios registros viejos (uno ya en la
            // papelera): el vivo manda sobre lo guardado.
            if (!$vivo && isset($deVivo[$m->helpdesk_id])) continue;

            // En vivo manda aunque venga vacío: le quitaron el usuario allá.
            $datos = $vivo
                ? ['usuario' => $vivo['usuario'] ?: null, 'contact' => trim($vivo['contact']) ?: null]
                : ['usuario' => $m->usuario_origen, 'contact' => $m->contact];
            if ($vivo) $deVivo[$m->helpdesk_id] = true;

            if ($datos['usuario'] || $datos['contact']) $anteriores[$m->helpdesk_id] = $datos;
            elseif ($vivo) unset($anteriores[$m->helpdesk_id]);
        }

        return $anteriores;
    }

    /**
     * El login con que sugerir: el usuario alternativo de Helpdesk o, si
     * viene vacío, el del GLPI viejo. [texto, ¿es del viejo?].
     */
    public static function alternativo(object $equipo, ?array $anterior): array
    {
        $propio = trim((string) $equipo->usuario_alternativo);
        if ($propio !== '' || empty($anterior['contact'])) return [$propio, false];

        return [$anterior['contact'], true];
    }

    /* ── Sugerencias ─────────────────────────────────────────────────────── */

    /**
     * Hasta tres personas de Entra ID para un equipo, de la más probable a la
     * menos: [['usuario' => [...], 'puntaje' => 0-100, 'por' => texto], …].
     */
    public function sugerencias(object $equipo, ?array $datosAnteriores = null): array
    {
        [$alternativo, $delViejo] = self::alternativo($equipo, $datosAnteriores);
        $login = self::login($alternativo);
        $usuarioAnterior = $datosAnteriores['usuario'] ?? null;
        $anterior = $usuarioAnterior ? self::palabras($usuarioAnterior) : [];

        if ($login === '' && !$anterior) return [];

        $candidatos = [];
        foreach ($this->directorio() as $u) {
            [$p, $por] = $login !== '' ? self::puntajeLogin($login, $u) : [0, ''];
            if ($p && $delViejo) $por .= ' (alternativo del GLPI viejo)';

            if ($anterior) {
                $comunes = count(array_intersect($anterior, $u['n_todo']));
                $pa = match (true) {
                    $comunes >= 2 && $comunes === count($anterior) => 85,
                    $comunes >= 2                                  => 75,
                    default                                        => 0,
                };
                if ($pa > $p) [$p, $por] = [$pa, 'usuario en el GLPI viejo'];
                elseif ($pa && $p) $p = min(100, $p + 5);   // las dos pistas apuntan a la misma persona
            }

            if (!empty($u['tecnica'])) $p -= 10;
            if ($p >= 60) $candidatos[] = ['u' => $u, 'puntaje' => $p, 'por' => $por];
        }

        usort($candidatos, fn($a, $b) => $b['puntaje'] <=> $a['puntaje'] ?: strcmp($a['u']['nombre'], $b['u']['nombre']));

        return array_map(fn($c) => [
            'usuario' => $this->conGlpi($c['u']),
            'puntaje' => $c['puntaje'],
            'por'     => $c['por'],
        ], array_slice($candidatos, 0, 3));
    }

    /** [puntaje, motivo] de un login de Windows contra una persona. */
    private static function puntajeLogin(string $c, array $u): array
    {
        $plano = str_replace(['.', '_', '-'], '', $c);

        if ($c === $u['l_upn'] || ($u['l_mail'] !== '' && $c === $u['l_mail'])) {
            return [100, 'mismo usuario que su correo'];
        }

        $nom = $u['n_nom'][0] ?? '';
        $ape = $u['n_ape'][0] ?? '';
        if ($nom === '' || $ape === '') {
            return (strlen($c) >= 4 && str_starts_with($u['l_upn'], $c)) ? [65, 'parecido a su correo'] : [0, ''];
        }

        $ape2 = $u['n_ape'][1] ?? '';
        $formas = [
            95 => [$nom . $ape, $ape . $nom],
            90 => [$nom[0] . $ape, $nom[0] . $ape . ($ape2[0] ?? ''), $ape . $nom[0]],
        ];
        foreach ($formas as $p => $lista) {
            if (in_array($plano, $lista, true)) return [$p, $p === 95 ? 'nombre y apellido' : 'inicial y apellido'];
        }

        if (strlen($plano) >= 4 && (str_starts_with(str_replace('.', '', $u['l_upn']), $plano) || str_starts_with($plano, str_replace('.', '', $u['l_upn'])))) {
            return [75, 'parecido a su correo'];
        }
        if (strlen($ape) >= 4 && str_contains($plano, $ape) && str_starts_with($plano, $nom[0])) {
            return [70, 'contiene su apellido'];
        }

        return [0, ''];
    }

    /**
     * El login de Windows sin dominio (VERFRUT\jperez, jperez@verfrut.cl → jperez),
     * o '' si es genérico. El agente junta varias sesiones con «/»
     * (upadmin@EQUIPO/diego.cordova@UNIFRUTTI): vale la primera que sea de una persona.
     */
    public static function login(string $contact): string
    {
        foreach (preg_split('#[/,;]+#', $contact) as $parte) {
            $c = trim($parte);
            if (str_contains($c, '\\')) $c = Str::afterLast($c, '\\');
            if (str_contains($c, '@'))  $c = Str::before($c, '@');
            $c = self::norm($c, puntos: true);

            if ($c === '' || strlen($c) < 3 || ctype_digit($c) || in_array($c, self::GENERICOS, true)
                || preg_match('/^(proceso|usuario|user|admin|pc|equipo)\d+$/', $c)) {
                continue;
            }

            return $c;
        }

        return '';
    }

    /** Minúsculas, sin tildes ni símbolos; con $puntos conserva . _ - y espacios. */
    private static function norm(string $s, bool $puntos = false): string
    {
        $s = Str::lower(Str::ascii($s));

        return trim(preg_replace($puntos ? '/[^a-z0-9._\- ]/' : '/[^a-z0-9.]/', '', $s));
    }

    /** Palabras de un nombre (sin tildes, sin «de», «la»…). */
    private static function palabras(string $s): array
    {
        $p = preg_split('/\s+/', Str::lower(Str::ascii($s)), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(array_map(fn($x) => preg_replace('/[^a-z]/', '', $x), $p),
            fn($x) => strlen($x) > 2 && !in_array($x, ['del', 'las', 'los'], true)));
    }

    /* ── Asignar ─────────────────────────────────────────────────────────── */

    /**
     * Asigna el equipo de Helpdesk a la persona de Entra ID. Si no tiene
     * usuario en GLPI, se crea (nombre = UPN, que es con lo que entrará).
     *
     * @return array{glpi_id:int, creado:bool, usuario:array}
     */
    public function asignar(GlpiApi $api, int $computerId, string $entraId): array
    {
        $u = $this->directorio()->firstWhere('id', $entraId);
        if (!$u) throw new \InvalidArgumentException('Esa persona no está en Entra ID (o su cuenta está deshabilitada).');

        $equipo = $this->equipos()->firstWhere('id', $computerId);
        if (!$equipo) throw new \InvalidArgumentException('Ese equipo no está en Helpdesk o no lo puedes ver.');

        $glpiId = $this->idGlpi($u);
        $creado = false;

        $api->lote(function () use ($api, $u, $computerId, &$glpiId, &$creado) {
            if (!$glpiId) {
                $glpiId = $api->crear('User', array_filter([
                    'name'        => $u['upn'],
                    'firstname'   => $u['nombres'] ?: null,
                    'realname'    => $u['apellidos'] ?: null,
                    '_useremails' => [$u['mail'] ?: $u['upn']],
                ]));
                $creado = true;
            }
            $api->actualizar('Computer', $computerId, ['users_id' => $glpiId]);
        });

        Cache::forget(self::CACHE_USUARIOS);
        InventarioUnificado::olvidar($this->fuente());

        return ['glpi_id' => $glpiId, 'creado' => $creado, 'usuario' => $this->conGlpi($u)];
    }
}
