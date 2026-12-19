<?php

namespace App\Modulos\Agenda\Dominio\Valores;

/** Estados posibles de una cita. */
final class EstadoCita
{
    public const SCHEDULED = 'SCHEDULED';
    public const CONFIRMED = 'CONFIRMED';
    public const CANCELLED = 'CANCELLED';
    public const COMPLETED = 'COMPLETED';
    public const NO_SHOW = 'NO_SHOW';
    public const RESCHEDULED = 'RESCHEDULED';

    public static function esActivo(string $estado): bool
    {
        return in_array($estado, [self::SCHEDULED, self::CONFIRMED], true);
    }

    public static function esTerminal(string $estado): bool
    {
        return in_array($estado, [self::CANCELLED, self::COMPLETED, self::NO_SHOW], true);
    }
}
