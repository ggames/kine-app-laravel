<?php

namespace App\Compartido\Dominio\Excepciones;

/** Límite de solicitudes excedido (HTTP 429). */
class ExcepcionDemasiadasSolicitudes extends ExcepcionDeDominio
{
    public function __construct(string $mensaje, private readonly int $segundosReintento = 1)
    {
        parent::__construct($mensaje, 429, 'RATE_LIMITED', 'Too Many Requests');
    }

    public function segundosReintento(): int
    {
        return $this->segundosReintento;
    }
}
