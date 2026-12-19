<?php

namespace App\Modulos\Tratamientos\Dominio\Valores;

/** Estados posibles de un tratamiento. */
final class EstadoTratamiento
{
    public const ACTIVO = 'ACTIVO';
    public const COMPLETADO = 'COMPLETADO';
    public const ABANDONADO = 'ABANDONADO';

    public static function esActivo(string $estado): bool
    {
        return $estado === self::ACTIVO;
    }
}