<?php

namespace App\Services;

use App\Models\ActaDevolucionTelefono;
use App\Models\ActaEntregaTelefono;
use App\Models\Equipo;
use App\Models\LineaUsuarioHistorial;
use App\Models\UsuarioTelefonico;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use LdapRecord\Models\ActiveDirectory\User as AdUser;

/**
 * La ficha 360° de una persona: lo que la plataforma sabe de ella (líneas,
 * equipos, actas) y lo que saben AD, Entra ID y GLPI.
 *
 * Lo local se arma en la petición de la página. Lo externo llega por bloques
 * diferidos (data-vti-carga), cada uno cacheado y dentro de try/catch, y el
 * fallo se cachea igual que el éxito para no reintentar en cada carga.
 *
 * La llave hacia afuera es el correo de la persona (Entra, GLPI) y su cuenta
 * de AD (sAMAccountName + conexión). Sin vínculo, la ficha ofrece candidatos
 * de AD buscados por nombre.
 */
class FichaPersona
{
    /** Conexión LdapRecord => [gate, ruta de la ficha de AD]. */
    public const AD = [
        'default'    => ['acceso_ad',  'admin.active_directory.edit'],
        'secondary'  => ['acceso_ad2', 'admin.active_directory2.edit'],
        'tertiary'   => ['acceso_ad3', 'admin.active_directory3.edit'],
        'quaternary' => ['acceso_ad4', 'admin.active_directory4.edit'],
    ];

    private const TTL       = 300;
    private const TTL_ERROR = 60;

    public function __construct(private UsuarioTelefonico $p) {}

    /* ── Lo local ────────────────────────────────────────────────────────── */

    public function local(): array
    {
        $p = $this->p;
        $lineas = $p->lineasTelefonicas()
            ->with(['emisor', 'empresa', 'aparato.marca', 'equipo.aparato.marca', 'ubicacion'])
            ->orderByRaw("estado = 'Activo' desc")->orderBy('linea')->get();
        $equipos = Equipo::with(['aparato.marca', 'lineaTelefonica', 'ubicacion'])->where('id_usuario', $p->id)->get();

        // Las actas no guardan a la persona, sino su nombre tal como estaba al
        // generarlas (se copia de la persona de la línea).
        $entregas     = ActaEntregaTelefono::where('nombre_receptor', $p->nombre)->latest('fecha_emision')->get();
        $devoluciones = ActaDevolucionTelefono::where('nombre_receptor', $p->nombre)->latest('fecha_emision')->get();
        $historial    = LineaUsuarioHistorial::with('lineaTelefonica')
            ->where(fn($q) => $q->where('id_usuario_anterior', $p->id)->orWhere('id_usuario_nuevo', $p->id))
            ->latest()->get();

        return compact('lineas', 'equipos', 'entregas', 'devoluciones', 'historial');
    }

    /** Eventos locales de la línea de tiempo. */
    public function eventosLocales(array $local): array
    {
        $ev = [];
        foreach ($local['historial'] as $h) {
            $num  = $h->lineaTelefonica?->linea ?? 'una línea';
            $url  = $h->lineaTelefonica ? route('lineas_telefonicas.show', $h->lineaTelefonica) : null;
            $ev[] = (int) $h->id_usuario_nuevo === $this->p->id
                ? ['fecha' => $h->created_at, 'icono' => 'bi-sim', 'tono' => 'info', 'titulo' => "Se le asignó la línea {$num}", 'url' => $url]
                : ['fecha' => $h->created_at, 'icono' => 'bi-sim-slash', 'tono' => 'neutro', 'titulo' => "Dejó la línea {$num}", 'url' => $url];
        }
        foreach ($local['entregas'] as $a) {
            $ev[] = ['fecha' => $a->fecha_emision, 'solo_fecha' => true, 'icono' => 'bi-file-earmark-arrow-up', 'tono' => 'exito',
                     'titulo' => 'Acta de entrega' . ($a->numero_telefono ? " · {$a->numero_telefono}" : ''),
                     'detalle' => trim(($a->marca ?? '') . ' ' . ($a->modelo ?? '')) ?: null,
                     'url' => route('actas_entrega_telefono.imprimir', $a->id)];
        }
        foreach ($local['devoluciones'] as $a) {
            $ev[] = ['fecha' => $a->fecha_emision, 'solo_fecha' => true, 'icono' => 'bi-file-earmark-arrow-down', 'tono' => 'aviso',
                     'titulo' => 'Acta de devolución' . ($a->numero_telefono ? " · {$a->numero_telefono}" : ''),
                     'url' => route('actas_devolucion_telefono.imprimir', $a->id)];
        }
        $ev[] = ['fecha' => $this->p->created_at, 'icono' => 'bi-person-plus', 'tono' => 'neutro', 'titulo' => 'Se registró en la plataforma'];

        return $ev;
    }

