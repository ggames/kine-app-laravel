<?php

namespace App\Compartido\Dominio\Excepciones;

/** Acceso denegado a un recurso o clínica (HTTP 403). */
class ExcepcionProhibida extends ExcepcionDeDominio
{
    public function __construct(string $mensaje = 'Forbidden resource')
    {
        parent::__construct($mensaje, 403, 'FORBIDDEN', 'Forbidden');
    }
}
