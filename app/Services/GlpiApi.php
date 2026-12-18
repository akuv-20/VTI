<?php

namespace App\Services;

use App\Models\Configuracion;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cliente de la API REST (v1, `apirest.php`) del GLPI de Unifrutti.
 *
 * Es el ÚNICO camino de escritura hacia GLPI: la conexión de base de datos es
 * de solo lectura y además, escribiendo por la API, GLPI hace lo suyo (cambia
 * el estado, envía las notificaciones, aplica reglas y deja el historial).
 *
 * Cada llamada va a nombre de una persona: se abre la sesión con SU token
 * personal, así el historial del ticket dice quién asignó. Además del token
 * personal, GLPI exige el App-Token del cliente de API, que es global y se
 * guarda en Admin → Configuración.
 *
 * Ninguno de los dos tokens se cifra con la APP_KEY: desarrollo y producción
 * comparten la base de datos pero cada uno tiene su .env, y un token cifrado
 * en un entorno no se podría leer en el otro.
 */
class GlpiApi
{
    public const URL_POR_DEFECTO = 'https://helpdesk.unifrutti.com/apirest.php';

    /**
     * GLPI a los que se puede escribir: clave (la de config/inventario.php) =>
     * [prefijo de sus datos en `configuraciones`, URL por defecto de la API].
     * `verfrut` (glpi.verfrut.cl) es provisorio: solo lo usa Migración GLPI
     * para mandar a la papelera los registros viejos, y se quita con ella.
     */
    public const DESTINOS = [
        'unifrutti' => ['glpiuni', self::URL_POR_DEFECTO],
        'verfrut'   => ['glpiver', 'https://glpi.verfrut.cl/apirest.php'],
    ];

    private const TIMEOUT = 20; // segundos

    private ?string $sesion = null;

    public function __construct(private string $tokenPersonal, private string $destino = 'unifrutti')
    {
        if (!isset(self::DESTINOS[$destino])) {
            throw new \InvalidArgumentException("GLPI desconocido: {$destino}");
        }
    }

    /** Si está el App-Token, sin el cual GLPI rechaza cualquier llamada. */
    public static function configurada(string $destino = 'unifrutti'): bool
    {
        return (bool) Configuracion::get(self::DESTINOS[$destino][0] . '_api_app_token');
    }

    /** URL de la API (`…/apirest.php`) de ese GLPI. */
    public static function urlApi(string $destino = 'unifrutti'): string
    {
        [$prefijo, $porDefecto] = self::DESTINOS[$destino];

        return rtrim(Configuracion::get("{$prefijo}_api_url") ?: $porDefecto, '/');
    }

    /**
     * Raíz web de GLPI (`https://helpdesk.unifrutti.com`), para enlazar
     * tickets y adjuntos. Sale de la URL de la API para no tener dos datos
     * que mantener: la API vive en `<raíz>/apirest.php`.
     */
    public static function urlWeb(string $destino = 'unifrutti'): string
    {
        return preg_replace('#/(apirest\.php|api\.php(/v\d[\d.]*)?)$#', '', self::urlApi($destino));
    }

    /**
     * Comprueba un App-Token sin credenciales de nadie: GLPI revisa el
     * App-Token (y la IP del cliente de API) antes que el login, así que un
     * `initSession` sin usuario responde «falta el login» si el App-Token
     * sirve. Devuelve null si sirve, el motivo si no, y lanza excepción si no
     * se pudo preguntar (GLPI caído, URL mala).
     */
    public static function probarAppToken(string $urlApi, string $appToken): ?string
    {
        $resp = Http::timeout(self::TIMEOUT)->acceptJson()
            ->withHeaders(['App-Token' => $appToken])
            ->get(rtrim($urlApi, '/') . '/initSession');

        $codigo = is_array($resp->json()) ? ($resp->json()[0] ?? null) : null;

        return match ($codigo) {
            'ERROR_LOGIN_PARAMETERS_MISSING'  => null,
            'ERROR_WRONG_APP_TOKEN_PARAMETER' => 'GLPI no reconoce ese App-Token: cópialo de nuevo desde Configuración → General → API → el cliente de API.',
            'ERROR_NOT_ALLOWED_IP'            => 'El cliente de API de ese App-Token no permite la IP de este servidor: quítale la restricción de IP o usa otro cliente.',
            default => throw new \RuntimeException('No se pudo comprobar el App-Token: '
                . ($codigo ?? 'GLPI respondió HTTP ' . $resp->status() . ' en ' . parse_url($urlApi, PHP_URL_HOST)) . '.'),
        };
    }

