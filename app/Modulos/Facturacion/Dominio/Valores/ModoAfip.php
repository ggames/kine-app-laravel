<?php

namespace App\Modulos\Facturacion\Dominio\Valores;

/** Modos de AFIP. */
final class ModoAfip
{
    public const HOMOLOGACION = 'HOMOLOGACION';
    public const PRODUCCION = 'PRODUCCION';

    public static function esHomologacion(string $modo): bool
    {
        return $modo === self::HOMOLOGACION;
    }
}