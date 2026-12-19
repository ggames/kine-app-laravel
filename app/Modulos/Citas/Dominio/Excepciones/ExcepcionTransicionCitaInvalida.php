<?php

namespace App\Modulos\Citas\Dominio\Excepciones;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;

/** Transición de estado de cita no permitida (HTTP 409). */
class ExcepcionTransicionCitaInvalida extends ExcepcionConflicto
{
    public function __construct(string $desde, string $hasta)
    {
        parent::__construct("No se puede cambiar el turno del estado '{$desde}' a '{$hasta}'");
    }
}
