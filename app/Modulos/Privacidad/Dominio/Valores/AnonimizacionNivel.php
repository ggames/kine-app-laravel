<?php

namespace App\Modulos\Privacidad\Dominio\Valores;

/** Niveles de anonimización posibles. */
final class AnonimizacionNivel
{
    public const SIN_ANONIMIZACION = 'SIN_ANONIMIZACION';
    public const PSEUDONIMIZACION = 'PSEUDONIMIZACION';
    public const AGRUPACION = 'AGRUPACION';

    public static function esPseudonimizada(string $nivel): bool
    {
        return $nivel === self::PSEUDONIMIZACION;
    }
}