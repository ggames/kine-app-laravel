<?php

namespace Tests\Unit\Citas;

use App\Modulos\Citas\Dominio\Entidades\Cita;
use App\Modulos\Citas\Dominio\Excepciones\ExcepcionTransicionCitaInvalida;
use App\Modulos\Citas\Dominio\Excepciones\ExcepcionVentanaCancelacionExpirada;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class CitaTest extends TestCase
{
    private function crearCita(): Cita
    {
        return Cita::crearNueva(
            id: 'app-uuid-1',
            patientId: 'patient-uuid-1',
            professionalId: 'prof-uuid-1',
            timeSlotId: 'slot-uuid-1',
            clinicId: 'clinic-uuid-1',
        );
    }

    public function test_se_crea_en_estado_scheduled_con_fecha_de_creacion_valida(): void
    {
        $cita = $this->crearCita();

        $this->assertSame('app-uuid-1', $cita->id);
        $this->assertSame('patient-uuid-1', $cita->patientId);
        $this->assertSame(EstadoCita::SCHEDULED, $cita->estado);
        $this->assertNotEmpty($cita->createdAt);
        $this->assertNull($cita->confirmedAt);
    }

    public function test_permite_confirmar_un_turno_programado(): void
    {
        $cita = $this->crearCita();
        $cita->confirmar();

        $this->assertSame(EstadoCita::CONFIRMED, $cita->estado);
        $this->assertNotNull($cita->confirmedAt);
    }

    public function test_permite_completar_un_turno_y_registrar_el_profesional_que_atendio(): void
    {
        $cita = $this->crearCita();
        $cita->confirmar();
        $cita->completar('prof-attendant-uuid');

        $this->assertSame(EstadoCita::COMPLETED, $cita->estado);
        $this->assertNotNull($cita->completedAt);
        $this->assertSame('prof-attendant-uuid', $cita->attendedByProfessionalId);
    }

    public function test_rechaza_transiciones_invalidas_desde_completed(): void
    {
        $cita = $this->crearCita();
        $cita->completar();

        $this->expectException(ExcepcionTransicionCitaInvalida::class);
        $cita->confirmar();
    }

    public function test_rechaza_cancelacion_invalida_desde_completed(): void
    {
        $cita = $this->crearCita();
        $cita->completar();

        $this->expectException(ExcepcionTransicionCitaInvalida::class);
        $cita->cancelar('cancelar', 'user-1');
    }

    public function test_permite_cancelar_dentro_de_la_ventana_de_anticipacion_para_pacientes(): void
    {
        $cita = $this->crearCita();
        $futuro = (new DateTimeImmutable('now'))->modify('+48 hours');

        $cita->cancelar(
            motivo: 'Motivo válido',
            usuarioId: 'user-patient',
            ventanaHoras: 24,
            inicioSlot: $futuro,
            esStaff: false,
        );

        $this->assertSame(EstadoCita::CANCELLED, $cita->estado);
        $this->assertSame('Motivo válido', $cita->cancellationReason);
        $this->assertSame('user-patient', $cita->cancelledByUserId);
        $this->assertNotNull($cita->cancelledAt);
    }

    public function test_rechaza_cancelacion_de_paciente_fuera_de_la_ventana(): void
    {
        $cita = $this->crearCita();
        $cercano = (new DateTimeImmutable('now'))->modify('+2 hours');

        $this->expectException(ExcepcionVentanaCancelacionExpirada::class);
        $cita->cancelar(
            motivo: 'Urgente',
            usuarioId: 'user-patient',
            ventanaHoras: 24,
            inicioSlot: $cercano,
            esStaff: false,
        );
    }

    public function test_permite_a_un_usuario_staff_cancelar_ignorando_la_ventana(): void
    {
        $cita = $this->crearCita();
        $cercano = (new DateTimeImmutable('now'))->modify('+1 hour');

        $cita->cancelar(
            motivo: 'Cancelación administrativa',
            usuarioId: 'admin-user',
            ventanaHoras: 24,
            inicioSlot: $cercano,
            esStaff: true,
        );

        $this->assertSame(EstadoCita::CANCELLED, $cita->estado);
        $this->assertSame('Cancelación administrativa', $cita->cancellationReason);
    }

    public function test_marca_ausencia_no_show_correctamente(): void
    {
        $cita = $this->crearCita();
        $cita->marcarAusente();

        $this->assertSame(EstadoCita::NO_SHOW, $cita->estado);
        $this->assertNotNull($cita->noShowAt);
    }

    public function test_reprograma_una_cita_a_un_nuevo_slot(): void
    {
        $cita = $this->crearCita();
        $cita->reprogramar('slot-2', 'user-1', 24, (new DateTimeImmutable('now'))->modify('+48 hours'), true);

        $this->assertSame('slot-2', $cita->timeSlotId);
        $this->assertSame(EstadoCita::SCHEDULED, $cita->estado);
        $this->assertNull($cita->confirmedAt);
        $this->assertNotNull($cita->rescheduledAt);
        $this->assertSame('user-1', $cita->rescheduledByUserId);
    }

    public function test_rechaza_reprogramar_un_turno_completado(): void
    {
        $cita = $this->crearCita();
        $cita->completar();

        $this->expectException(ExcepcionTransicionCitaInvalida::class);
        $cita->reprogramar('slot-2', 'user-1', 24, null, true);
    }
}
