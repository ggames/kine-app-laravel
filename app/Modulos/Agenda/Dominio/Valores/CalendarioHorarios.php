<?php

namespace App\Modulos\Agenda\Dominio\Valores;

/**
 * Utilidades puras de horarios para el generador de calendario
 * (réplica de calendar-schedule.utils.ts).
 */
final class CalendarioHorarios
{
    /** Parsea una hora `HH:mm[:ss]` a minutos desde medianoche. */
    public static function parsearMinutos(string $hora): int
    {
        $partes = explode(':', $hora);
        $horas = (int) ($partes[0] ?? 0);
        $minutos = (int) ($partes[1] ?? 0);

        return ($horas * 60) + $minutos;
    }

    /** Formatea minutos desde medianoche como `HH:mm:ss`. */
    public static function formatearMinutos(int $totalMinutos): string
    {
        $horas = intdiv($totalMinutos, 60);
        $minutos = $totalMinutos % 60;

        return sprintf('%02d:%02d:00', $horas, $minutos);
    }

    /**
     * Expande una plantilla en la lista de borradores de turnos para un día.
     * Un feriado parcial bloquea el turno cuando su minuto de inicio cae en el
     * intervalo semiabierto `[partialStartTime, partialEndTime)`.
     *
     * @param  array<string, mixed>  $plantilla
     * @param  array<string, mixed>|null  $feriado
     * @return array<int, array{startTime: string, endTime: string, isBlockedByHoliday: bool}>
     */
    public static function construirBorradores(array $plantilla, ?array $feriado = null): array
    {
        $duracion = (int) ($plantilla['slotDurationMinutes'] ?? 0);
        if ($duracion <= 0) {
            $duracion = 60;
        }

        $inicio = self::parsearMinutos((string) ($plantilla['startTime'] ?? ''));
        $fin = self::parsearMinutos((string) ($plantilla['endTime'] ?? ''));

        $borradores = [];

        for ($minuto = $inicio; $minuto + $duracion <= $fin; $minuto += $duracion) {
            $bloqueado = false;

            if (
                $feriado !== null
                && ($feriado['type'] ?? null) === 'PARTIAL'
                && ! empty($feriado['partialStartTime'])
                && ! empty($feriado['partialEndTime'])
            ) {
                $hInicio = self::parsearMinutos((string) $feriado['partialStartTime']);
                $hFin = self::parsearMinutos((string) $feriado['partialEndTime']);

                if ($minuto >= $hInicio && $minuto < $hFin) {
                    $bloqueado = true;
                }
            }

            $borradores[] = [
                'startTime' => self::formatearMinutos($minuto),
                'endTime' => self::formatearMinutos($minuto + $duracion),
                'isBlockedByHoliday' => $bloqueado,
            ];
        }

        return $borradores;
    }
}
