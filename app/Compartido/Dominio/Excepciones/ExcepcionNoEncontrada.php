<?php

namespace App\Compartido\Dominio\Excepciones;

/** Recurso inexistente (HTTP 404). */
class ExcepcionNoEncontrada extends ExcepcionDeDominio
{
    public function __construct(string $mensaje = 'Resource not found')
    {
        parent::__construct($mensaje, 404, 'NOT_FOUND', 'Not Found');
    }
}
