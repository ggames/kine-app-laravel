<?php

namespace App\Modulos\Citas\Dominio\Entidades;

use App\Modulos\Citas\Dominio\Excepciones\ExcepcionTransicionCitaInvalida;
use App\Modulos\Citas\Dominio\Excepciones\ExcepcionVentanaCancelacionExpirada;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use DateTimeInterface;

/**
 * Entidad de dominio pura para una cita (réplica de AppointmentDomain de NestJS).
 */
final class Cita
{
    public function __construct(
        public string $id,
        public string $patientId,
        public string $professionalId,
        public string $timeSlotId,
        public ?string $clinicId,
        public string $estado,
        public string $createdAt,
        public ?string $treatmentId = null,
        public ?string $attendedByProfessionalId = null,
        public ?string $confirmedAt = null,
        public ?string $completedAt = null,
        public ?string $cancelledAt = null,
        public ?string $cancelledByUserId = null,
        public ?string $cancellationReason = null,
        public ?string $noShowAt = null,
        public ?string $rescheduledAt = null,
        public ?string $rescheduledByUserId = null,
        public ?string $notes = null,
        public ?string $reminderSentAt = null,
    ) {
    }

    public static function crearNueva(
        string $id,
        string $patientId,
        string $professionalId,
        string $timeSlotId,
        ?string $clinicId = null,
        ?string $treatmentId = null,
        ?string $notes = null,
    ): self {
        return new self(
            id: $id,
            patientId: $patientId,
            professionalId: $professionalId,
            timeSlotId: $timeSlotId,
            clinicId: $clinicId,
            estado: EstadoCita::SCHEDULED,
            createdAt: self::ahora(),
            treatmentId: $treatmentId,
            notes: $notes,
        );
    }

    /**
     * @param  object|array<string, mixed>  $fila
     */
    public static function reconstituir(object|array $fila): self
    {
        $d = (array) $fila;

        return new self(
            id: (string) $d['id'],
            patientId: (string) $d['patientId'],
            professionalId: (string) $d['professionalId'],
            timeSlotId: (string) $d['timeSlotId'],
            clinicId: isset($d['clinicId']) ? (string) $d['clinicId'] : null,
            estado: (string) ($d['status'] ?? EstadoCita::SCHEDULED),
            createdAt: (string) $d['createdAt'],
            treatmentId: isset($d['treatmentId']) ? (string) $d['treatmentId'] : null,
            attendedByProfessionalId: isset($d['attendedByProfessionalId']) ? (string) $d['attendedByProfessionalId'] : null,
            confirmedAt: isset($d['confirmedAt']) ? (string) $d['confirmedAt'] : null,
            completedAt: isset($d['completedAt']) ? (string) $d['completedAt'] : null,
            cancelledAt: isset($d['cancelledAt']) ? (string) $d['cancelledAt'] : null,
            cancelledByUserId: isset($d['cancelledByUserId']) ? (string) $d['cancelledByUserId'] : null,
            cancellationReason: isset($d['cancellationReason']) ? (string) $d['cancellationReason'] : null,
            noShowAt: isset($d['noShowAt']) ? (string) $d['noShowAt'] : null,
            rescheduledAt: isset($d['rescheduledAt']) ? (string) $d['rescheduledAt'] : null,
            rescheduledByUserId: isset($d['rescheduledByUserId']) ? (string) $d['rescheduledByUserId'] : null,
            notes: isset($d['notes']) ? (string) $d['notes'] : null,
            reminderSentAt: isset($d['reminderSentAt']) ? (string) $d['reminderSentAt'] : null,
        );
    }

    public function confirmar(): void
    {
        $this->asegurarTransicion(EstadoCita::CONFIRMED);
        $this->estado = EstadoCita::CONFIRMED;
        $this->confirmedAt = self::ahora();
    }

