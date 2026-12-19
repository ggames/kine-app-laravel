<?php

namespace App\Modulos\Facturacion\Dominio\Valores;

/** Tipos de comprobante fiscal. */
final class TipoComprobante
{
    public const FACTURA_A = 'FACTURA_A';
    public const FACTURA_B = 'FACTURA_B';
    public const FACTURA_C = 'FACTURA_C';
    public const RECIBO_X = 'RECIBO_X';

    public static function esValida(string $tipo): bool
    {
        return in_array($tipo, [self::FACTURA_A, self::FACTURA_B, self::FACTURA_C, self::RECIBO_X], true);
    }

    public static function todos(): array
    {
        return [self::FACTURA_A, self::FACTURA_B, self::FACTURA_C, self::RECIBO_X];
    }
}