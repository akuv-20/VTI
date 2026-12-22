<?php

namespace App\Http\Controllers\Inventario;

use App\Services\GlpiApi;
use App\Services\GlpiApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Respuesta de un envío por tandas a Helpdesk (inventario/_tandas): qué pasó
 * con cada equipo y, si hay que parar, por qué.
 */
trait RespondeTandas
{
    private function detener(string $motivo, array $r = []): JsonResponse
    {
        return response()->json(['detener' => $motivo] + $this->tanda($r));
    }

    /** @param array{ok?: int[], errores?: array<int,string>, sinCatalogo?: string[], corte?: ?\Throwable} $r */
    private function responderTanda(Request $request, array $r, string $sinPermiso): JsonResponse
    {
        $corte = $r['corte'] ?? null;
        if (!$corte) return response()->json(['detener' => null] + $this->tanda($r));

        if ($corte instanceof GlpiApiException && $corte->esTokenInvalido()) {
            $request->user()->forceFill(['glpi_api_token' => null])->save();
        }

        return $this->detener(match (true) {
            !$corte instanceof GlpiApiException => GlpiApi::motivoConexion($corte),
            $corte->esTokenInvalido()           => 'Helpdesk ya no reconoce tu token: ingresa uno nuevo en Asignación rápida.',
            $corte->esFaltaDePermiso()          => $sinPermiso,
            default                              => $corte->getMessage(),
        }, $r);
    }

    private function tanda(array $r): array
    {
        return [
            'ok'          => $r['ok'] ?? [],
            'errores'     => (object) ($r['errores'] ?? []),
            'sinCatalogo' => $r['sinCatalogo'] ?? [],
        ];
    }
}
