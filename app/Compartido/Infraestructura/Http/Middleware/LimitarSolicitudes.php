<?php

namespace App\Compartido\Infraestructura\Http\Middleware;

use App\Compartido\Dominio\Excepciones\ExcepcionDemasiadasSolicitudes;
use App\Compartido\Infraestructura\Seguridad\ServicioLimiteTasa;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Límite de tasa por IP + método + ruta.
 *
 * Sin parámetros aplica el límite global (THROTTLE_LIMIT / THROTTLE_TTL_MS).
 * Con parámetros "limite,segundos" aplica el límite específico de la ruta.
 * /health y /metrics están exentos.
 */
class LimitarSolicitudes
{
    public function __construct(private readonly ServicioLimiteTasa $servicio)
    {
    }

    public function handle(Request $request, Closure $next, ?string $limite = null, ?string $segundos = null): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return $next($request);
        }

        if ($request->is('health', 'health/*', 'metrics')) {
            return $next($request);
        }

        $ruta = $request->route();
        $modulosRuta = $ruta ? $ruta->gatherMiddleware() : [];
        $tieneLimiteEspecifico = false;
        foreach ($modulosRuta as $modulo) {
            if (is_string($modulo) && str_starts_with($modulo, 'limite.tasa:')) {
                $tieneLimiteEspecifico = true;
                break;
            }
        }

        // El middleware global no debe duplicar el contador cuando la ruta
        // declara su propio límite específico.
        if ($limite === null && $tieneLimiteEspecifico) {
            return $next($request);
        }

        if ($limite !== null) {
            $limiteEntero = max(1, (int) $limite);
            $ttlMs = max(1, (int) ($segundos ?? 60)) * 1000;
        } else {
            $limiteEntero = max(1, (int) config('kinesiology.rate_limit.global_limit', 100));
            $ttlMs = max(1, (int) config('kinesiology.rate_limit.global_ttl_ms', 60000));
        }

        $ip = $request->ip() ?? 'unknown';
        $rutaTexto = $ruta ? '/'.ltrim($ruta->uri(), '/') : $request->path();
        $clave = sprintf('%s:%s:%s', $request->method(), $rutaTexto, $ip);

        $resultado = $this->servicio->consumir($clave, $ttlMs, $limiteEntero);

        if (! $resultado['permitido']) {
            throw new ExcepcionDemasiadasSolicitudes(
                'Demasiadas solicitudes. Intentá nuevamente más tarde.',
                $resultado['reintentar'],
            );
        }

        return $next($request);
    }
}
