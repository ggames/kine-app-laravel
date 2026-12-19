<?php

namespace App\Compartido\Dominio\Excepciones;

use RuntimeException;

/**
 * Excepción base del dominio. Transporta el código HTTP, el código de error y
 * el texto de error que el manejador global expone en el contrato JSON.
 */
abstract class ExcepcionDeDominio extends RuntimeException
{
    public function __construct(
        string $mensaje,
        private readonly int $estado = 400,
        private readonly string $codigo = 'BAD_REQUEST',
        private readonly string $error = 'Bad Request',
    ) {
        parent::__construct($mensaje);
    }

    public function estadoHttp(): int
    {
        return $this->estado;
    }

    public function codigoError(): string
    {
        return $this->codigo;
    }

    public function textoError(): string
    {
        return $this->error;
    }
}
