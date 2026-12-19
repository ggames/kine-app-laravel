<?php

namespace App\Compartido\Dominio\Excepciones;

/** Credenciales o token inválidos (HTTP 401). */
class ExcepcionNoAutorizada extends ExcepcionDeDominio
{
    public function __construct(string $mensaje = 'Unauthorized')
    {
        parent::__construct($mensaje, 401, 'UNAUTHORIZED', 'Unauthorized');
    }
}
