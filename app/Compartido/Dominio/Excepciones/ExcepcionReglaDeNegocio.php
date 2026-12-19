<?php

namespace App\Compartido\Dominio\Excepciones;

/** Regla de negocio incumplida (HTTP 400). */
class ExcepcionReglaDeNegocio extends ExcepcionDeDominio
{
    public function __construct(string $mensaje)
    {
        parent::__construct($mensaje, 400, 'BAD_REQUEST', 'Bad Request');
    }
}
