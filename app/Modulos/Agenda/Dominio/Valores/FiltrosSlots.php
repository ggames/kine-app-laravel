<?php

namespace App\Modulos\Agenda\Dominio\Valores;

/**
 * Funciones puras de filtrado de turnos (réplica de slot-filters.utils.ts).
 */
final class FiltrosSlots
{
    /**
     * Extrae la parte de fecha (YYYY-MM-DD) usada por filtros.
     *
     * Acepta cero argumentos para replicar `undefined` de JavaScript.
     */
    public static function parteFechaFiltros(mixed ...$argumentos): string
    {
        if (count($argumentos) === 0) {
            return substr('undefined', 0, 10);
        }

        $fecha = $argumentos[0];

        if (is_string($fecha)) {
            return substr($fecha, 0, 10);
        }
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d');
        }
        if ($fecha === null) {
            return substr('null', 0, 10);
        }

        $texto = match (true) {
            is_bool($fecha) => $fecha ? 'true' : 'false',
            default => is_scalar($fecha) ? (string) $fecha : '',
        };

        return substr($texto, 0, 10);
    }

    /**
     * Extrae la parte de fecha usada por syncSlot. Retorna null para valores
     * que no son string ni fecha.
     */
    public static function parteFechaSincronizacion(mixed ...$argumentos): ?string
    {
        if (count($argumentos) === 0) {
            return null;
        }

        $fecha = $argumentos[0];

        if (is_string($fecha)) {
            return substr($fecha, 0, 10);
        }
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d');
        }

        return null;
    }

    /**
     * Obtiene el clinicId del turno con precedencia:
     * doctorScheduleTemplate.clinicId > weeklySchedule.clinic.id > null.
     */
    public static function idClinicaSlot(mixed $slot): ?string
    {
        $doctor = self::leer($slot, ['doctorScheduleTemplate', 'clinicId']);
        if ($doctor !== null) {
            return (string) $doctor;
        }

        $semanal = self::leer($slot, ['weeklySchedule', 'clinic', 'id']);

        return $semanal === null ? null : (string) $semanal;
    }

    public static function esUuid(string $valor): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $valor) === 1;
    }

    /**
     * Verifica si un turno coincide con los filtros indicados.
     */
    public static function coincideFiltros(
        mixed $slot,
        ?string $fecha = null,
        ?string $professionalId = null,
        ?string $clinicId = null,
    ): bool {
        if ($clinicId !== null && $clinicId !== '') {
            if (self::idClinicaSlot($slot) !== $clinicId) {
                return false;
            }
        }

        if ($professionalId !== null && $professionalId !== '') {
            $profesionalSlot = self::leer($slot, ['agenda', 'professionalId']);
            if ($profesionalSlot !== $professionalId) {
                return false;
            }
        }

        if ($fecha !== null && $fecha !== '') {
            $fechaSlot = self::leer($slot, ['agenda', 'date']);
            if ($fechaSlot !== null) {
                $parte = self::parteFechaFiltros($fechaSlot);
                if ($parte !== $fecha) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function leer(mixed $valor, array $ruta): mixed
    {
        $actual = $valor;
        foreach ($ruta as $clave) {
            if (is_array($actual) && array_key_exists($clave, $actual)) {
                $actual = $actual[$clave];
                continue;
            }
            if (is_object($actual) && isset($actual->{$clave})) {
                $actual = $actual->{$clave};
                continue;
            }

            return null;
        }

        return $actual;
    }
}
