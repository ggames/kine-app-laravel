<?php

namespace App\Modulos\Health\Dominio\Valores;

/** Estados posibles de la salud de un paciente. */
final class EstadoSalud
{
    public const ACTIVO = 'ACTIVO';
    public const INACTIVO = 'INACTIVO';
    public const ALERTA = 'ALERTA';

    public static function esActivo(string $estado): bool {
        return $estado === self::ACTIVO;
    }
}