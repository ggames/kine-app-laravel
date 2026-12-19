<?php

namespace App\Modulos\Citas\Dominio\Excepciones;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;

/** El paciente ya tiene una cita activa ese día (HTTP 409). */
class ExcepcionCitaDiariaDuplicada extends ExcepcionConflicto
{
    public function __construct(string $fecha)
    {
        parent::__construct("El paciente ya posee un turno registrado para el día {$fecha}");
    }
}
