<?php

namespace App\Modulos\Agenda\Dominio\Valores;

/** Configuración global de citas. */
final class ConfiguracionCita
{
    /** Ventana de cancelación en horas (por defecto 24) */
    public const int CANCELLATION_WINDOW_HOURS = 24;

    /** Ventana de recordatorio en horas (por defecto 24) */
    public const int REMINDER_HOURS = 24;

    /** Máximo de reschedulings por cita */
    public const int MAX_RESCHEDULES = 3;

    /** Máximo de no-shows permitidos por día */
    public const int MAX_NO_SHOWS_DAILY = 2;
}
