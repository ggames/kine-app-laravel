<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Middleware;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Seguridad\ServicioJwt;
use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioAutenticacion;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Valida el access token Bearer y adjunta el usuario autenticado al request. */
class AutenticarJwt
{
    public function __construct(
        private readonly ServicioJwt $jwt,
        private readonly ServicioAutenticacion $autenticacion,
        private readonly RepositorioUsuarios $usuarios,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $encabezado = $request->header('Authorization');
        if (! is_string($encabezado) || preg_match('/^Bearer\s+(\S+)$/i', trim($encabezado), $coincidencias) !== 1) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        $token = $coincidencias[1];

        if ($this->autenticacion->tokenRevocado($token)) {
            throw new ExcepcionNoAutorizada('Token is revoked');
        }

        try {
            $carga = $this->jwt->decodificar($token);
        } catch (Throwable) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        if (empty($carga['sub'])) {
            throw new ExcepcionNoAutorizada('Invalid token payload');
        }

        $usuario = $this->usuarios->buscarPorId((string) $carga['sub']);
        if (! $usuario || ! $usuario->estaActivo()) {
            throw new ExcepcionNoAutorizada('User is not active');
        }

        $version = $carga['ver'] ?? null;
        if (! is_int($version) || $version !== (int) $usuario->tokenVersion) {
            throw new ExcepcionNoAutorizada('Token is no longer valid');
        }

        $request->attributes->set('usuario_autenticado', $usuario->aContextoAutenticado());
        $request->attributes->set('token_acceso', $token);

        return $next($request);
    }
}
