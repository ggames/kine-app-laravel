<?php

namespace App\Compartido\Infraestructura\Http;

use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\Request;

/** Obtiene el usuario autenticado adjuntado por el middleware JWT. */
final class UsuarioActual
{
    public static function obtener(Request $peticion): ?UsuarioAutenticado
    {
        $usuario = $peticion->attributes->get('usuario_autenticado');

        return $usuario instanceof UsuarioAutenticado ? $usuario : null;
    }
}