    /* ── Active Directory ────────────────────────────────────────────────── */

    /**
     * Destino de la unificación de dominios (ver memoria del proyecto): ante
     * dos cuentas habilitadas con el mismo correo, la de aquí es la vigente.
     */
    private const DOMINIO_DESTINO = 'tertiary';

    /**
     * [conexion, sam] de su cuenta. Manda el CORREO, que sobrevive a la
     * unificación de los cuatro dominios; la cuenta guardada a mano (ad_sam +
     * ad_conexion) es solo el respaldo para quien no tiene correo. Así, cuando
     * una persona migre de dominio, la ficha encuentra la cuenta nueva sola
     * (la búsqueda por correo se cachea un día).
     */
    public function cuentaAd(): ?array
    {
        if ($this->p->correo) {
            $r = $this->recordar('persona_ad_cuenta_' . md5(strtolower($this->p->correo)), 86400, function () {
                $safe = ldap_escape($this->p->correo, '', LDAP_ESCAPE_FILTER);
                $hallazgos = [];
                foreach ((new ConsolidadoAd())->conexiones() as $conexion => $meta) {
                    try {
                        $u = AdUser::on($conexion)->rawFilter("(|(mail={$safe})(userPrincipalName={$safe}))")
                            ->select(['samaccountname', 'useraccountcontrol'])->first();
                    } catch (\Throwable) {
                        continue;   // un dominio caído no impide buscar en los demás
                    }
                    if ($u) $hallazgos[] = ['conexion' => $conexion, 'sam' => $u->getFirstAttribute('samaccountname'),
                                            'activa' => !((int) $u->getFirstAttribute('useraccountcontrol') & 0x2)];
                }
                // Durante la migración puede haber dos: la habilitada antes que la
                // deshabilitada y, entre habilitadas, la del dominio de destino.
                usort($hallazgos, fn($a, $b) => [$b['activa'], $b['conexion'] === self::DOMINIO_DESTINO]
                                            <=> [$a['activa'], $a['conexion'] === self::DOMINIO_DESTINO]);

                return $hallazgos[0] ?? ['conexion' => null];
            });
            if (!empty($r['conexion'])) return ['conexion' => $r['conexion'], 'sam' => $r['sam']];
        }

        if ($this->p->ad_sam && isset(self::AD[$this->p->ad_conexion])) {
            return ['conexion' => $this->p->ad_conexion, 'sam' => $this->p->ad_sam];
        }

        return null;
    }

    public static function puedeVerAd(?string $conexion): bool
    {
        return $conexion && isset(self::AD[$conexion]) && Gate::allows(self::AD[$conexion][0]);
    }

    public function ad(): array
    {
        $cuenta = $this->cuentaAd();
        if (!$cuenta) return ['ok' => true, 'cuenta' => null];

        $r = $this->recordar("persona_ad_estado_{$cuenta['conexion']}_" . md5($cuenta['sam']), self::TTL,
            fn() => (new EstadoCuentaAd($cuenta['conexion']))->de($cuenta['sam']));

        $meta = ConsolidadoAd::CONEXIONES[$cuenta['conexion']] ?? null;

        return $r + [
            'cuenta'  => $cuenta,
            'dominio' => $meta ? trim($meta['grupo'] . ' ' . $meta['pais']) : $cuenta['conexion'],
            'url'     => self::puedeVerAd($cuenta['conexion']) ? route(self::AD[$cuenta['conexion']][1], $cuenta['sam']) : null,
        ];
    }

