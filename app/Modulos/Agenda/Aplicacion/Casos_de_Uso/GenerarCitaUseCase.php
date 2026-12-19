<?php

namespace App\Modulos\Agenda\Aplicacion\Casos_de_Uso;

use App\Modulos\Agenda\Dominio\Valores\EstadoCita;
use App\Modulos\Agenda\Dominio\Valores\ConfiguracionCita;
use App\Modulos\Agenda\Dominio\Entidades\EstadoCitaMachine;

class GenerarCitaUseCase
{
    protected $machine;

    public function __construct()
    {
        $this->machine = new EstadoCitaMachine();
    }

    /** Genera una nueva cita programada */
    public function ejecutar(string $professionalId, string $clinicId, string $date, string $startTime, string $endTime): array
    {
        // Verificar ventana de cancelación
        $horasAntes = 0; // Se calcularía con la fecha actual
        $puedeCancelar = $this->machine->puedeCancelar(EstadoCita::SCHEDULED, $horasAntes);

        // Verificar ventana de recordatorio
        $horasDesdeProgramacion = 0; // Se calcularía con la fecha de creación
        $debeRecordatorio = $this->machine->debeEnviarRecordatorio(EstadoCita::SCHEDULED, $horasDesdeProgramacion);

        return [
            'id' => null, // Se generaría UUID
            'professionalId' => $professionalId,
            'clinicId' => $clinicId,
            'date' => $date,
            'startTime' => $startTime,
            'endTime' => $endTime,
            'status' => EstadoCita::SCHEDULED,
            'canBeCancelled' => $puedeCancelar,
            'needsReminder' => $debeRecordatorio,
        ];
    }

    /** Verifica si se puede cancelar una cita */
    public function puedeCancelarCita(string $estadoActual, int $horasAntes): bool
    {
        return $this->machine->puedeCancelar($estadoActual, $horasAntes);
    }

    /** Verifica si se debe enviar recordatorio */
    public function necesitaRecordatorio(string $estadoActual, int $horasDesdeProgramacion): bool
    {
        return $this->machine->debeEnviarRecordatorio($estadoActual, $horasDesdeProgramacion);
    }
}
