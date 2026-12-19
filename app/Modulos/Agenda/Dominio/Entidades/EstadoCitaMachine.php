<?php

namespace App\Modulos\Agenda\Dominio\Entidades;

/** Máquina de estados para citas. */
class EstadoCitaMachine
{
    /** Ventana de cancelación en horas */
    protected int $cancellationWindowHours = ConfiguracionCita::CANCELLATION_WINDOW_HOURS;

    /** Ventana de recordatorio en horas */
    protected int $reminderHours = ConfiguracionCita::REMINDER_HOURS;

    /** Permite cancelación */
    public function puedeCancelar(string $estadoActual, string $horaActual): bool
    {
        if (!EstadoCita::esTerminal($estadoActual)) {
            return true;
        }
        return false;
    }

    /** Permite reprogramación */
    public function puedeReprogramar(string $estadoActual, int $reschedulesCount): bool
    {
        if (EstadoCita::esTerminal($estadoActual) && $reschedulesCount < ConfiguracionCita::MAX_RESCHEDULES) {
            return true;
        }
        return false;
    }

    /** Verifica si es hora de enviar recordatorio */
    public function debeEnviarRecordatorio(string $estadoActual, int $horasDesdeProgramacion): bool
    {
        if ($estadoActual === EstadoCita::SCHEDULED) {
            return $horasDesdeProgramacion >= ConfiguracionCita::REMINDER_HOURS;
        }
        return false;
    }

    /** Verifica if se puede cancelar por ventana de tiempo */
    public function esVentanaCancelacion(int $horasAntes): bool
    {
        return $horasAntes <= $this->cancellationWindowHours;
    }
}
