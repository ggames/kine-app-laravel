<?php

namespace Tests\Feature\Tratamientos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TratamientosTest extends TestCase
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

    private function token(string $email, string $password = 'Password1234'): string
    {
        return $this->iniciarSesion($email, $password)['access_token'];
    }

    private function conToken(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /**
     * @param  array<int, string>  $roles
     * @return array{userId: string, personId: string, patientId: string}
     */
    private function crearPaciente(string $email, ?string $clinicId, array $roles = ['PATIENT']): array
    {
        $clinicId ??= $this->clinicaA;
        $usuario = $this->crearUsuario($email, 'Password1234', $roles, 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Paciente',
            'lastName' => 'Test',
            'documentId' => (string) random_int(10000000, 99999999),
            'gender' => 'NOT_SPECIFIED',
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
     * @param  array<int, string>  $roles
     * @return array{userId: string, personId: string, professionalId?: string}
     */
    private function crearProfesional(string $email, ?string $clinicId, array $roles = ['STAFF']): array
    {
        $clinicId ??= $this->clinicaA;
        $usuario = $this->crearUsuario($email, 'Password1234', $roles, 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Profesional',
            'lastName' => 'Test',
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
            'specialty' => 'Kinesiología',
            'isActive' => true,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return [
            'userId' => (string) $usuario['id'],
            'personId' => $personId,
            'professionalId' => $professionalId,
        ];
    }

    private function crearUsuarioStaff(string $email, ?string $clinicId, array $roles = ['STAFF']): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', $roles, 'ACTIVE', $clinicId);

        return ['userId' => (string) $usuario['id']];
    }

    private function crearUsuarioAdmin(string $email = 'admin@test.com'): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['ADMIN'], 'ACTIVE');

        return ['userId' => (string) $usuario['id']];
    }

    /**
     * @return array<string, mixed>
     */
    private function insertarTratamiento(
        string $patientId,
        ?string $professionalId,
        string $clinicId,
        int $totalSessions = 2,
        string $status = 'ACTIVE',
    ): string {
        $id = (string) Str::uuid();
        DB::table('treatments')->insert([
            'id' => $id,
            'description' => 'Rehabilitación',
            'totalSessions' => $totalSessions,
            'patientId' => $patientId,
            'prescribingProfessionalId' => $professionalId,
            'clinicId' => $clinicId,
            'status' => $status,
            'startDate' => '2026-12-01',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $id;
    }

    private function crearSlot(string $professionalId, ?string $clinicId = null): string
    {
        $id = (string) Str::uuid();
        DB::table('time_slots')->insert([
            'id' => $id,
            'professional_id' => $professionalId,
            'clinic_id' => $clinicId ?? $this->clinicaA,
            'date' => date('Y-m-d', strtotime('+2 days')),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'status' => 'AVAILABLE',
            'capacity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function insertarCitaConfirmada(
        string $patientId,
        string $professionalId,
        string $clinicId,
        ?string $treatmentId = null,
    ): string {
        $id = (string) Str::uuid();
        $slotId = $this->crearSlot($professionalId, $clinicId);
        DB::table('appointments')->insert([
            'id' => $id,
            'patientId' => $patientId,
            'professionalId' => $professionalId,
            'timeSlotId' => $slotId,
            'treatmentId' => $treatmentId,
            'clinicId' => $clinicId,
            'status' => 'CONFIRMED',
            'confirmedAt' => now(),
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $id;
    }

    public function test_admin_crea_tratamiento_con_relaciones_y_auditoria(): void
    {
        $this->crearUsuarioAdmin();
        $token = $this->token('admin@test.com');
        $paciente = $this->crearPaciente('paciente@test.com', $this->clinicaA);
        $profesional = $this->crearProfesional('prof@test.com', $this->clinicaA);

        $respuesta = $this->conToken($token)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'description' => 'Kinesioterapia lumbar',
            'totalSessions' => 10,
            'startDate' => '2026-12-01',
        ]);

        $respuesta->assertStatus(201)
            ->assertJsonPath('patientId', $paciente['patientId'])
            ->assertJsonPath('prescribingProfessionalId', $profesional['professionalId'])
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('description', 'Kinesioterapia lumbar')
            ->assertJsonPath('totalSessions', 10)
            ->assertJsonPath('status', 'ACTIVE')
            ->assertJsonPath('startDate', '2026-12-01')
            ->assertJsonPath('endDate', null)
            ->assertJsonPath('patient.person.id', $paciente['personId'])
            ->assertJsonPath('prescribingProfessional.person.id', $profesional['personId']);

        $id = (string) $respuesta->json('id');

        // Por defecto startDate = hoy y clinicId del paciente si no se envía.
        $pacienteB = $this->crearPaciente('paciente.b@test.com', $this->clinicaB);
        $otro = $this->conToken($token)->postJson('/treatments', [
            'patientId' => $pacienteB['patientId'],
            'professionalId' => $profesional['professionalId'],
            'description' => 'Hombro',
            'totalSessions' => 5,
        ]);
        $otro->assertStatus(201)
            ->assertJsonPath('clinicId', $this->clinicaB)
            ->assertJsonPath('startDate', now()->format('Y-m-d'));

        $this->assertDatabaseHas('audit_logs', [
            'eventType' => 'TREATMENT_CREATED',
            'actorUserId' => $this->usuarioPorEmail('admin@test.com'),
            'clinicId' => $this->clinicaA,
        ]);
        $metadata = DB::table('audit_logs')
            ->where('eventType', 'TREATMENT_CREATED')
            ->where('clinicId', $this->clinicaA)
            ->value('metadata');
        $metadatos = json_decode((string) $metadata, true);
        $this->assertSame($id, $metadatos['treatmentId'] ?? null);
        $this->assertSame($paciente['patientId'], $metadatos['patientId'] ?? null);
        $this->assertSame(10, $metadatos['totalSessions'] ?? null);
    }

    private function usuarioPorEmail(string $email): string
    {
        return (string) DB::table('users')->where('email', $email)->value('id');
    }

    public function test_profesional_solo_crea_para_si_mismo_y_si_es_tratante(): void
    {
        $paciente = $this->crearPaciente('paciente@test.com', $this->clinicaA);
        $prof1 = $this->crearProfesional('prof1@test.com', $this->clinicaA);
        $prof2 = $this->crearProfesional('prof2@test.com', $this->clinicaA);
        $token1 = $this->token('prof1@test.com');

        // Sin relación previa con el paciente no puede escribir en su historia.
        $this->conToken($token1)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $prof1['professionalId'],
            'description' => 'Sin cita previa',
            'totalSessions' => 3,
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$paciente['patientId'].' no encontrado');

        // Con una cita previa pasa a ser profesional tratante.
        $this->insertarCitaConfirmada($paciente['patientId'], $prof1['professionalId'], $this->clinicaA);

        // A nombre de otro profesional → 400.
        $this->conToken($token1)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $prof2['professionalId'],
            'description' => 'Ajeno',
            'totalSessions' => 3,
        ])->assertStatus(400)
            ->assertJsonPath('message', 'No se puede crear un tratamiento a nombre de otro profesional');

        // A nombre propio → 201.
        $creado = $this->conToken($token1)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $prof1['professionalId'],
            'description' => 'Propio',
            'totalSessions' => 3,
            'clinicId' => $this->clinicaA,
        ]);
        $creado->assertStatus(201)
            ->assertJsonPath('prescribingProfessionalId', $prof1['professionalId']);
    }

    public function test_listado_por_rol_scope_paginacion_y_paciente(): void
    {
        $this->crearUsuarioAdmin();
        $tokenAdmin = $this->token('admin@test.com');

        $pacienteA = $this->crearPaciente('paciente.a@test.com', $this->clinicaA);
        $pacienteB = $this->crearPaciente('paciente.b@test.com', $this->clinicaB);
        $profA = $this->crearProfesional('prof.a@test.com', $this->clinicaA);
        $profB = $this->crearProfesional('prof.b@test.com', $this->clinicaB);

        $tratA = $this->insertarTratamiento($pacienteA['patientId'], $profA['professionalId'], $this->clinicaA);
        $tratB = $this->insertarTratamiento($pacienteB['patientId'], $profB['professionalId'], $this->clinicaB);
        $this->insertarTratamiento($pacienteA['patientId'], $profB['professionalId'], $this->clinicaA);

        // ADMIN ve todos o filtra por X-Clinic-Id.
        $todos = $this->conToken($tokenAdmin)->getJson('/treatments');
        $todos->assertStatus(200);
        $this->assertCount(3, $todos->json());

        $soloA = $this->conToken($tokenAdmin)
            ->withHeader('X-Clinic-Id', $this->clinicaA)
            ->getJson('/treatments');
        $this->flushHeaders();
        $soloA->assertStatus(200);
        $idsA = array_column($soloA->json(), 'id');
        sort($idsA);
        $this->assertCount(2, $idsA);
        $this->assertNotContains($tratB, $idsA);

        // Profesional A sólo ve los que prescribe él.
        $tokenProfA = $this->token('prof.a@test.com');
        $propios = $this->conToken($tokenProfA)->getJson('/treatments');
        $propios->assertStatus(200);
        $this->assertSame([$tratA], array_column($propios->json(), 'id'));
        $this->assertSame($propios->json(), $this->conToken($tokenProfA)->getJson('/treatments/my')->json());

        // Pingüino al intentar otra clínica → 403.
        $this->conToken($tokenProfA)
            ->withHeader('X-Clinic-Id', $this->clinicaB)
            ->getJson('/treatments')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');
        $this->flushHeaders();

        // Staff no profesional ve por clínica del scope.
        $this->crearUsuarioStaff('staff@test.com', $this->clinicaA);
        $tokenStaff = $this->token('staff@test.com');
        $staffList = $this->conToken($tokenStaff)->getJson('/treatments');
        $staffList->assertStatus(200);
        $this->assertCount(2, $staffList->json());
        $staffList->assertJsonFragment(['id' => $tratA]);
        $staffList->assertJsonMissing(['id' => $tratB]);

        // Paciente A sólo ve los suyos, paginados si se pide.
        $tokenPacA = $this->token('paciente.a@test.com');
        $mias = $this->conToken($tokenPacA)->getJson('/treatments/my');
        $mias->assertStatus(200);
        $this->assertCount(2, $mias->json());

        $paginado = $this->conToken($tokenPacA)->getJson('/treatments?page=1&limit=1');
        $paginado->assertStatus(200)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.limit', 1)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.pageCount', 2)
            ->assertJsonPath('meta.hasNext', true)
            ->assertJsonPath('meta.hasPrevious', false);

        // Paciente sin registro de paciente.
        $this->crearUsuario('huerfano@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaA);
        $tokenHuerfano = $this->token('huerfano@test.com');
        $vacio = $this->conToken($tokenHuerfano)->getJson('/treatments');
        $vacio->assertStatus(200);
        $this->assertSame([], $vacio->json());

        $vacioPag = $this->conToken($tokenHuerfano)->getJson('/treatments?page=1');
        $vacioPag->assertStatus(200)
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.limit', 20);
    }

    public function test_detalle_sesiones_y_control_de_acceso(): void
    {
        $pacienteA = $this->crearPaciente('paciente.a@test.com', $this->clinicaA);
        $pacienteB = $this->crearPaciente('paciente.b@test.com', $this->clinicaA);
        $profA = $this->crearProfesional('prof.a@test.com', $this->clinicaA);
        $tratamiento = $this->insertarTratamiento($pacienteA['patientId'], $profA['professionalId'], $this->clinicaA);

        // Dos sesiones insertadas en orden invertido.
        foreach ([2, 1] as $numero) {
            DB::table('treatment_sessions')->insert([
                'id' => (string) Str::uuid(),
                'treatmentId' => $tratamiento,
                'appointmentId' => (string) Str::uuid(),
                'sessionNumber' => $numero,
                'status' => 'COMPLETED',
                'notes' => 'Sesión '.$numero,
                'completedAt' => now(),
                'createdAt' => now(),
                'updatedAt' => now(),
            ]);
        }

        $tokenA = $this->token('paciente.a@test.com');
        $this->conToken($tokenA)->getJson('/treatments/'.$tratamiento)
            ->assertStatus(200)
            ->assertJsonPath('id', $tratamiento)
            ->assertJsonPath('patient.id', $pacienteA['patientId'])
            ->assertJsonPath('patient.person.id', $pacienteA['personId'])
            ->assertJsonPath('prescribingProfessional.id', $profA['professionalId']);

        $sesiones = $this->conToken($tokenA)->getJson('/treatments/'.$tratamiento.'/sessions');
        $sesiones->assertStatus(200);
        $this->assertSame([1, 2], array_column($sesiones->json(), 'sessionNumber'));

        // Alias deprecado /tratamientos.
        $this->conToken($tokenA)->getJson('/tratamientos/'.$tratamiento)
            ->assertStatus(200)
            ->assertJsonPath('id', $tratamiento);

        // Paciente ajeno → 404.
        $tokenB = $this->token('paciente.b@test.com');
        $this->conToken($tokenB)->getJson('/treatments/'.$tratamiento)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$pacienteA['patientId'].' no encontrado');
        $this->conToken($tokenB)->getJson('/treatments/'.$tratamiento.'/sessions')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$pacienteA['patientId'].' no encontrado');

        // Tratamiento inexistente → 404.
        $inexistente = (string) Str::uuid();
        $this->conToken($tokenA)->getJson('/treatments/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Tratamiento '.$inexistente.' no encontrado');
    }

    public function test_validacion_autenticacion_y_roles(): void
    {
        $paciente = $this->crearPaciente('paciente@test.com', $this->clinicaA);
        $profesional = $this->crearProfesional('prof@test.com', $this->clinicaA);

        $this->getJson('/treatments')->assertStatus(401);
        $this->postJson('/treatments', [])->assertStatus(401);

        $tokenPaciente = $this->token('paciente@test.com');
        $this->conToken($tokenPaciente)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'description' => 'X',
            'totalSessions' => 1,
        ])->assertStatus(403);

        $this->crearUsuarioAdmin();
        $tokenAdmin = $this->token('admin@test.com');

        $this->conToken($tokenAdmin)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'description' => 'X',
            'totalSessions' => 0,
        ])->assertStatus(400);

        $this->conToken($tokenAdmin)->postJson('/treatments', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'description' => 'X',
            'totalSessions' => 2,
            'status' => 'ACTIVE',
        ])->assertStatus(400);

        $this->conToken($tokenAdmin)->postJson('/treatments', [
            'patientId' => (string) Str::uuid(),
            'professionalId' => $profesional['professionalId'],
            'description' => 'X',
            'totalSessions' => 2,
        ])->assertStatus(400)
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);

        // No existe PATCH.
        $this->conToken($tokenAdmin)->patchJson('/treatments/'.(string) Str::uuid(), [])->assertStatus(405);
    }

    private function completarCita(string $token, string $citaId, ?string $notas = null): TestResponse
    {
        return $this->conToken($token)->patchJson('/appointments/'.$citaId.'/complete', $notas === null ? [] : ['notes' => $notas]);
    }

    public function test_completar_cita_registra_sesiones_y_completa_tratamiento(): void
    {
        $paciente = $this->crearPaciente('paciente@test.com', $this->clinicaA);
        $profesional = $this->crearProfesional('prof@test.com', $this->clinicaA);
        $token = $this->token('prof@test.com');
        $tratamiento = $this->insertarTratamiento(
            $paciente['patientId'],
            $profesional['professionalId'],
            $this->clinicaA,
            2,
        );

        // Primera sesión.
        $cita1 = $this->insertarCitaConfirmada($paciente['patientId'], $profesional['professionalId'], $this->clinicaA, $tratamiento);
        $this->completarCita($token, $cita1, 'Primera')->assertStatus(200);

        $this->assertDatabaseHas('treatment_sessions', [
            'treatmentId' => $tratamiento,
            'appointmentId' => $cita1,
            'sessionNumber' => 1,
            'status' => 'COMPLETED',
            'notes' => 'Primera',
        ]);
        $this->assertDatabaseHas('treatments', [
            'id' => $tratamiento,
            'status' => 'ACTIVE',
            'endDate' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'eventType' => 'APPOINTMENT_COMPLETED',
            'actorUserId' => $this->usuarioPorEmail('prof@test.com'),
        ]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'TREATMENT_SESSION_COMPLETED']);
        $this->assertDatabaseMissing('audit_logs', ['eventType' => 'TREATMENT_COMPLETED']);

        // Segunda sesión completa el tratamiento.
        $cita2 = $this->insertarCitaConfirmada($paciente['patientId'], $profesional['professionalId'], $this->clinicaA, $tratamiento);
        $this->completarCita($token, $cita2, 'Segunda')->assertStatus(200);

        $this->assertDatabaseHas('treatment_sessions', [
            'treatmentId' => $tratamiento,
            'appointmentId' => $cita2,
            'sessionNumber' => 2,
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseHas('treatments', [
            'id' => $tratamiento,
            'status' => 'COMPLETED',
            'endDate' => now()->format('Y-m-d'),
        ]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'TREATMENT_COMPLETED']);

        // Tercera cita: tratamiento no activo → 409 y la cita no se completa.
        $cita3 = $this->insertarCitaConfirmada($paciente['patientId'], $profesional['professionalId'], $this->clinicaA, $tratamiento);
        $this->completarCita($token, $cita3)->assertStatus(409)
            ->assertJsonPath('message', 'El tratamiento no está activo');
        $this->assertDatabaseHas('appointments', ['id' => $cita3, 'status' => 'CONFIRMED']);
        $this->assertDatabaseMissing('treatment_sessions', ['appointmentId' => $cita3]);
    }

    public function test_no_puede_exceder_el_maximo_de_sesiones(): void
    {
        $paciente = $this->crearPaciente('paciente@test.com', $this->clinicaA);
        $profesional = $this->crearProfesional('prof@test.com', $this->clinicaA);
        $token = $this->token('prof@test.com');
        $tratamiento = $this->insertarTratamiento(
            $paciente['patientId'],
            $profesional['professionalId'],
            $this->clinicaA,
            1,
        );

        DB::table('treatment_sessions')->insert([
            'id' => (string) Str::uuid(),
            'treatmentId' => $tratamiento,
            'appointmentId' => (string) Str::uuid(),
            'sessionNumber' => 1,
            'status' => 'COMPLETED',
            'completedAt' => now(),
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $cita = $this->insertarCitaConfirmada($paciente['patientId'], $profesional['professionalId'], $this->clinicaA, $tratamiento);
        $this->completarCita($token, $cita)->assertStatus(409)
            ->assertJsonPath('message', 'El tratamiento ya alcanzó el máximo de sesiones');
        $this->assertDatabaseHas('appointments', ['id' => $cita, 'status' => 'CONFIRMED']);
        $this->assertSame(1, DB::table('treatment_sessions')->where('treatmentId', $tratamiento)->count());
    }
}
