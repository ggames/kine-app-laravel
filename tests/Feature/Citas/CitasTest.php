<?php

namespace Tests\Feature\Citas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CitasTest extends TestCase
{
    use RefreshDatabase;

    private string $clinicaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinicaId = $this->crearClinica('Clínica Citas');
    }

    /**
     * @return array{userId: string, personId: string, patientId: string, email: string}
     */
    private function crearUsuarioPaciente(string $email, ?string $clinicaId = null, ?string $documento = null): array
    {
        $clinicaId ??= $this->clinicaId;
        $usuario = $this->crearUsuario($email, 'Password1234', ['PATIENT'], 'ACTIVE', $clinicaId);
        $personId = (string) Str::uuid();
        $documento ??= (string) random_int(10000000, 99999999);

        \Illuminate\Support\Facades\DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Paciente',
            'lastName' => 'Test',
            'documentId' => $documento,
            'gender' => 'NOT_SPECIFIED',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $patientId = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $clinicaId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return [
            'userId' => (string) $usuario['id'],
            'personId' => $personId,
            'patientId' => $patientId,
            'email' => $email,
        ];
    }

    /**
     * @return array{userId: string, personId: string, professionalId: string, email: string}
     */
    private function crearUsuarioProfesional(string $email, ?string $clinicaId = null): array
    {
        $clinicaId ??= $this->clinicaId;
        $usuario = $this->crearUsuario($email, 'Password1234', ['STAFF'], 'ACTIVE', $clinicaId);
        $personId = (string) Str::uuid();

        \Illuminate\Support\Facades\DB::table('persons')->insert([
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
        \Illuminate\Support\Facades\DB::table('professionals')->insert([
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
            'email' => $email,
        ];
    }

    private function crearSlot(
        string $professionalId,
        ?string $clinicaId = null,
        ?string $fecha = null,
        string $inicio = '09:00:00',
        string $fin = '10:00:00',
        int $capacidad = 1,
        string $estado = 'AVAILABLE',
    ): string {
        $id = (string) Str::uuid();

        \Illuminate\Support\Facades\DB::table('time_slots')->insert([
            'id' => $id,
            'professional_id' => $professionalId,
            'clinic_id' => $clinicaId ?? $this->clinicaId,
            'date' => $fecha ?? date('Y-m-d', strtotime('+3 days')),
            'start_time' => $inicio,
            'end_time' => $fin,
            'status' => $estado,
            'capacity' => $capacidad,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function tokenPara(string $email): string
    {
        return $this->iniciarSesion($email, 'Password1234')['access_token'];
    }

    private function conToken(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_paciente_crea_cita_con_su_propio_perfil(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-cita@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-cita@test.com');
        $fecha = date('Y-m-d', strtotime('+3 days'));
        $slotId = $this->crearSlot($profesional['professionalId'], null, $fecha);

        $token = $this->tokenPara($paciente['email']);

        $respuesta = $this->conToken($token)->postJson('/appointments', [
            'timeSlotId' => $slotId,
            'patientId' => (string) Str::uuid(),
        ]);

        $respuesta->assertStatus(201)
            ->assertJsonPath('patientId', $paciente['patientId'])
            ->assertJsonPath('professionalId', $profesional['professionalId'])
            ->assertJsonPath('timeSlotId', $slotId)
            ->assertJsonPath('clinicId', $this->clinicaId)
            ->assertJsonPath('status', 'SCHEDULED')
            ->assertJsonPath('appointmentDate', $fecha)
            ->assertJsonPath('timeSlot.id', $slotId);

        $this->assertDatabaseHas('appointments', [
            'id' => $respuesta->json('id'),
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'timeSlotId' => $slotId,
            'status' => 'SCHEDULED',
        ]);

        $this->assertDatabaseHas('time_slots', [
            'id' => $slotId,
            'status' => 'BOOKED',
        ]);
    }

    public function test_crear_cita_requiere_autenticacion(): void
    {
        $this->postJson('/appointments', [
            'timeSlotId' => (string) Str::uuid(),
        ])->assertStatus(401);
    }

    public function test_respeta_idempotency_key_en_creacion(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-idem@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-idem@test.com');
        $slot = $this->crearSlot($profesional['professionalId']);

        $token = $this->tokenPara($paciente['email']);
        $cuerpo = ['timeSlotId' => $slot, 'notes' => 'primera'];

        $primera = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'idem-cita-1',
        ])->postJson('/appointments', $cuerpo);
        $primera->assertStatus(201);
        $id = (string) $primera->json('id');

        $segunda = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'idem-cita-1',
        ])->postJson('/appointments', $cuerpo);
        $segunda->assertStatus(201)->assertJsonPath('id', $id);

        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseHas('time_slots', ['id' => $slot, 'status' => 'BOOKED']);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Idempotency-Key' => 'idem-cita-1',
        ])->postJson('/appointments', ['timeSlotId' => $slot, 'notes' => 'otra'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Idempotency-Key ya utilizada con un payload diferente');
    }

    public function test_rechaza_idempotency_key_demasiado_larga(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-idem-larga@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-idem-larga@test.com');
        $slot = $this->crearSlot($profesional['professionalId']);
        $token = $this->tokenPara($paciente['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('Idempotency-Key', str_repeat('a', 129))
            ->postJson('/appointments', ['timeSlotId' => $slot])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Idempotency-Key excede 128 caracteres');
    }

    public function test_rechaza_turno_de_otra_clinica(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-clinica@test.com');
        $otraClinica = $this->crearClinica('Clínica Otra');
        $profesionalOtra = $this->crearUsuarioProfesional('prof-otra@test.com', $otraClinica);
        $slotAjeno = $this->crearSlot($profesionalOtra['professionalId'], $otraClinica);

        $token = $this->tokenPara($paciente['email']);

        $this->conToken($token)->postJson('/appointments', [
            'timeSlotId' => $slotAjeno,
        ])->assertStatus(400)
            ->assertJsonPath('message', 'El turno no pertenece a la clínica indicada');

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_rechaza_cita_duplicada_en_el_mismo_dia(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-dup@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-dup@test.com');
        $fecha = date('Y-m-d', strtotime('+3 days'));
        $slotUno = $this->crearSlot($profesional['professionalId'], null, $fecha, '09:00:00', '10:00:00', 2);
        $slotDos = $this->crearSlot($profesional['professionalId'], null, $fecha, '11:00:00', '12:00:00', 2);

        $token = $this->tokenPara($paciente['email']);

        $this->conToken($token)->postJson('/appointments', ['timeSlotId' => $slotUno])
            ->assertStatus(201);

        $this->conToken($token)->postJson('/appointments', ['timeSlotId' => $slotDos])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONFLICT')
            ->assertJsonPath('message', "El paciente ya posee un turno registrado para el día {$fecha}");
    }

    public function test_rechaza_por_capacidad_excedida(): void
    {
        $pacienteUno = $this->crearUsuarioPaciente('paciente-cap1@test.com');
        $pacienteDos = $this->crearUsuarioPaciente('paciente-cap2@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-cap@test.com');
        $slot = $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+4 days')), '09:00:00', '10:00:00', 1);

        $tokenUno = $this->tokenPara($pacienteUno['email']);
        $this->conToken($tokenUno)->postJson('/appointments', ['timeSlotId' => $slot])
            ->assertStatus(201);

        $tokenDos = $this->tokenPara($pacienteDos['email']);
        $this->conToken($tokenDos)->postJson('/appointments', ['timeSlotId' => $slot])
            ->assertStatus(409)
            ->assertJsonPath('message', 'El turno solicitado alcanzó su capacidad máxima (1)');
    }

    public function test_lista_citas_con_scope_de_clinica_y_filtros(): void
    {
        $pacienteA = $this->crearUsuarioPaciente('paciente-lista-a@test.com');
        $pacienteB = $this->crearUsuarioPaciente('paciente-lista-b@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-lista@test.com');
        $otraClinica = $this->crearClinica('Clínica B');
        $profesionalB = $this->crearUsuarioProfesional('prof-lista-b@test.com', $otraClinica);
        $pacienteBClinica = $this->crearUsuarioPaciente('paciente-lista-c@test.com', $otraClinica);

        $slotA = $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+5 days')));
        $slotB = $this->crearSlot($profesionalB['professionalId'], $otraClinica, date('Y-m-d', strtotime('+6 days')));

        $admin = $this->crearUsuario('admin-lista@test.com', 'Password1234', ['ADMIN']);
        $tokenAdmin = $this->tokenPara($admin['email']);

        $this->conToken($tokenAdmin)->postJson('/appointments', [
            'patientId' => $pacienteA['patientId'],
            'timeSlotId' => $slotA,
        ])->assertStatus(201);
        $this->conToken($tokenAdmin)->postJson('/appointments', [
            'patientId' => $pacienteB['patientId'],
            'timeSlotId' => $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+5 days')), '11:00:00', '12:00:00'),
        ])->assertStatus(201);
        $this->conToken($tokenAdmin)->postJson('/appointments', [
            'patientId' => $pacienteBClinica['patientId'],
            'timeSlotId' => $slotB,
            'clinicId' => $otraClinica,
        ])->assertStatus(201);

        $staff = $this->crearUsuario('staff-lista@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $tokenStaff = $this->tokenPara($staff['email']);

        $respuesta = $this->conToken($tokenStaff)->getJson('/appointments');
        $respuesta->assertStatus(200)
            ->assertJsonPath('total', 2);

        $clinicas = array_unique(array_column($respuesta->json('data'), 'clinicId'));
        $this->assertSame([$this->clinicaId], array_values($clinicas));

        $filtrada = $this->conToken($tokenStaff)
            ->getJson('/appointments?patientId='.$pacienteB['patientId']);
        $filtrada->assertStatus(200)->assertJsonPath('total', 1);
        $this->assertSame($pacienteB['patientId'], $filtrada->json('data.0.patientId'));

        $this->conToken($tokenStaff)
            ->withHeader('X-Clinic-Id', $otraClinica)
            ->getJson('/appointments')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');

        $this->flushHeaders();

        $tokenPaciente = $this->tokenPara($pacienteA['email']);
        $this->conToken($tokenPaciente)->getJson('/appointments')->assertStatus(403);
    }

    public function test_muestra_cita_y_restringe_por_ubicacion(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-show@test.com');
        $otroPaciente = $this->crearUsuarioPaciente('paciente-show-otro@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-show@test.com');
        $slot = $this->crearSlot($profesional['professionalId']);

        $tokenPaciente = $this->tokenPara($paciente['email']);
        $creada = $this->conToken($tokenPaciente)->postJson('/appointments', ['timeSlotId' => $slot]);
        $creada->assertStatus(201);
        $id = (string) $creada->json('id');

        $this->conToken($tokenPaciente)->getJson('/appointments/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id);

        $tokenOtro = $this->tokenPara($otroPaciente['email']);
        $this->conToken($tokenOtro)->getJson('/appointments/'.$id)
            ->assertStatus(404)
            ->assertJsonPath('message', "Cita {$id} no encontrada");
    }

    public function test_mis_citas_incluye_paciente_y_profesional(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-mias@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-mias@test.com');
        $slot = $this->crearSlot($profesional['professionalId']);

        $tokenPaciente = $this->tokenPara($paciente['email']);
        $creada = $this->conToken($tokenPaciente)->postJson('/appointments', ['timeSlotId' => $slot]);
        $creada->assertStatus(201);
        $id = (string) $creada->json('id');

        $respuesta = $this->conToken($tokenPaciente)->getJson('/appointments/my');
        $respuesta->assertStatus(200);
        $this->assertSame([$id], array_column($respuesta->json(), 'id'));

        $alias = $this->conToken($tokenPaciente)->getJson('/appointments/my-appointments');
        $alias->assertStatus(200);
        $this->assertSame([$id], array_column($alias->json(), 'id'));

        $tokenProfesional = $this->tokenPara($profesional['email']);
        $respuestaProfesional = $this->conToken($tokenProfesional)->getJson('/appointments/my');
        $respuestaProfesional->assertStatus(200);
        $this->assertSame([$id], array_column($respuestaProfesional->json(), 'id'));
    }

    public function test_confirma_y_completa_cita_registrando_sesion_de_tratamiento(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-completa@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-completa@test.com');
        $slot = $this->crearSlot($profesional['professionalId']);

        $tratamientoId = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('treatments')->insert([
            'id' => $tratamientoId,
            'description' => 'Rehabilitación rodilla',
            'totalSessions' => 2,
            'patientId' => $paciente['patientId'],
            'clinicId' => $this->clinicaId,
            'status' => 'ACTIVE',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $token = $this->tokenPara($profesional['email']);

        $creada = $this->conToken($token)->postJson('/appointments', [
            'patientId' => $paciente['patientId'],
            'timeSlotId' => $slot,
            'treatmentId' => $tratamientoId,
        ]);
        $creada->assertStatus(201);
        $id = (string) $creada->json('id');

        $this->conToken($token)->patchJson('/appointments/'.$id.'/confirm')
            ->assertStatus(200)
            ->assertJsonPath('status', 'CONFIRMED')
            ->assertJsonPath('confirmedAt', fn ($valor) => $valor !== null);

        $completada = $this->conToken($token)->patchJson('/appointments/'.$id.'/complete', [
            'notes' => 'Sesión realizada sin complicaciones',
        ]);

        $completada->assertStatus(200)
            ->assertJsonPath('status', 'COMPLETED')
            ->assertJsonPath('completedAt', fn ($valor) => $valor !== null)
            ->assertJsonPath('notes', 'Sesión realizada sin complicaciones')
            ->assertJsonPath('attendedByProfessionalId', $profesional['professionalId']);

        $this->assertDatabaseHas('treatment_sessions', [
            'treatmentId' => $tratamientoId,
            'appointmentId' => $id,
            'sessionNumber' => 1,
            'status' => 'COMPLETED',
        ]);

        $this->conToken($token)->patchJson('/appointments/'.$id.'/cancel', ['reason' => 'Tarde'])
            ->assertStatus(409)
            ->assertJsonPath('message', "No se puede cambiar el turno del estado 'COMPLETED' a 'CANCELLED'");
    }

    public function test_marca_cita_como_ausente(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-ausente@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-ausente@test.com');
        $slot = $this->crearSlot($profesional['professionalId']);

        $token = $this->tokenPara($profesional['email']);
        $creada = $this->conToken($token)->postJson('/appointments', [
            'patientId' => $paciente['patientId'],
            'timeSlotId' => $slot,
        ]);
        $id = (string) $creada->json('id');

        $this->conToken($token)->patchJson('/appointments/'.$id.'/no-show')
            ->assertStatus(200)
            ->assertJsonPath('status', 'NO_SHOW')
            ->assertJsonPath('noShowAt', fn ($valor) => $valor !== null);

        $this->assertDatabaseHas('time_slots', [
            'id' => $slot,
            'status' => 'AVAILABLE',
        ]);
    }

    public function test_paciente_cancela_fuera_de_la_ventana(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-cancela@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-cancela@test.com');
        $slot = $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+5 days')));

        $token = $this->tokenPara($paciente['email']);
        $creada = $this->conToken($token)->postJson('/appointments', ['timeSlotId' => $slot]);
        $id = (string) $creada->json('id');

        $this->conToken($token)->patchJson('/appointments/'.$id.'/cancel', [
            'reason' => 'Viaje programado',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'CANCELLED')
            ->assertJsonPath('cancellationReason', 'Viaje programado')
            ->assertJsonPath('cancelledByUserId', $paciente['userId'])
            ->assertJsonPath('cancelledAt', fn ($valor) => $valor !== null);

        $this->assertDatabaseHas('time_slots', [
            'id' => $slot,
            'status' => 'AVAILABLE',
        ]);
    }

    public function test_paciente_no_puede_cancelar_dentro_de_la_ventana(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-ventana@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-ventana@test.com');

        $inicio = time() + (2 * 3600);
        $slot = $this->crearSlot(
            $profesional['professionalId'],
            null,
            date('Y-m-d', $inicio),
            date('H:i:s', $inicio),
            date('H:i:s', $inicio + 3600),
        );

        $token = $this->tokenPara($paciente['email']);
        $creada = $this->conToken($token)->postJson('/appointments', ['timeSlotId' => $slot]);
        $creada->assertStatus(201);
        $id = (string) $creada->json('id');

        $this->conToken($token)->patchJson('/appointments/'.$id.'/cancel')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Solo se puede cancelar o reprogramar con al menos 24 horas de anticipación');
    }

    public function test_paciente_reprograma_cita_a_nuevo_turno(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-reprog@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-reprog@test.com');
        $slotOriginal = $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+5 days')));
        $slotNuevo = $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+6 days')), '10:00:00', '11:00:00');

        $token = $this->tokenPara($paciente['email']);
        $creada = $this->conToken($token)->postJson('/appointments', ['timeSlotId' => $slotOriginal]);
        $id = (string) $creada->json('id');

        $this->conToken($token)->patchJson('/appointments/'.$id.'/reschedule', [
            'timeSlotId' => $slotNuevo,
            'reason' => 'Cambio de fecha',
        ])->assertStatus(200)
            ->assertJsonPath('timeSlotId', $slotNuevo)
            ->assertJsonPath('status', 'SCHEDULED')
            ->assertJsonPath('rescheduledAt', fn ($valor) => $valor !== null)
            ->assertJsonPath('rescheduledByUserId', $paciente['userId']);

        $this->assertDatabaseHas('time_slots', [
            'id' => $slotOriginal,
            'status' => 'AVAILABLE',
        ]);
        $this->assertDatabaseHas('time_slots', [
            'id' => $slotNuevo,
            'status' => 'BOOKED',
        ]);
    }

    public function test_reprogramar_dentro_de_la_ventana_es_rechazado(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-reprog-ventana@test.com');
        $profesional = $this->crearUsuarioProfesional('prof-reprog-ventana@test.com');

        $inicio = time() + (3 * 3600);
        $slotCercano = $this->crearSlot(
            $profesional['professionalId'],
            null,
            date('Y-m-d', $inicio),
            date('H:i:s', $inicio),
            date('H:i:s', $inicio + 3600),
        );
        $slotFuturo = $this->crearSlot($profesional['professionalId'], null, date('Y-m-d', strtotime('+6 days')));

        $token = $this->tokenPara($paciente['email']);
        $creada = $this->conToken($token)->postJson('/appointments', ['timeSlotId' => $slotCercano]);
        $creada->assertStatus(201);
        $id = (string) $creada->json('id');

        $this->conToken($token)->patchJson('/appointments/'.$id.'/reschedule', [
            'timeSlotId' => $slotFuturo,
        ])->assertStatus(400)
            ->assertJsonPath('message', 'Solo se puede cancelar o reprogramar con al menos 24 horas de anticipación');
    }

    public function test_cita_inexistente_devuelve_404(): void
    {
        $paciente = $this->crearUsuarioPaciente('paciente-404@test.com');
        $token = $this->tokenPara($paciente['email']);
        $id = (string) Str::uuid();

        $this->conToken($token)->getJson('/appointments/'.$id)
            ->assertStatus(404)
            ->assertJsonPath('code', 'NOT_FOUND')
            ->assertJsonPath('message', "Cita {$id} no encontrada");
    }
}
