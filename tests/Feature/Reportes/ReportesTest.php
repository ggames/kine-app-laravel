<?php

namespace Tests\Feature\Reportes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use RefreshDatabase;

    private string $clinicaA;
    private string $clinicaB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clinicaA = $this->crearClinica('Clínica A');
        $this->clinicaB = $this->crearClinica('Clínica B');
    }

    private function token(string $email): string
    {
        Cache::flush();

        return $this->iniciarSesion($email, 'Password1234')['access_token'];
    }

    private function conToken(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /**
     * @return array{userId:string,personId:string,patientId:string}
     */
    private function crearPaciente(string $email, string $clinicId, string $nombre, string $apellido, string $dni): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['PATIENT'], 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => $nombre,
            'lastName' => $apellido,
            'documentId' => $dni,
            'gender' => 'NOT_SPECIFIED',
            'phone' => '555-0000',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $clinicId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['userId' => (string) $usuario['id'], 'personId' => $personId, 'patientId' => $patientId];
    }

    /**
     * @return array{userId:string,personId:string,professionalId:string}
     */
    private function crearProfesional(string $email, string $clinicId, string $nombre, string $apellido, string $especialidad = 'Kinesiología'): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['STAFF'], 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => $nombre,
            'lastName' => $apellido,
            'documentId' => (string) random_int(10000000, 99999999),
            'gender' => 'NOT_SPECIFIED',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $professionalId = (string) Str::uuid();
        DB::table('professionals')->insert([
            'id' => $professionalId,
            'personId' => $personId,
            'specialty' => $especialidad,
            'isActive' => true,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['userId' => (string) $usuario['id'], 'personId' => $personId, 'professionalId' => $professionalId];
    }

    private function crearAgenda(string $professionalId, string $fecha, ?string $clinicId): string
    {
        $id = (string) Str::uuid();
        DB::table('daily_agendas')->insert([
            'id' => $id,
            'professionalId' => $professionalId,
            'date' => $fecha,
            'clinicId' => $clinicId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $id;
    }

    private function crearSlot(string $agendaId, string $professionalId, string $fecha, int $capacity = 1, ?string $clinicId = null): string
    {
        $id = (string) Str::uuid();
        DB::table('time_slots')->insert([
            'id' => $id,
            'professional_id' => $professionalId,
            'clinic_id' => $clinicId,
            'agendaId' => $agendaId,
            'date' => $fecha,
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'status' => 'AVAILABLE',
            'capacity' => $capacity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function crearCita(array $datos): string
    {
        $id = (string) Str::uuid();
        DB::table('appointments')->insert(array_merge([
            'id' => $id,
            'status' => 'SCHEDULED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ], $datos));

        return $id;
    }

    private function crearTratamiento(array $datos): string
    {
        $id = (string) Str::uuid();
        DB::table('treatments')->insert(array_merge([
            'id' => $id,
            'status' => 'ACTIVE',
            'createdAt' => now(),
            'updatedAt' => now(),
        ], $datos));

        return $id;
    }

    private function crearSesion(string $treatmentId, string $appointmentId, int $numero, string $status = 'COMPLETED', ?string $completedAt = null): string
    {
        $id = (string) Str::uuid();
        DB::table('treatment_sessions')->insert([
            'id' => $id,
            'treatmentId' => $treatmentId,
            'appointmentId' => $appointmentId,
            'sessionNumber' => $numero,
            'status' => $status,
            'completedAt' => $completedAt,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $id;
    }

    public function test_ausentismo_abandono_roles_scope_y_filtros(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenStaffA = $this->token('staffA@test.com');
        $tokenPaciente = $this->token('paciente@test.com');

        $prof = $this->crearProfesional('prof@test.com', $this->clinicaA, 'Ana', 'García', 'Kinesiología');
        $pac1 = $this->crearPaciente('p1@test.com', $this->clinicaA, 'Juan', 'Pérez', '30111222');
        $pac2 = $this->crearPaciente('p2@test.com', $this->clinicaA, 'Maria', 'Lopez', '28999888');
        $pacB = $this->crearPaciente('pb@test.com', $this->clinicaB, 'Otro', 'Clinic', '11111111');

        $agenda = $this->crearAgenda($prof['professionalId'], '2026-12-10', $this->clinicaA);
        $slot1 = $this->crearSlot($agenda, $prof['professionalId'], '2026-12-10', 1, $this->clinicaA);
        $slot2 = $this->crearSlot($agenda, $prof['professionalId'], '2026-12-10', 1, $this->clinicaA);
        $slot3 = $this->crearSlot($agenda, $prof['professionalId'], '2026-12-10', 1, $this->clinicaA);

        $tNoShow = $this->crearTratamiento([
            'description' => 'Rehab rodilla',
            'totalSessions' => 10,
            'patientId' => $pac1['patientId'],
            'prescribingProfessionalId' => $prof['professionalId'],
            'clinicId' => $this->clinicaA,
            'status' => 'ACTIVE',
            'startDate' => '2026-12-01',
        ]);
        $citaNoShow = $this->crearCita([
            'patientId' => $pac1['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slot1,
            'treatmentId' => $tNoShow,
            'clinicId' => $this->clinicaA,
            'status' => 'NO_SHOW',
        ]);
        // sesión completada previa para que sesionesRealizadas se cuente
        $this->crearSesion($tNoShow, $citaNoShow, 1, 'COMPLETED', '2026-12-05 10:00:00');
        // otra ausencia del mismo paciente/tratamiento/profesional
        $citaNoShow2 = $this->crearCita([
            'patientId' => $pac1['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slot2,
            'treatmentId' => $tNoShow,
            'clinicId' => $this->clinicaA,
            'status' => 'NO_SHOW',
        ]);
        // Cita futura activa para que el tratamiento NO cuente como abandono.
        $agendaFutura = $this->crearAgenda($prof['professionalId'], '2099-01-01', $this->clinicaA);
        $slotFuturo = $this->crearSlot($agendaFutura, $prof['professionalId'], '2099-01-01', 1, $this->clinicaA);
        $this->crearCita([
            'patientId' => $pac1['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slotFuturo,
            'treatmentId' => $tNoShow,
            'clinicId' => $this->clinicaA,
            'status' => 'SCHEDULED',
        ]);

        // Abandono: tratamiento activo, 1 de 5 sesiones completadas, sin citas futuras activas
        $tAbandono = $this->crearTratamiento([
            'description' => 'Rehab hombro',
            'totalSessions' => 5,
            'patientId' => $pac2['patientId'],
            'prescribingProfessionalId' => $prof['professionalId'],
            'clinicId' => $this->clinicaA,
            'status' => 'ACTIVE',
            'startDate' => '2026-12-01',
        ]);
        $citaHecha = $this->crearCita([
            'patientId' => $pac2['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slot3,
            'treatmentId' => $tAbandono,
            'clinicId' => $this->clinicaA,
            'status' => 'COMPLETED',
        ]);
        $this->crearSesion($tAbandono, $citaHecha, 1, 'COMPLETED', '2026-12-10 10:00:00');

        // Dato en otra clínica (no debe verse para staff A)
        $profB = $this->crearProfesional('profb@test.com', $this->clinicaB, 'Beto', 'B', 'Kinesiología');
        $agendaB = $this->crearAgenda($profB['professionalId'], '2026-12-10', $this->clinicaB);
        $slotB = $this->crearSlot($agendaB, $profB['professionalId'], '2026-12-10', 1, $this->clinicaB);
        $this->crearCita([
            'patientId' => $pacB['patientId'],
            'professionalId' => $profB['professionalId'],
            'timeSlotId' => $slotB,
            'clinicId' => $this->clinicaB,
            'status' => 'NO_SHOW',
        ]);

        $this->getJson('/reports/absenteeism-abandonment')->assertStatus(401);
        $this->conToken($tokenPaciente)->getJson('/reports/absenteeism-abandonment')->assertStatus(403);

        $resp = $this->conToken($tokenStaffA)->getJson('/reports/absenteeism-abandonment');
        $resp->assertStatus(200);
        $items = $resp->json();
        $this->assertCount(2, $items); // 1 grupo NO_SHOW + 1 abandono (solo clínica A)

        $ausencia = collect($items)->firstWhere('tipoInasistencia', 'AUSENTE_SIN_AVISO');
        $abandono = collect($items)->firstWhere('tipoInasistencia', 'ABANDONO_TRATAMIENTO');

        $this->assertSame($pac1['patientId'], $ausencia['pacienteId']);
        $this->assertSame('Juan Pérez', $ausencia['nombrePaciente']);
        $this->assertSame('30111222', $ausencia['dni']);
        $this->assertSame('Registra 2 ausencia(s) sin aviso previo.', $ausencia['motivoODetalle']);
        $this->assertSame('2026-12-10', $ausencia['ultimaSesionFecha']);
        $this->assertSame(1, $ausencia['sesionesRealizadas']);
        $this->assertSame(10, $ausencia['totalSesionesProgramadas']);
        $this->assertSame('Lic. Ana García', $ausencia['profesionalAsignado']);
        $this->assertSame('Rehab rodilla', $ausencia['tratamientoNombre']);

        $this->assertSame($pac2['patientId'], $abandono['pacienteId']);
        $this->assertSame('ABANDONO_TRATAMIENTO', $abandono['tipoInasistencia']);
        $this->assertSame('Abandono prematuro: 1 de 5 sesiones realizadas sin alta médica.', $abandono['motivoODetalle']);
        $this->assertSame(1, $abandono['sesionesRealizadas']);
        $this->assertSame(5, $abandono['totalSesionesProgramadas']);

        // Admin global ve ambas clínicas.
        $admin = $this->conToken($tokenAdmin)->getJson('/reports/absenteeism-abandonment');
        $admin->assertStatus(200);
        $this->assertCount(3, $admin->json());

        // Filtro por professionalId.
        $soloProf = $this->conToken($tokenAdmin)->getJson('/reports/absenteeism-abandonment?professionalId='.$prof['professionalId']);
        $soloProf->assertStatus(200)->assertJsonCount(2);

        // Filtro de fechas excluye.
        $fuera = $this->conToken($tokenAdmin)->getJson('/reports/absenteeism-abandonment?fechaInicio=2026-12-11');
        $fuera->assertStatus(200)->assertJsonCount(0);

        // Alias.
        $this->conToken($tokenStaffA)->getJson('/reportes/absenteeism-abandonment')->assertStatus(200)->assertJsonCount(2);

        // Validación.
        $this->conToken($tokenAdmin)->getJson('/reports/absenteeism-abandonment?fechaInicio=mal')->assertStatus(400);
        $this->conToken($tokenAdmin)->getJson('/reports/absenteeism-abandonment?desconocido=1')->assertStatus(400);
    }

    public function test_ocupacion_agenda_y_resumen_tratamientos(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenStaffA = $this->token('staffA@test.com');

        $prof = $this->crearProfesional('prof@test.com', $this->clinicaA, 'Ana', 'García', 'Traumato');
        $pac = $this->crearPaciente('p1@test.com', $this->clinicaA, 'Juan', 'Pérez', '30111222');

        $agenda = $this->crearAgenda($prof['professionalId'], '2026-12-10', $this->clinicaA);
        $slot1 = $this->crearSlot($agenda, $prof['professionalId'], '2026-12-10', 2, $this->clinicaA); // capacidad 2
        $slot2 = $this->crearSlot($agenda, $prof['professionalId'], '2026-12-10', 1, $this->clinicaA); // capacidad 1

        $this->crearCita([
            'patientId' => $pac['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slot1,
            'clinicId' => $this->clinicaA,
            'status' => 'COMPLETED',
        ]);
        $this->crearCita([
            'patientId' => $pac['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slot2,
            'clinicId' => $this->clinicaA,
            'status' => 'SCHEDULED',
        ]);
        // cancelada no cuenta como reservada
        $this->crearCita([
            'patientId' => $pac['patientId'],
            'professionalId' => $prof['professionalId'],
            'timeSlotId' => $slot2,
            'clinicId' => $this->clinicaA,
            'status' => 'CANCELLED',
        ]);

        $resp = $this->conToken($tokenStaffA)->getJson('/reports/agenda-occupancy?fechaInicio=2026-12-01&fechaFin=2026-12-31');
        $resp->assertStatus(200)
            ->assertJsonPath('totalCuposOfrecidos', 3)
            ->assertJsonPath('cuposReservados', 2)
            ->assertJsonPath('cuposOciosos', 1)
            ->assertJsonPath('porcentajeOcupacion', 66.67)
            ->assertJsonPath('porcentajeOciosidad', 33.33)
            ->assertJsonPath('desglosePorKinesiologo.0.kinesiologoId', $prof['professionalId'])
            ->assertJsonPath('desglosePorKinesiologo.0.nombreCompleto', 'Ana García')
            ->assertJsonPath('desglosePorKinesiologo.0.especialidad', 'Traumato')
            ->assertJsonPath('desglosePorKinesiologo.0.turnosAsignados', 2)
            ->assertJsonPath('desglosePorKinesiologo.0.turnosCompletados', 1)
            ->assertJsonPath('desglosePorKinesiologo.0.turnosOciosos', 1)
            ->assertJsonPath('desglosePorKinesiologo.0.capacidadTotal', 3)
            ->assertJsonPath('desglosePorKinesiologo.0.porcentajeOcupacion', 66.67);

        // Tratamientos resumen.
        $this->crearTratamiento([
            'description' => 'A',
            'totalSessions' => 5,
            'patientId' => $pac['patientId'],
            'prescribingProfessionalId' => $prof['professionalId'],
            'clinicId' => $this->clinicaA,
            'status' => 'ACTIVE',
            'startDate' => '2026-12-01',
        ]);
        $this->crearTratamiento([
            'description' => 'B',
            'totalSessions' => 5,
            'patientId' => $pac['patientId'],
            'prescribingProfessionalId' => $prof['professionalId'],
            'clinicId' => $this->clinicaA,
            'status' => 'COMPLETED',
            'startDate' => '2026-12-01',
        ]);
        $this->crearTratamiento([
            'description' => 'C',
            'totalSessions' => 5,
            'patientId' => $pac['patientId'],
            'prescribingProfessionalId' => $prof['professionalId'],
            'clinicId' => $this->clinicaB,
            'status' => 'ACTIVE',
            'startDate' => '2026-12-01',
        ]);

        $resumen = $this->conToken($tokenStaffA)->getJson('/reports/treatment-status-summary');
        $resumen->assertStatus(200);
        $datos = collect($resumen->json())->keyBy('status');
        $this->assertSame(1, $datos['ACTIVE']['total']);
        $this->assertSame(1, $datos['COMPLETED']['total']);
        $this->assertEqualsWithDelta(50.0, $datos['ACTIVE']['porcentaje'], 0.01);

        // Admin ve global (incluye clínica B).
        $resumenAdmin = $this->conToken($tokenAdmin)->getJson('/reports/treatment-status-summary');
        $resumenAdmin->assertStatus(200);
        $datosAdmin = collect($resumenAdmin->json())->keyBy('status');
        $this->assertSame(2, $datosAdmin['ACTIVE']['total']);

        // alias
        $this->conToken($tokenStaffA)->getJson('/reportes/treatment-status-summary')->assertStatus(200);
    }
}
