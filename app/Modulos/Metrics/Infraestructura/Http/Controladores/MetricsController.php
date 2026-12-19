<?php

namespace App\Modulos\Metrics\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Metrics\Dominio\Valores\TokenMetricas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;
use function_array_product; // no need, using built-in

/** Controlador de métricas (sólo GET public). */
class MetricsController extends Controller
{
    public function render(Request $request): JsonResponse|Response
    {
        $provided = $request->header('authorization');

        if (! $provided) {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada('Invalid metrics token');
        }

        $provided = ltrim($provided, ' ');
        if (preg_match('/^Bearer\s+/i', $provided)) {
            $provided = preg_replace('/^Bearer\s+/i', '', $provided);
        }

        $expected = TokenMetricas::valor();

        if (! $expected) {
            // No configured → 404 en producción, continuar en desarrollo
            if (config('app.env') === 'production') {
                throw new \Symfony\Component\HttpKernel\Exception\NotFoundException();
            }
        }

        // Timing-safe comparison
        if (strlen($expected) !== strlen($provided)) {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada('Invalid metrics token');
        }

        $providedBuf = sprintf('%s', $provided);
        $expectedBuf = sprintf('%s', $expected);
        $result = 0;
        for ($i = 0; $i < strlen($provided); $i++) {
            $result |= ord($provided[$i]) ^ ord($expected[$i]);
        }
        if ($result !== 0) {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada('Invalid metrics token');
        }

        return response()->json(['metrics' => 'rendered'], 200, [
            'X-API-Version' => '1',
        ]);
    }
}