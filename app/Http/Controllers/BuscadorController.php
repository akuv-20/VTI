<?php

namespace App\Http\Controllers;

use App\Models\Equipo;
use App\Models\Factura;
use App\Models\LineaTelefonica;
use App\Models\Sitio;
use App\Models\UsuarioTelefonico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Búsqueda de la paleta de comandos (Ctrl+K, ver partials/_paleta_comandos).
 *
 * Las páginas del menú y las acciones las busca la propia paleta en el
 * navegador; aquí van los registros: líneas, usuarios telefónicos, equipos,
 * facturas y sitios. Cada grupo se consulta solo si el usuario tiene acceso
 * a ese módulo, así la búsqueda nunca muestra algo que no podría abrir.
 *
 * La ruta está en el BYPASS de CheckModulo: no pertenece a ningún módulo y
 * el filtro por permisos ocurre aquí, grupo por grupo.
 */
class BuscadorController extends Controller
{
    private const POR_GRUPO = 5;

    public function __invoke(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['resultados' => []]);
        }

        $user    = $request->user();
        $like    = '%' . addcslashes($q, '%_\\') . '%';
        $digitos = preg_replace('/\D/', '', $q);
        $res     = [];

        if ($user->tieneAcceso('lineas_telefonicas.index')) {
            $lineas = LineaTelefonica::with(['usuario:id,nombre', 'emisor:id,nombre'])
                ->where(function ($w) use ($like, $digitos) {
                    if (strlen($digitos) >= 3) $w->orWhere('linea', 'like', "%{$digitos}%");
                    $w->orWhere('linea', 'like', $like)
                      ->orWhereHas('usuario', fn($u) => $u->where('nombre', 'like', $like));
                })
                ->orderBy('linea')->limit(self::POR_GRUPO)->get();
            foreach ($lineas as $l) {
                $res[] = $this->item('Línea', $l->linea, $this->unir([$l->usuario?->nombre, $l->emisor?->nombre, $l->estado]),
                    route('lineas_telefonicas.show', $l), 'bi-telephone');
            }
        }

        if ($user->tieneAcceso('usuarios_telefonicos.index')) {
            $usuarios = UsuarioTelefonico::withCount('lineasTelefonicas')
                ->where('nombre', 'like', $like)->orderBy('nombre')->limit(self::POR_GRUPO)->get();
            foreach ($usuarios as $u) {
                $n = $u->lineas_telefonicas_count;
                $res[] = $this->item('Persona', $u->nombre, $n ? "{$n} " . ($n === 1 ? 'línea' : 'líneas') : 'Sin líneas',
                    route('usuarios_telefonicos.show', $u), 'bi-person');
            }
        }

        if ($user->tieneAcceso('equipos.index')) {
            $equipos = Equipo::with(['aparato.marca:id,nombre', 'usuario:id,nombre'])
                ->where(function ($w) use ($like) {
                    $w->where('imei', 'like', $like)
                      ->orWhere('mac_wifi', 'like', $like)
                      ->orWhereHas('usuario', fn($u) => $u->where('nombre', 'like', $like))
                      ->orWhereHas('aparato', fn($a) => $a->where('modelo', 'like', $like)
                          ->orWhereHas('marca', fn($m) => $m->where('nombre', 'like', $like)));
                })
                ->limit(self::POR_GRUPO)->get();
            foreach ($equipos as $e) {
                $modelo = $this->unir([$e->aparato?->marca?->nombre, $e->aparato?->modelo], ' ') ?: 'Equipo';
                $res[] = $this->item('Celular', $modelo, $this->unir([$e->imei ? "IMEI {$e->imei}" : null, $e->usuario?->nombre]),
                    route('equipos.show', $e), 'bi-phone');
            }
        }

        if ($user->tieneAcceso('facturas.index')) {
            $facturas = Factura::where(function ($w) use ($like) {
                    $w->where('factura', 'like', $like)
                      ->orWhere('proveedor', 'like', $like)
                      ->orWhere('oc', 'like', $like)
                      ->orWhere('descripcion', 'like', $like);
                })
                ->orderByDesc('fecha_emision')->limit(self::POR_GRUPO)->get();
            foreach ($facturas as $f) {
                $res[] = $this->item($f->tipo_documento ?: 'Factura', trim("{$f->proveedor} · N° {$f->factura}", ' ·'),
                    $this->unir([$f->fecha_emision?->format('d-m-Y'), $f->valor_neto !== null ? '$' . number_format($f->valor_neto, 0, ',', '.') . ' neto' : null]),
                    route('facturas.edit', $f), 'bi-receipt');
            }
        }

        if (Gate::forUser($user)->allows('acceso_sitios')) {
            $sitios = Sitio::where(fn($w) => $w->where('nombre', 'like', $like)->orWhere('codigo', $q))
                ->orderBy('nombre')->limit(self::POR_GRUPO)->get(['id', 'nombre', 'codigo', 'tipo', 'pais']);
            foreach ($sitios as $s) {
                $res[] = $this->item('Sitio', $s->nombre, $this->unir([ucfirst((string) $s->tipo), $s->pais, $s->codigo ? "código {$s->codigo}" : null]),
                    route('admin.sitios.resumen', $s), 'bi-geo-alt');
            }
        }

        return response()->json(['resultados' => $res]);
    }

    private function item(string $tipo, string $titulo, string $detalle, string $url, string $icono): array
    {
        return compact('tipo', 'titulo', 'detalle', 'url', 'icono');
    }

    private function unir(array $partes, string $sep = ' · '): string
    {
        return implode($sep, array_filter($partes, fn($p) => $p !== null && $p !== ''));
    }
}