    private function url(string $ruta): string
    {
        return self::urlApi($this->destino) . '/' . ltrim($ruta, '/');
    }

    private function appToken(): string
    {
        $token = Configuracion::get(self::DESTINOS[$this->destino][0] . '_api_app_token');
        if (!$token) {
            throw new GlpiApiException('Falta el App-Token de la API de ' . parse_url(self::urlApi($this->destino), PHP_URL_HOST) . ' en Admin → Configuración.');
        }

        return $token;
    }

    private function http(array $extra = [])
    {
        return Http::timeout(self::TIMEOUT)
            ->acceptJson()
            ->withHeaders(['App-Token' => $this->appToken()] + $extra);
    }

    /**
     * Convierte una respuesta de error de GLPI en excepción. GLPI responde los
     * errores como `["ERROR_CODIGO", "mensaje"]`.
     */
    private function verificar($resp, string $accion)
    {
        if ($resp->successful()) return $resp;

        $cuerpo  = $resp->json();
        $codigo  = is_array($cuerpo) ? ($cuerpo[0] ?? null) : null;
        $mensaje = is_array($cuerpo) && is_string($cuerpo[1] ?? null)
            ? $cuerpo[1]
            // No es un error de GLPI sino del servidor web (HTML de Apache, un
            // proxy…): se deja legible en vez de pegar la página entera.
            : 'HTTP ' . $resp->status() . ' ' . Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace(['#<title>.*?</title>#is', '/</', '/>/'], ['', ' <', '> '], $resp->body())))), 160);

        throw new GlpiApiException("GLPI rechazó «{$accion}»: {$mensaje}", $codigo, $resp->status());
    }

    /**
     * Motivo legible de un fallo que no es una respuesta de GLPI (no conecta,
     * certificado, DNS…). Sirve para mostrarlo: no lleva tokens, que van en
     * las cabeceras y no en el mensaje.
     */
    public static function motivoConexion(\Throwable $e, string $destino = 'unifrutti'): string
    {
        $host = parse_url(self::urlApi($destino), PHP_URL_HOST);
        $msg  = $e->getMessage();

        $causa = match (true) {
            str_contains($msg, 'Could not resolve host')                    => 'el servidor no resuelve el nombre',
            str_contains($msg, 'timed out') || str_contains($msg, 'Timeout') => 'no respondió a tiempo',
            str_contains($msg, 'Connection refused')                         => 'rechazó la conexión',
            str_contains($msg, 'Failed to connect')                          => 'no se pudo abrir la conexión',
            str_contains($msg, 'SSL') || str_contains($msg, 'certificate')   => 'falló el certificado TLS',
            default                                                          => null,
        };
        // El mensaje de cURL trae la URL completa: basta con la parte útil.
        $detalle = Str::limit(preg_replace('#\s*\(see https?://\S+\)|\s*for https?://\S+#', '', $msg), 180);

        return "No se pudo conectar con {$host}" . ($causa ? ": {$causa}" : '') . ". Detalle: {$detalle}";
    }

    /* ── Sesión ───────────────────────────────────────────────────────────── */

    private function abrir(): string
    {
        if ($this->sesion) return $this->sesion;

        $resp = $this->verificar(
            $this->http(['Authorization' => 'user_token ' . $this->tokenPersonal])->get($this->url('initSession')),
            'iniciar sesión'
        );

        return $this->sesion = (string) $resp->json('session_token');
    }

    private function cerrar(): void
    {
        if (!$this->sesion) return;

        try {
            $this->http(['Session-Token' => $this->sesion])->get($this->url('killSession'));
        } catch (\Throwable) {
            // Si no se pudo cerrar, GLPI la expira solo.
        }
        $this->sesion = null;
    }

    /** Profundidad de enSesion(): solo la llamada más externa abre y cierra. */
    private int $anidado = 0;

    /**
     * Ejecuta las llamadas dentro de una sesión que siempre se cierra al
     * final. Admite anidarse: una operación compuesta (lote) reúne varias
     * operaciones simples en una sola sesión.
     */
    private function enSesion(\Closure $trabajo): mixed
    {
        $this->anidado++;
        try {
            $this->abrir();
            return $trabajo();
        } finally {
            if (--$this->anidado === 0) $this->cerrar();
        }
    }

    /** Varias operaciones en una sola sesión de GLPI: `$api->lote(fn($api) => …)`. */
    public function lote(\Closure $trabajo): mixed
    {
        return $this->enSesion(fn() => $trabajo($this));
    }

    private function conSesion()
    {
        return $this->http(['Session-Token' => $this->abrir()]);
    }

    /* ── Operaciones genéricas ────────────────────────────────────────────── */

    /** Crea un objeto de GLPI (`Software`, `SoftwareLicense`, `Infocom`…) y devuelve su id. */
    public function crear(string $tipo, array $input): int
    {
        return $this->enSesion(function () use ($tipo, $input) {
            $resp = $this->verificar($this->conSesion()->post($this->url($tipo), ['input' => $input]), "crear {$tipo}");

            $id = (int) ($resp->json('id') ?? 0);
            if ($id <= 0) {
                throw new GlpiApiException("GLPI no devolvió el id al crear {$tipo}: " . $resp->body());
            }

            return $id;
        });
    }

    public function actualizar(string $tipo, int $id, array $input): void
    {
        $this->enSesion(function () use ($tipo, $id, $input) {
            $this->verificar($this->conSesion()->put($this->url("{$tipo}/{$id}"), [
                'input' => ['id' => $id] + $input,
            ]), "modificar {$tipo}");
        });
    }

    /** Sin `$purgar`, los objetos con papelera (licencias, software…) solo van a la papelera de GLPI. */
    public function eliminar(string $tipo, int $id, bool $purgar = false): void
    {
        $this->enSesion(function () use ($tipo, $id, $purgar) {
            $this->verificar(
                $this->conSesion()->delete($this->url("{$tipo}/{$id}") . ($purgar ? '?force_purge=1' : '')),
                "eliminar {$tipo}"
            );
        });
    }

    /**
     * Manda varios objetos a la papelera en una sola llamada
     * (`DELETE /Tipo/` con `input: [{id}, …]`). GLPI responde uno por uno:
     * 200 si salieron todos, 207 si alguno falló.
     *
     * @param  int[] $ids
     * @return array<int, string|null> id => null si quedó en la papelera, o el motivo del rechazo
     */
    public function eliminarVarios(string $tipo, array $ids): array
    {
        if (!$ids) return [];

        return $this->enSesion(function () use ($tipo, $ids) {
            // Borrar varios equipos de una vez puede tardar más que una llamada suelta.
            $resp = $this->verificar($this->conSesion()->timeout(90)->delete($this->url($tipo), [
                'input' => array_map(fn($id) => ['id' => (int) $id], array_values($ids)),
            ]), "eliminar {$tipo}");

            // Cada resultado viene como {"<id>": true|false, "message": "…"}.
            // En el 207 GLPI lo envuelve: ["ERROR_GLPI_PARTIAL_DELETE", [resultados]].
            $cuerpo = $resp->json() ?? [];
            if (isset($cuerpo[1]) && is_array($cuerpo[1]) && is_string($cuerpo[0] ?? null)) $cuerpo = $cuerpo[1];

            $resultado = array_fill_keys(array_map('intval', $ids), 'GLPI no informó el resultado.');
            foreach ((array) $cuerpo as $fila) {
                if (!is_array($fila)) continue;
                foreach ($fila as $clave => $ok) {
                    if ($clave === 'message' || !is_numeric($clave)) continue;
                    $resultado[(int) $clave] = $ok ? null : (trim((string) ($fila['message'] ?? '')) ?: 'GLPI lo rechazó.');
                }
            }

            return $resultado;
        });
    }

    /**
     * Sube un archivo como Documento de GLPI y lo vincula al objeto indicado
     * (GLPI crea el Document_Item al recibir itemtype/items_id).
     */
    public function subirDocumento(string $ruta, string $nombreArchivo, string $itemtype, int $itemsId, ?string $nombre = null): int
    {
        return $this->enSesion(function () use ($ruta, $nombreArchivo, $itemtype, $itemsId, $nombre) {
            $manifiesto = json_encode(['input' => [
                'name'      => $nombre ?: $nombreArchivo,
                '_filename' => [$nombreArchivo],
                'itemtype'  => $itemtype,
                'items_id'  => $itemsId,
            ]], JSON_UNESCAPED_UNICODE);

            $resp = $this->verificar(
                $this->conSesion()
                    ->attach('uploadManifest', $manifiesto)
                    ->attach('filename[0]', file_get_contents($ruta), $nombreArchivo)
                    ->post($this->url('Document')),
                'subir el documento'
            );

            return (int) ($resp->json('id') ?? 0);
        });
    }

    /* ── Operaciones ──────────────────────────────────────────────────────── */

    /**
     * Id de GLPI del dueño del token. Sirve para comprobar, al guardar el
     * token, que es de la misma persona que está conectada en VTI.
     */
    public function idUsuario(): int
    {
        return $this->enSesion(function () {
            $resp = $this->verificar($this->conSesion()->get($this->url('getFullSession')), 'leer la sesión');

            return (int) $resp->json('session.glpiID');
        });
    }

    /**
     * Fija la ubicación de un usuario de GLPI. Se usa para darle país
     * (Chile/Perú) a un técnico que no lo tiene; exige que el perfil de quien
     * lo hace pueda editar usuarios en GLPI.
     */
    public function fijarUbicacion(int $usuarioId, int $ubicacionId): void
    {
        $this->enSesion(function () use ($usuarioId, $ubicacionId) {
            $this->verificar($this->conSesion()->put($this->url("User/{$usuarioId}"), [
                'input' => ['id' => $usuarioId, 'locations_id' => $ubicacionId],
            ]), 'cambiar la ubicación del técnico');
        });
    }

    /**
     * Asigna un técnico al ticket. Si el ticket estaba «Nuevo», GLPI lo pasa
     * solo a «En curso (asignado)» y avisa al técnico.
     *
     * @param int[] $quitar Vínculos técnico↔ticket (glpi_tickets_users.id) a
     *                      eliminar antes: es lo que convierte esto en reasignar.
     */
    public function asignar(int $ticketId, int $usuarioId, array $quitar = [], ?string $nota = null, bool $notaPrivada = false): void
    {
        $this->enSesion(function () use ($ticketId, $usuarioId, $quitar, $nota, $notaPrivada) {
            foreach ($quitar as $vinculo) {
                $this->verificar(
                    $this->conSesion()->delete($this->url("Ticket_User/{$vinculo}")),
                    'quitar al técnico anterior'
                );
            }

            $this->verificar($this->conSesion()->post($this->url('Ticket_User'), [
                'input' => ['tickets_id' => $ticketId, 'users_id' => $usuarioId, 'type' => 2],
            ]), 'asignar el técnico');

            if ($nota !== null && trim($nota) !== '') {
                $this->verificar($this->conSesion()->post($this->url('ITILFollowup'), [
                    'input' => [
                        'itemtype'   => 'Ticket',
                        'items_id'   => $ticketId,
                        'content'    => nl2br(e(trim($nota))),
                        'is_private' => $notaPrivada ? 1 : 0,
                    ],
                ]), 'agregar la nota');
            }
        });
    }
}
