<?php

namespace App\Http\Controllers\Inventario;

use App\Services\DominioInventario;
use App\Services\FuenteGlpi;
use App\Services\InventarioUnificado;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Inventario TI → Completitud: qué le falta a cada equipo de Helpdesk para que
 * el inventario esté al día.
 *
 * Solo mira el GLPI principal, a diferencia de las otras pestañas, que durante
 * la migración también leen glpi.verfrut.cl: ese se apaga y no vale la pena
 * completarlo. Los de etiquetado no cuentan, igual que en el resto del
 * inventario.
 */
class CompletitudController extends BaseController
{
    /** Días sin reportar desde los que se da por perdido el contacto con el agente. */
    private const DIAS_AGENTE = 60;

    /** Lo que se revisa: clave => [etiqueta, icono, tono de x-kpi]. */
    private const FALTAS = [
        'usuario'     => ['Sin usuario',             'bi-person-dash', 'peligro'],
        'ubicacion'   => ['Sin ubicación',           'bi-geo-alt',     'aviso'],
        'alternativo' => ['Sin usuario alternativo', 'bi-person-badge', 'aviso'],
        'agente'      => ['Sin agente hace ' . self::DIAS_AGENTE . ' días', 'bi-wifi-off', 'peligro'],
    ];

    public function index(Request $request, InventarioUnificado $inv)
    {
        $dominioSel = $this->filtroDominio($request);
        $q          = trim((string) $request->input('q', ''));
        $ver        = (string) $request->input('ver', 'incompletos');
        if (!in_array($ver, ['incompletos', 'completos', 'todos'], true) && !isset(self::FALTAS[$ver])) $ver = 'incompletos';

        $fuente     = FuenteGlpi::principal();
        $limite     = now()->subDays(self::DIAS_AGENTE);
        $deHelpdesk = $inv->visibles()->where('fuente', $fuente->clave)->values();

        $equipos = InventarioUnificado::buscar(InventarioUnificado::delDominio($deHelpdesk, $dominioSel), $q);
        $faltas  = $equipos->mapWithKeys(fn($e) => [$e->id => self::faltas($e, $limite)]);

        $conteos = array_map(fn() => 0, self::FALTAS);
        foreach ($faltas as $f) foreach ($f as $k) $conteos[$k]++;
        $completos = $faltas->filter(fn($f) => !$f)->count();

        // Los que tienen más cosas pendientes primero.
        $lista = $equipos->filter(fn($e) => match ($ver) {
            'todos'       => true,
            'completos'   => !$faltas[$e->id],
            'incompletos' => (bool) $faltas[$e->id],
            default       => in_array($ver, $faltas[$e->id], true),
        })->sortByDesc(fn($e) => count($faltas[$e->id]))->values();

        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $filas  = new LengthAwarePaginator($lista->forPage($pagina, 25)->values(), $lista->count(), 25, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]);

        $permitidos = DominioInventario::permitidos()->pluck('clave')->all();
        $etiquetado = InventarioUnificado::delDominio(
            $inv->todos(conExcluidos: true)->filter(fn($e) => $e->excluido && $e->fuente === $fuente->clave
                && in_array($e->dominio_permiso, $permitidos, true)), $dominioSel)->count();

        return view('inventario.completitud', [
            'fuente'         => $fuente,
            'error'          => $inv->errores()[$fuente->label()] ?? null,
            'dominioSel'     => $dominioSel,
            'conteosDominio' => ['' => $deHelpdesk->count()]
                + $deHelpdesk->countBy(fn($e) => $e->dominio ?? InventarioUnificado::SIN_DOMINIO)->all(),
            'q'              => $q,
            'ver'            => $ver,
            'definiciones'   => self::FALTAS,
            'dias'           => self::DIAS_AGENTE,
            'conteos'        => $conteos,
            'total'          => $equipos->count(),
            'completos'      => $completos,
            'filas'          => $filas,
            'faltas'         => $faltas,
            'etiquetado'     => $etiquetado,
        ]);
    }

    /** @return string[] claves de FALTAS que le faltan al equipo */
    private static function faltas(object $e, Carbon $limite): array
    {
        return array_keys(array_filter([
            'usuario'     => !$e->users_id,
            'ubicacion'   => !$e->locations_id,
            'alternativo' => trim($e->usuario_alternativo) === '',
            // Nunca haber reportado (cargado a mano, sin agente todavía) también cuenta.
            'agente'      => !$e->last_contact || Carbon::parse($e->last_contact)->lt($limite),
        ]));
    }
}
