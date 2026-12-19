<?php

namespace App\Modulos\Citas\Dominio\Excepciones;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;

/** Capacidad del turno agotada o turno bloqueado (HTTP 409). */
class ExcepcionCapacidadTurnoExcedida extends ExcepcionConflicto
{
    public function __construct(string $mensaje = 'El turno solicitado alcanzó su capacidad máxima')
    {
        parent::__construct($mensaje);
    }
}
