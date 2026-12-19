<?php

namespace App\Compartido\Dominio\Excepciones;

/** Conflicto con el estado actual del recurso (HTTP 409). */
class ExcepcionConflicto extends ExcepcionDeDominio
{
    public function __construct(string $mensaje)
    {
        parent::__construct($mensaje, 409, 'CONFLICT', 'Conflict');
    }
}
