<?php

namespace App\Modulos\Citas\Dominio\Valores;

/**
 * Estados y transiciones de una cita (réplica de appointment-state.machine.ts).
 */
final class EstadoCita
{
    public const SCHEDULED = 'SCHEDULED';

    public const CONFIRMED = 'CONFIRMED';

    public const COMPLETED = 'COMPLETED';

    public const CANCELLED = 'CANCELLED';

    public const NO_SHOW = 'NO_SHOW';

    /** @var array<string, array<int, string>> */
    private const TRANSICIONES = [
        self::SCHEDULED => [self::CONFIRMED, self::CANCELLED, self::NO_SHOW, self::COMPLETED],
        self::CONFIRMED => [self::CANCELLED, self::COMPLETED, self::NO_SHOW],
        self::COMPLETED => [],
        self::CANCELLED => [],
        self::NO_SHOW => [],
    ];

    /** @return array<int, string> */
    public static function todos(): array
    {
        return [self::SCHEDULED, self::CONFIRMED, self::COMPLETED, self::CANCELLED, self::NO_SHOW];
    }

    /** @return array<int, string> */
    public static function activos(): array
    {
        return [self::SCHEDULED, self::CONFIRMED, self::COMPLETED];
    }

    public static function puedeTransicionar(string $desde, string $hasta): bool
    {
        return in_array($hasta, self::TRANSICIONES[$desde] ?? [], true);
    }

    public static function esTerminal(string $estado): bool
    {
        return in_array($estado, [self::COMPLETED, self::CANCELLED, self::NO_SHOW], true);
    }

    public static function ocupaCapacidad(string $estado): bool
    {
        return $estado !== self::CANCELLED && $estado !== self::NO_SHOW;
    }
}
