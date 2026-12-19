<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Middleware;

use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Exige que el usuario autenticado posea al menos uno de los roles indicados. */
class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if ($roles !== []) {
            $usuario = $request->attributes->get('usuario_autenticado');
            if (! Roles::tieneAlguno($usuario, ...$roles)) {
                throw new ExcepcionProhibida('Forbidden resource');
            }
        }

        return $next($request);
    }
}
