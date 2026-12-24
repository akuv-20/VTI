<?php

namespace App\Http\Controllers\Pantallas;

use App\Http\Controllers\Controller;
use App\Models\Pantalla;
use App\Support\FondoPantallas;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lo que habla cada equipo con VTI. Es máquina a máquina: sin sesión, sin CSRF
 * y fuera del grupo web (una consulta cada 30 s crearía una sesión cada vez).
 * Las respuestas son líneas «clave=valor» para que el agente no necesite más
 * que curl.
 */
class AgenteController extends Controller
{
    /** El instalador, ya con la dirección de VTI y el código adentro. No gasta el código. */
    public function instalar(string $codigo): Response
    {
        if (!Pantalla::porCodigo($codigo)) {
            // Con 200 a propósito: wget no pasa el cuerpo de un 404 y no se vería el motivo.
            return $this->texto("echo 'El código no existe o ya venció. Genera otro en VTI → Pantallas.' >&2; exit 1\n");
        }

        // Un \r de más rompe un script de bash.
        $leer = fn (string $f) => str_replace("\r", '', file_get_contents(resource_path("pantallas/{$f}")));

        return $this->texto(strtr($leer('instalar.sh'), [
            '__VTI_URL__' => rtrim(url('/'), '/'),
            '__CODIGO__'  => strtoupper(trim($codigo)),
            '__FONDO__'   => FondoPantallas::actual()['archivo'] ?? '',
            '__AGENTE__'  => str_replace('__VERSION__', Pantalla::VERSION_AGENTE, rtrim($leer('agente.sh'))),
        ]));
    }

    /** Cambia el código por la clave del equipo. El código queda gastado. */
    public function registrar(Request $request): Response
    {
        $pantalla = Pantalla::porCodigo((string) $request->input('codigo'));
        if (!$pantalla) return $this->texto("error=El código no existe o ya venció\n", 403);

        $token = bin2hex(random_bytes(32));
        $pantalla->update([
            'token_hash'      => Pantalla::hash($token),
            'codigo_hash'     => null,
            'codigo_vence_at' => null,
            'instalada_at'    => now(),
            'visto_at'        => null,
        ]);

        return $this->texto("token={$token}\n");
    }

    /** El equipo cuenta cómo está y recibe qué mostrar. */
    public function estado(Request $request): Response
    {
        $pantalla = $this->pantalla($request);
        if (!$pantalla) return $this->texto("error=Clave no reconocida\n", 401);

        $destino  = $pantalla->urlDestino();
        $paginas  = $this->paginas((string) $request->input('paginas'));
        $pagina   = collect($paginas)->first(fn ($p) => preg_match('~^https?://~i', $p['url']));
        $corto    = fn (string $campo, int $max) => mb_substr(mb_scrub(trim((string) $request->input($campo))), 0, $max) ?: null;
        $numero   = fn (string $campo) => is_numeric($request->input($campo)) ? max(0, min(65535, (int) $request->input($campo))) : null;
        $encendido = $request->input('encendido');

        $pantalla->timestamps = false;   // updated_at queda para los cambios hechos por personas
        $pantalla->update([
            'visto_at'       => now(),
            'encendido_at'   => is_numeric($encendido) ? now()->subSeconds(min((int) $encendido, 315360000)) : null,
            'ip'             => $request->ip(),
            'equipo'         => $corto('equipo', 120),
            'sistema'        => $corto('sistema', 120),
            'version_agente' => $corto('version', 20),
            'navegador'      => $request->boolean('navegador'),
            'aplicada'       => $destino !== null && $request->input('abierta') === $destino,
            'desviada'       => $pagina !== null && $destino !== null && $this->desviada($destino, $pagina),
            'web_codigo'     => $numero('web_codigo'),
            'web_error'      => $numero('web_error'),
            'url_mostrada'   => $pagina ? mb_substr(Pantalla::sinSecretos($pagina['url']), 0, 500) : null,
            'titulo'         => $pagina['titulo'] ?? null,
            'reaperturas'       => $numero('reaperturas'),
            'reapertura_motivo' => $corto('motivo', 120),
            'reabierto_at'      => $numero('reaperturas') && ctype_digit((string) $request->input('reabierto'))
                ? now()->subSeconds(min((int) $request->input('reabierto'), 315360000)) : null,
            'video'          => in_array($request->input('video'), ['encendido', 'apagado', 'desconectado'], true) ? $request->input('video') : null,
        ]);

        // Los muros de VTI no tienen por qué estar en otra parte ni con más pestañas
        // (F1 abre la ayuda de Google encima). En otras webs no se toca: podría ser
        // alguien iniciando sesión.
        $volver = $pantalla->destino !== 'url' && $pantalla->aplicada && ($pantalla->desviada || count($paginas) > 1);

        return $this->texto('intervalo=' . Pantalla::INTERVALO . "\nurl={$destino}\nfondo="
            . (FondoPantallas::actual()['archivo'] ?? '') . "\n" . ($volver ? "volver=1\n" : ''));
    }

    /** La imagen del fondo de escritorio, para un equipo ya registrado. */
    public function fondo(Request $request): Response|BinaryFileResponse
    {
        if (!$this->pantalla($request)) return $this->texto("error=Clave no reconocida\n", 401);

        $fondo = FondoPantallas::actual();

        return $fondo ? response()->file($fondo['ruta']) : $this->texto("error=No hay fondo\n", 404);
    }

    private function pantalla(Request $request): ?Pantalla
    {
        $token = (string) $request->header('X-Pantalla-Token');

        return $token !== '' ? Pantalla::where('token_hash', Pantalla::hash($token))->first() : null;
    }

    /**
     * Las pestañas abiertas, según el propio Chrome; primero la que está a la vista.
     *
     * @return list<array{url:string,titulo:string}>
     */
    private function paginas(string $json): array
    {
        // Un carácter dañado en un título no debe botar la lista entera.
        $lista = json_decode($json, true, 32, JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_array($lista)) return [];

        // Chrome entrega los textos escapados para HTML (&quot;, &amp;).
        $limpio = fn ($v) => html_entity_decode(mb_scrub(is_string($v) ? $v : ''), ENT_QUOTES | ENT_HTML5);

        return collect($lista)
            ->filter(fn ($p) => is_array($p) && ($p['type'] ?? '') === 'page')
            ->map(fn ($p) => ['url' => $limpio($p['url'] ?? ''), 'titulo' => $limpio($p['title'] ?? '')])
            ->values()->all();
    }

    /** ¿La web mandó a otra parte? Otro servidor, o una página de inicio de sesión. */
    private function desviada(string $destino, array $pagina): bool
    {
        $host  = fn (string $u) => preg_replace('~^www\.~', '', strtolower((string) parse_url($u, PHP_URL_HOST)));
        $login = '~/(login|signin|sign-in|oauth2?|auth)(/|\.|$)~i';
        $ruta  = fn (string $u) => (string) parse_url($u, PHP_URL_PATH);

        return $host($destino) !== $host($pagina['url'])
            || (preg_match($login, $ruta($pagina['url'])) && !preg_match($login, $ruta($destino)));
    }

    private function texto(string $cuerpo, int $codigo = 200): Response
    {
        return response($cuerpo, $codigo, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
