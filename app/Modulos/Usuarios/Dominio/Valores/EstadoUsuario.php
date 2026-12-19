<?php

namespace App\Modulos\Usuarios\Dominio\Valores;

/** Estados posibles de una cuenta de usuario. */
enum EstadoUsuario: string
{
    case PENDIENTE = 'PENDING';
    case ACTIVO = 'ACTIVE';
    case INACTIVO = 'INACTIVE';
}