    public function cancelar(
        ?string $motivo,
        string $usuarioId,
        int $ventanaHoras = 24,
        ?DateTimeInterface $inicioSlot = null,
        bool $esStaff = false,
    ): void {
        $this->asegurarTransicion(EstadoCita::CANCELLED);

        if (! $esStaff && $inicioSlot !== null) {
            $limite = $inicioSlot->getTimestamp() - ($ventanaHoras * 3600);
            if (time() > $limite) {
                throw new ExcepcionVentanaCancelacionExpirada($ventanaHoras);
            }
        }

        $this->estado = EstadoCita::CANCELLED;
        $this->cancelledAt = self::ahora();
        $this->cancelledByUserId = $usuarioId;
        $motivoLimpio = $motivo !== null ? trim($motivo) : '';
        $this->cancellationReason = $motivoLimpio !== '' ? $motivoLimpio : 'Sin motivo especificado';
    }

    public function completar(?string $profesionalAtendioId = null, ?string $notas = null): void
    {
        $this->asegurarTransicion(EstadoCita::COMPLETED);
        $this->estado = EstadoCita::COMPLETED;
        $this->completedAt = self::ahora();

        if ($notas !== null) {
            $this->notes = $notas;
        }

        if ($profesionalAtendioId !== null && $profesionalAtendioId !== '') {
            $this->attendedByProfessionalId = $profesionalAtendioId;
        }
    }

    public function marcarAusente(): void
    {
        $this->asegurarTransicion(EstadoCita::NO_SHOW);
        $this->estado = EstadoCita::NO_SHOW;
        $this->noShowAt = self::ahora();
    }

    public function reprogramar(
        string $nuevoTimeSlotId,
        string $usuarioId,
        int $ventanaHoras = 24,
        ?DateTimeInterface $inicioSlotActual = null,
        bool $esStaff = false,
    ): void {
        if (EstadoCita::esTerminal($this->estado)) {
            throw new ExcepcionTransicionCitaInvalida($this->estado, EstadoCita::SCHEDULED);
        }

        if (! $esStaff && $inicioSlotActual !== null) {
            $limite = $inicioSlotActual->getTimestamp() - ($ventanaHoras * 3600);
            if (time() > $limite) {
                throw new ExcepcionVentanaCancelacionExpirada($ventanaHoras);
            }
        }

        $this->timeSlotId = $nuevoTimeSlotId;
        $this->estado = EstadoCita::SCHEDULED;
        $this->confirmedAt = null;
        $this->reminderSentAt = null;
        $this->rescheduledAt = self::ahora();
        $this->rescheduledByUserId = $usuarioId;
    }

    /**
     * @return array<string, mixed>
     */
    public function aArreglo(): array
    {
        return [
            'id' => $this->id,
            'patientId' => $this->patientId,
            'professionalId' => $this->professionalId,
            'timeSlotId' => $this->timeSlotId,
            'treatmentId' => $this->treatmentId,
            'clinicId' => $this->clinicId,
            'status' => $this->estado,
            'attendedByProfessionalId' => $this->attendedByProfessionalId,
            'confirmedAt' => $this->confirmedAt,
            'completedAt' => $this->completedAt,
            'cancelledAt' => $this->cancelledAt,
            'cancelledByUserId' => $this->cancelledByUserId,
            'cancellationReason' => $this->cancellationReason,
            'noShowAt' => $this->noShowAt,
            'rescheduledAt' => $this->rescheduledAt,
            'rescheduledByUserId' => $this->rescheduledByUserId,
            'notes' => $this->notes,
            'reminderSentAt' => $this->reminderSentAt,
            'createdAt' => $this->createdAt,
        ];
    }

    private function asegurarTransicion(string $destino): void
    {
        if (! EstadoCita::puedeTransicionar($this->estado, $destino)) {
            throw new ExcepcionTransicionCitaInvalida($this->estado, $destino);
        }
    }

    private static function ahora(): string
    {
        return (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s.u');
    }
}
