<?php

namespace App\Compartido\Dominio\Excepciones;

/** Servicio externo o dependencia no disponible (HTTP 503). */
class ExcepcionServicioNoDisponible extends ExcepcionDeDominio
{
    public function __construct(string $mensaje = 'Service Unavailable')
    {
        parent::__construct($mensaje, 503, 'SERVICE_UNAVAILABLE', 'Service Unavailable');
    }
}
