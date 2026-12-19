<?php

namespace App\Modulos\ObrasSociales\Dominio\Valores;

/** Valores posibles para el tipo de cobertura de una obra social. */
final class TipoCobertura
{
    public const OBRAS_SOCIALES = 'OBRAS_SOCIALES';
    public const PREPAGA = 'PREPAGA';
    public const PARTICULAR = 'PARTICULAR';

    public static function esValida(string $tipo): bool
    {
        return in_array($tipo, [self::OBRAS_SOCIALES, self::PREPAGA, self::PARTICULAR], true);
    }
}