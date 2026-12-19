<?php

namespace App\Modulos\Reportes\Dominio\Valores;

/** Estados posibles de una cita para reportes. */
final class EstadoCita
{
    public const SCHEDULED = 'SCHEDULED';
    public const CONFIRMED = 'CONFIRMED';
    public const CANCELLED = 'CANCELLED';
    public const COMPLETED = 'COMPLETED';
    public const NO_SHOW = 'NO_SHOW';

    public static function todos(): array
    {
        return [
            self::SCHEDULED,
            self::CONFIRMED,
            self::CANCELLED,
            self::COMPLETED,
            self::NO_SHOW,
        ];
    }
}