    /**
     * Cuentas de AD cuyo nombre se parece al de la persona, en todos los
     * dominios. Las vocales van como comodín (P*r*z encuentra Pérez y Perez) y
     * después se exige, ya sin tildes, que estén todas las palabras.
     */
    public function sugerencias(): array
    {
        $palabras = collect(preg_split('/\s+/', Str::lower(Str::ascii($this->p->nombre))))
            ->filter(fn($w) => mb_strlen($w) >= 3)->take(3)->values();
        if ($palabras->isEmpty()) return ['ok' => true, 'lista' => []];

        return $this->recordar('persona_ad_sugerencias_' . md5($palabras->implode(' ')), 3600, function () use ($palabras) {
            $filtro = '(&' . $palabras->map(function ($w) {
                $partes = preg_split('/[aeiou]+/', $w);
                return '(displayName=*' . implode('*', array_map(fn($s) => ldap_escape($s, '', LDAP_ESCAPE_FILTER), $partes)) . '*)';
            })->implode('') . ')';
            $filtro = preg_replace('/\*{2,}/', '*', $filtro);

            $lista = [];
            foreach ((new ConsolidadoAd())->conexiones() as $conexion => $meta) {
                try {
                    $res = AdUser::on($conexion)->rawFilter($filtro)
                        ->select(['displayname', 'samaccountname', 'mail', 'userprincipalname', 'department', 'useraccountcontrol'])
                        ->limit(25)->get();
                } catch (\Throwable) {
                    continue;
                }
                foreach ($res as $u) {
                    $nombre = (string) $u->getFirstAttribute('displayname');
                    $plano  = Str::lower(Str::ascii($nombre));
                    if ($palabras->contains(fn($w) => !str_contains($plano, $w))) continue;
                    $lista[] = [
                        'conexion'      => $conexion,
                        'dominio'       => trim($meta['grupo'] . ' ' . $meta['pais']),
                        'nombre'        => $nombre,
                        'sam'           => $u->getFirstAttribute('samaccountname'),
                        'correo'        => $u->getFirstAttribute('mail') ?: $u->getFirstAttribute('userprincipalname'),
                        'departamento'  => $u->getFirstAttribute('department'),
                        'deshabilitada' => (bool) ((int) $u->getFirstAttribute('useraccountcontrol') & 0x2),
                    ];
                }
            }
            // Habilitadas primero: una deshabilitada rara vez es la vigente.
            usort($lista, fn($a, $b) => $a['deshabilitada'] <=> $b['deshabilitada']);

            return array_slice($lista, 0, 8);
        }, fn($lista) => ['ok' => true, 'lista' => $lista]);
    }

    /* ── Entra ID ────────────────────────────────────────────────────────── */

    public function entra(): array
    {
        $correo = $this->correoEfectivo();
        if (!$correo) return ['ok' => true, 'usuario' => null];

        return $this->recordar('persona_entra_' . md5(strtolower($correo)), self::TTL, function () use ($correo) {
            $g = new GraphClient();
            $campos = 'id,displayName,userPrincipalName,mail,accountEnabled,jobTitle,department,officeLocation,'
                    . 'createdDateTime,lastPasswordChangeDateTime,assignedLicenses,onPremisesSyncEnabled';

            $r = $g->get(GraphClient::BASE . '/users/' . rawurlencode($correo) . '?$select=' . $campos, 20);
            if ($r->status() === 404) {
                // El UPN no siempre es el correo: se busca por mail.
                $f = $g->get(GraphClient::BASE . "/users?\$filter=mail eq '" . str_replace("'", "''", $correo) . "'&\$select={$campos}", 20);
                $u = $f->successful() ? ($f->json('value')[0] ?? null) : null;
                if (!$u) return null;
            } elseif (!$r->successful()) {
                throw new \RuntimeException('Graph respondió ' . $r->status());
            } else {
                $u = $r->json();
            }

            // Lo que pide permisos extra va aparte: si falla, la ficha sigue.
            $actividad = rescue(fn() => $g->get(GraphClient::BASE . "/users/{$u['id']}?\$select=signInActivity", 15)->json('signInActivity'), null, false);
            $registro  = rescue(fn() => $g->get(GraphClient::BASE . "/reports/authenticationMethods/userRegistrationDetails/{$u['id']}", 15)->json(), null, false);
            $skus      = Cache::remember('persona_entra_skus', 86400, function () use ($g) {
                $s = $g->get(GraphClient::BASE . '/subscribedSkus', 20);
                return $s->successful() ? collect($s->json('value'))->pluck('skuPartNumber', 'skuId')->all() : [];
            });

            return [
                'nombre'      => $u['displayName'] ?? null,
                'upn'         => $u['userPrincipalName'] ?? null,
                'correo'      => $u['mail'] ?? null,
                'habilitada'  => (bool) ($u['accountEnabled'] ?? false),
                'cargo'       => $u['jobTitle'] ?? null,
                'area'        => $u['department'] ?? null,
                'oficina'     => $u['officeLocation'] ?? null,
                'sincronizada'=> (bool) ($u['onPremisesSyncEnabled'] ?? false),
                'creada'      => $u['createdDateTime'] ?? null,
                'clave'       => $u['lastPasswordChangeDateTime'] ?? null,
                'ultimo'      => $actividad['lastSignInDateTime'] ?? null,
                'ultimo_ok'   => $actividad['lastSuccessfulSignInDateTime'] ?? null,
                'licencias'   => collect($u['assignedLicenses'] ?? [])->map(fn($l) => $skus[$l['skuId']] ?? substr($l['skuId'], 0, 8))->values()->all(),
                'mfa'         => $registro ? (bool) ($registro['isMfaRegistered'] ?? false) : null,
                'metodos'     => $registro['methodsRegistered'] ?? [],
                'admin'       => (bool) ($registro['isAdmin'] ?? false),
            ];
        }, fn($u) => ['ok' => true, 'usuario' => $u]);
    }

