<?php

namespace App\Modulos\Tratamientos\Dominio\Valores;

/** Estados posibles de un tratamiento relacionados con citas. */
final class EstadoCitaTratamiento
{
    /** Cita agendada (en trabajo) */
    public const ACTIVO = 'ACTIVO';

    /** Cita completada */
    public const COMPLETADO = 'COMPLETADO';

    /** Cita cancelada */
    public const CANCELADO = 'CANCELADO';

    /** Cita no-show (no asistió) */
    public const NO_SHOW = 'NO_SHOW';

    /** Todos los estados de cita */
    public const TODOS = ['ACTIVO', 'COMPLETADO', 'CANCELADO', 'NO_SHOW'];

    /** Verifica si el estado es activo (cita en trabajo) */
    public static function esActivo(string $estado): bool
    {
        return $estado === self::ACTIVO;
    }

    /** Verifica si el estado es terminal (cita finalizada) */
    public static function esTerminal(string $estado): bool
    {
        return in_array($estado, [self::COMPLETADO, self::CANCELADO, self::NO_SHOW], true);
    }

    /** Verifica si el estado ocupa capacidad (cita activa) */
    public static function ocupaCapacidad(string $estado): bool
    {
        return $estado === self::ACTIVO;
    }
}
