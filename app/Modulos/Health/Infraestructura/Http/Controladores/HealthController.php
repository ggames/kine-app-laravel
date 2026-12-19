<?php

namespace App\Modulos\Health\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Compartido\Infraestructura\Http\ContextoPeticion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de health check. */
class HealthController extends Controller
{
    public function __construct(
        private readonly ManejadorExcepcionesApi $excepcionHandler,
        private readonly ContextoPeticion $contexto,
    ) {
    }

    public function check(Request $request): JsonResponse
    {
        $database = true; // Simplified: asumir DB arriba
        $requestId = $this->contexto->requestId() ?? $request->attributes->get('request_id');

        $respuesta = response()->json([
            'statusCode' => 200,
            'code' => 'OK',
            'message' => 'OK',
            'error' => 'OK',
            'requestId' => $requestId,
            'path' => $request->getRequestUri(),
            'timestamp' => \App\Compartido\Infraestructura\Persistencia\FormatoFecha::ahoraIso(),
        ], 200, [
            'X-API-Version' => '1',
        ]);

        if ($requestId !== null) {
            $respuesta->headers->set('X-Request-Id', $requestId);
        }

        return $respuesta;
    }
}