    /* ── GLPI ────────────────────────────────────────────────────────────── */

    public function glpi(): array
    {
        $correo = $this->correoEfectivo();
        if (!$correo) return ['ok' => true, 'usuario' => null];

        return $this->recordar('persona_glpi_' . md5(strtolower($correo)), self::TTL, function () use ($correo) {
            $servicio = new AsignacionTickets();
            $u = $servicio->usuarioPorCorreo($correo);
            if (!$u) return null;

            return ['id' => $u['id'], 'nombre' => $u['nombre']] + $servicio->fichaPersona($u['id']);
        }, fn($u) => ['ok' => true, 'usuario' => $u]);
    }

    /** Tickets de GLPI como eventos de la línea de tiempo (vacío si no hay acceso o no cargan). */
    public function eventosGlpi(): array
    {
        if (!Gate::allows('acceso_asistencia')) return [];
        $g = $this->glpi();
        if (!($g['ok'] ?? false) || empty($g['usuario'])) return [];

        $ev = [];
        foreach ($g['usuario']['tickets'] as $t) {
            $ev[] = ['fecha' => $t['fecha'], 'icono' => 'bi-ticket-perforated', 'tono' => $t['abierto'] ? 'aviso' : 'neutro',
                     'titulo' => "Pidió el ticket #{$t['id']}", 'detalle' => $t['titulo'], 'url' => $t['url']];
            if ($t['cierre']) {
                $ev[] = ['fecha' => $t['cierre'], 'icono' => 'bi-check2-circle', 'tono' => 'exito',
                         'titulo' => "Se resolvió el ticket #{$t['id']}",
                         'detalle' => $t['tecnicos'] ? 'Por ' . implode(', ', $t['tecnicos']) : null, 'url' => $t['url']];
            }
        }

        return $ev;
    }

    /* ── Apoyo ───────────────────────────────────────────────────────────── */

    /** El correo guardado o, si no hay, el de su cuenta de AD vinculada. */
    public function correoEfectivo(): ?string
    {
        if ($this->p->correo) return $this->p->correo;
        if (!$this->p->ad_sam) return null;

        $ad = $this->ad();

        return $ad['usuario']['mail'] ?? null;
    }

    /**
     * Cache::remember que también guarda el fallo, por menos tiempo. `$envolver`
     * da forma al éxito; por omisión se le agrega ok = true.
     */
    private function recordar(string $clave, int $ttl, callable $fn, ?callable $envolver = null): array
    {
        $guardado = Cache::get($clave);
        if ($guardado !== null) return $guardado;

        try {
            $valor = $fn();
            $r = $envolver ? $envolver($valor) : (is_array($valor) ? ['ok' => true] + $valor : ['ok' => true, 'valor' => $valor]);
        } catch (\Throwable $e) {
            report($e);
            $r = ['ok' => false, 'error' => $e->getMessage()];
            $ttl = self::TTL_ERROR;
        }
        Cache::put($clave, $r, $ttl);

        return $r;
    }

    /** Al cambiar el vínculo, lo cacheado de la persona deja de valer. */
    public static function olvidar(UsuarioTelefonico $p): void
    {
        if ($p->correo) {
            $m = md5(strtolower($p->correo));
            foreach (["persona_ad_cuenta_{$m}", "persona_entra_{$m}", "persona_glpi_{$m}"] as $k) Cache::forget($k);
        }
    }
}
