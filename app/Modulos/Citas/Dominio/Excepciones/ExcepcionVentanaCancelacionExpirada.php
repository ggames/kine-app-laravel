<?php

namespace App\Modulos\Citas\Dominio\Excepciones;

use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;

/** Cancelación/reprogramación fuera de la ventana permitida (HTTP 400). */
class ExcepcionVentanaCancelacionExpirada extends ExcepcionReglaDeNegocio
{
    public function __construct(int $horas)
    {
        parent::__construct("Solo se puede cancelar o reprogramar con al menos {$horas} horas de anticipación");
    }
}
