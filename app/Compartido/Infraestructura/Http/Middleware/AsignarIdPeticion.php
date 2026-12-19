<?php

namespace App\Compartido\Infraestructura\Http\Middleware;

use App\Compartido\Infraestructura\Http\ContextoPeticion;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asigna (o respeta) X-Request-Id, guarda el contexto de la petición y agrega
 * las cabeceras X-Request-Id y X-API-Version a todas las respuestas.
 */
class AsignarIdPeticion
{
    public function __construct(private readonly ContextoPeticion $contexto)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $entrante = $request->headers->get('X-Request-Id');
        $requestId = is_string($entrante) && $entrante !== '' && strlen($entrante) <= 128
            ? $entrante
            : (string) Str::uuid();

        $this->contexto->establecer($requestId, $request->ip(), $request->userAgent());
        $request->attributes->set('request_id', $requestId);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('X-API-Version', '1');

        return $response;
    }
}
