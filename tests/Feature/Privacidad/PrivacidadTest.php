<?php

namespace Tests\Feature\Privacidad;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrivacidadTest extends TestCase
{
    use RefreshDatabase;

    private string $clinicaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinicaId = $this->crearClinica('Clínica A');
    }

    private function token(string $email): string
    {
        \Illuminate\Support\Facades\Cache::flush();

        return $this->iniciarSesion($email, 'Password1234')['access_token'];
    }

    private function conToken(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /**
     * @return array{userId: string, personId: string, patientId: string}
     */
    private function crearPacienteConDatos(string $email = 'paciente@test.com'): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '30111222',
            'birthDate' => '1990-05-10',
            'gender' => 'MALE',
            'phone' => '+5491112345678',
            'email' => $email,
            'address' => 'Calle 123',
            'emergencyContactName' => 'Ana',
            'emergencyContactPhone' => '+5491187654321',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $this->clinicaId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['userId' => (string) $usuario['id'], 'personId' => $personId, 'patientId' => $patientId];
    }

    public function test_export_paciente_admin_estructura_y_auditoria(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $datos = $this->crearPacienteConDatos();
        $professionalId = $this->crearProfesional();

        $appointmentId = (string) Str::uuid();
        DB::table('appointments')->insert([
            'id' => $appointmentId,
            'patientId' => $datos['patientId'],
            'professionalId' => $professionalId,
            'clinicId' => $this->clinicaId,
            'status' => 'COMPLETED',
            'createdAt' => now()->subDays(2),
            'updatedAt' => now(),
        ]);
        $treatmentId = (string) Str::uuid();
        DB::table('treatments')->insert([
            'id' => $treatmentId,
            'description' => 'Rehabilitación',
            'totalSessions' => 5,
            'patientId' => $datos['patientId'],
            'prescribingProfessionalId' => $professionalId,
            'clinicId' => $this->clinicaId,
            'status' => 'ACTIVE',
            'startDate' => '2026-12-01',
            'createdAt' => now()->subDays(3),
            'updatedAt' => now(),
        ]);
        $sessionId = (string) Str::uuid();
        DB::table('treatment_sessions')->insert([
            'id' => $sessionId,
            'treatmentId' => $treatmentId,
            'appointmentId' => $appointmentId,
            'sessionNumber' => 1,
            'status' => 'COMPLETED',
            'createdAt' => now()->subDay(),
            'updatedAt' => now(),
        ]);
        $noteId = (string) Str::uuid();
        DB::table('clinical_notes')->insert([
            'id' => $noteId,
            'patientId' => $datos['patientId'],
            'professionalId' => $professionalId,
            'clinicId' => $this->clinicaId,
            'content' => 'Nota clínica',
            'createdAt' => now()->subDay(),
            'updatedAt' => now(),
        ]);
        $historyId = (string) Str::uuid();
        DB::table('medical_histories')->insert([
            'id' => $historyId,
            'patientId' => $datos['patientId'],
            'diagnosis' => 'Lumbago',
            'createdAt' => now()->subDay(),
            'updatedAt' => now(),
        ]);

        $token = $this->token('admin@test.com');

        $this->getJson('/privacy/patients/'.$datos['patientId'].'/export')->assertStatus(401);

        $respuesta = $this->conToken($token)->getJson('/privacy/patients/'.$datos['patientId'].'/export');
        $respuesta->assertStatus(200)
            ->assertJsonPath('patient.id', $datos['patientId'])
            ->assertJsonPath('person.id', $datos['personId'])
            ->assertJsonPath('person.firstName', 'Juan')
            ->assertJsonPath('appointments.0.id', $appointmentId)
            ->assertJsonPath('treatments.0.id', $treatmentId)
            ->assertJsonPath('treatmentSessions.0.id', $sessionId)
            ->assertJsonPath('clinicalNotes.0.id', $noteId)
            ->assertJsonPath('medicalHistories.0.id', $historyId)
            ->assertJsonStructure([
                'exportedAt',
                'patient',
                'person',
                'appointments',
                'treatments',
                'treatmentSessions',
                'clinicalNotes',
                'medicalHistories',
            ]);
        $this->assertNotEmpty($respuesta->json('exportedAt'));

        // Orden createdAt DESC en appointments (dos citas).
        $segundaCita = (string) Str::uuid();
        DB::table('appointments')->insert([
            'id' => $segundaCita,
            'patientId' => $datos['patientId'],
            'professionalId' => $professionalId,
            'clinicId' => $this->clinicaId,
            'status' => 'SCHEDULED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $orden = $this->conToken($token)->getJson('/privacy/patients/'.$datos['patientId'].'/export');
        $orden->assertStatus(200)->assertJsonPath('appointments.0.id', $segundaCita);

        // Auditoría.
        $auditoria = DB::table('audit_logs')
            ->where('eventType', 'DATA_EXPORTED')
            ->orderBy('createdAt')
            ->first();
        $this->assertNotNull($auditoria);
        $meta = json_decode((string) $auditoria->metadata, true);
        $this->assertSame($datos['patientId'], $meta['patientId'] ?? null);
        $this->assertSame('patient', $meta['scope'] ?? null);

        // 404 si no existe; alias.
        $inexistente = (string) Str::uuid();
        $this->conToken($token)->getJson('/privacy/patients/'.$inexistente.'/export')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$inexistente.' no encontrado');
        $this->conToken($token)->getJson('/privacidad/patients/'.$datos['patientId'].'/export')
            ->assertStatus(200)
            ->assertJsonPath('patient.id', $datos['patientId']);
    }

    private function crearProfesional(): string
    {
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Prof',
            'lastName' => 'Test',
            'documentId' => (string) random_int(10000000, 99999999),
            'gender' => 'NOT_SPECIFIED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $id = (string) Str::uuid();
        DB::table('professionals')->insert([
            'id' => $id,
            'personId' => $personId,
            'specialty' => 'Kinesiología',
            'isActive' => true,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $id;
    }

    public function test_solo_admin_puede_exportar_y_anonimizar(): void
    {
        $datos = $this->crearPacienteConDatos();

        $this->crearUsuario('clinicadmin@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaId);
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);

        foreach (['clinicadmin@test.com', 'staff@test.com', 'paciente@test.com'] as $email) {
            $token = $this->token($email);
            $this->conToken($token)->getJson('/privacy/patients/'.$datos['patientId'].'/export')->assertStatus(403);
            $this->conToken($token)->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', [
                'confirm' => true,
            ])->assertStatus(403);
        }
    }

    public function test_anonimizar_exige_confirm_true_y_rechaza_campos_desconocidos(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->token('admin@test.com');
        $datos = $this->crearPacienteConDatos();

        $this->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', ['confirm' => true])->assertStatus(401);

        $this->conToken($token)->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', [])
            ->assertStatus(400);
        $this->conToken($token)->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', ['confirm' => false])
            ->assertStatus(400)
            ->assertJsonPath('message.0', 'confirm debe ser true para anonimizar');
        $this->conToken($token)->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', ['confirm' => 'si'])
            ->assertStatus(400);
        $this->conToken($token)->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', ['confirm' => 1])
            ->assertStatus(400);
        $this->conToken($token)->postJson('/privacy/patients/'.$datos['patientId'].'/anonymize', [
            'confirm' => true,
            'nivel' => 'PSEUDONIMIZACION',
        ])->assertStatus(400)
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);

        // Nada fue anonimizado.
        $this->assertDatabaseHas('persons', [
            'id' => $datos['personId'],
            'firstName' => 'Juan',
            'archivedAt' => null,
        ]);
    }

    public function test_anonimizar_paciente_actualiza_usuario_persona_paciente_y_tokens(): void
    {
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $tokenAdmin = $this->token('admin@test.com');
        $datos = $this->crearPacienteConDatos();
        $tokenPaciente = $this->token('paciente@test.com');

        // Tokens de refresco activo y ya revocado.
        $tokenActivoId = (string) Str::uuid();
        $tokenRevocadoId = (string) Str::uuid();
        $revocadoPrevio = now()->subDay();
        DB::table('refresh_tokens')->insert([
            [
                'id' => $tokenActivoId,
                'userId' => $datos['userId'],
                'tokenHash' => hash('sha256', 'activo'),
                'familyId' => (string) Str::uuid(),
                'expiresAt' => now()->addDays(7),
                'revokedAt' => null,
                'createdAt' => now(),
            ],
            [
                'id' => $tokenRevocadoId,
                'userId' => $datos['userId'],
                'tokenHash' => hash('sha256', 'revocado'),
                'familyId' => (string) Str::uuid(),
                'expiresAt' => now()->addDays(7),
                'revokedAt' => $revocadoPrevio,
                'createdAt' => now()->subDays(2),
            ],
        ]);
        DB::table('users')->where('id', $datos['userId'])->update([
            'activationTokenHash' => 'hash-activacion',
            'activationTokenExpiresAt' => now()->addDay(),
        ]);

        $respuesta = $this->conToken($tokenAdmin)->postJson(
            '/privacy/patients/'.$datos['patientId'].'/anonymize',
            ['confirm' => true],
        );
        $respuesta->assertStatus(200)
            ->assertJsonPath('anonymized', true)
            ->assertJsonPath('patientId', $datos['patientId']);

        $usuario = DB::table('users')->where('id', $datos['userId'])->first();
        $this->assertStringStartsWith('anon-', $usuario->email);
        $this->assertStringEndsWith('@anon.invalid', $usuario->email);
        $this->assertSame('', $usuario->passwordHash);
        $this->assertSame('INACTIVE', $usuario->status);
        $this->assertSame('PATIENT', $usuario->role);
        $this->assertSame('PATIENT', $usuario->roles);
        $this->assertSame(1, (int) $usuario->tokenVersion);
        $this->assertNull($usuario->activationTokenHash);
        $this->assertNull($usuario->activationTokenExpiresAt);

        $this->assertNotNull(DB::table('refresh_tokens')->where('id', $tokenActivoId)->value('revokedAt'));
        $this->assertEquals(
            $revocadoPrevio->format('Y-m-d H:i:s'),
            DB::table('refresh_tokens')->where('id', $tokenRevocadoId)->value('revokedAt'),
        );

        $persona = DB::table('persons')->where('id', $datos['personId'])->first();
        $this->assertSame('ANONIMIZADO', $persona->firstName);
        $this->assertSame('ANONIMIZADO', $persona->lastName);
        $this->assertStringStartsWith('ANON-', $persona->documentId);
        $this->assertNull($persona->birthDate);
        $this->assertSame('NOT_SPECIFIED', $persona->gender);
        $this->assertNull($persona->phone);
        $this->assertNull($persona->email);
        $this->assertNull($persona->address);
        $this->assertNull($persona->emergencyContactName);
        $this->assertNull($persona->emergencyContactPhone);
        $this->assertNotNull($persona->archivedAt);
        $this->assertSame($admin['id'], $persona->archivedByUserId);

        $paciente = DB::table('patients')->where('id', $datos['patientId'])->first();
        $this->assertNotNull($paciente->archivedAt);
        $this->assertSame($admin['id'], $paciente->archivedByUserId);

        // El token de acceso del paciente queda invalidado (usuario INACTIVE / tokenVersion).
        $this->conToken($tokenPaciente)->getJson('/auth/profile')->assertStatus(401);

        $auditoria = DB::table('audit_logs')->where('eventType', 'DATA_ANONYMIZED')->first();
        $this->assertNotNull($auditoria);
        $meta = json_decode((string) $auditoria->metadata, true);
        $this->assertSame($datos['patientId'], $meta['patientId'] ?? null);
        $this->assertSame($datos['personId'], $meta['personId'] ?? null);
    }

    public function test_anonimizar_inexistente_y_paciente_sin_usuario(): void
    {
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->token('admin@test.com');

        $inexistente = (string) Str::uuid();
        $this->conToken($token)->postJson('/privacy/patients/'.$inexistente.'/anonymize', ['confirm' => true])
            ->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$inexistente.' no encontrado');

        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Sin',
            'lastName' => 'Usuario',
            'documentId' => '99887766',
            'gender' => 'NOT_SPECIFIED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $this->clinicaId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $this->conToken($token)->postJson('/privacy/patients/'.$patientId.'/anonymize', ['confirm' => true])
            ->assertStatus(200)
            ->assertJsonPath('anonymized', true);
        $this->assertDatabaseHas('persons', [
            'id' => $personId,
            'firstName' => 'ANONIMIZADO',
            'archivedByUserId' => $admin['id'],
        ]);
        $this->assertDatabaseHas('patients', [
            'id' => $patientId,
            'archivedByUserId' => $admin['id'],
        ]);
    }
}
