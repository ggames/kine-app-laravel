<?php

namespace Tests\Feature\HistoriasClinicas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HistoriasClinicasTest extends TestCase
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
    private function crearPaciente(string $email, ?string $clinicId = null): array
    {
        $clinicId ??= $this->clinicaA;
        $usuario = $this->crearUsuario($email, 'Password1234', ['PATIENT'], 'ACTIVE', $clinicId);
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
     * @return array{userId: string, personId: string, professionalId: string}
     */
    private function crearProfesional(string $email, ?string $clinicId = null): array
    {
        $clinicId ??= $this->clinicaA;
        $usuario = $this->crearUsuario($email, 'Password1234', ['STAFF'], 'ACTIVE', $clinicId);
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

    private function vincularTratante(string $patientId, string $professionalId): void
    {
        DB::table('appointments')->insert([
            'id' => (string) Str::uuid(),
            'patientId' => $patientId,
            'professionalId' => $professionalId,
            'clinicId' => $this->clinicaA,
            'status' => 'COMPLETED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
    }

    /**
     * @return array{userId: string}
     */
    private function crearAdmin(string $email = 'admin@test.com'): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['ADMIN'], 'ACTIVE');

        return ['userId' => (string) $usuario['id']];
    }

    public function test_historia_clinica_crud_roles_y_auditorias(): void
    {
        $this->crearAdmin();
        $tokenAdmin = $this->token('admin@test.com');
        $paciente = $this->crearPaciente('paciente@test.com');

        $creada = $this->conToken($tokenAdmin)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
            'medicalRecordNumber' => 'HC-001',
            'diagnosis' => 'Lumbago',
            'referringDoctor' => 'Dr. Pérez',
            'medicalReferralDocument' => 'orden.pdf',
            'medicalHistory' => 'Dolor lumbar de 3 semanas',
        ]);

        $creada->assertStatus(201)
            ->assertJsonPath('patientId', $paciente['patientId'])
            ->assertJsonPath('medicalRecordNumber', 'HC-001')
            ->assertJsonPath('diagnosis', 'Lumbago')
            ->assertJsonPath('referringDoctor', 'Dr. Pérez')
            ->assertJsonPath('medicalReferralDocument', 'orden.pdf')
            ->assertJsonPath('medicalHistory', 'Dolor lumbar de 3 semanas')
            ->assertJsonPath('archivedAt', null)
            ->assertJsonPath('archivedByUserId', null);

        $id = (string) $creada->json('id');

        // Segunda historia activa para el mismo paciente → 409.
        $this->conToken($tokenAdmin)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
        ])->assertStatus(409)
            ->assertJsonPath('message', 'El paciente '.$paciente['patientId'].' ya tiene una historia clínica activa');

        // Listado admin incluye patient.person.
        $listado = $this->conToken($tokenAdmin)->getJson('/medical-histories');
        $listado->assertStatus(200);
        $this->assertCount(1, $listado->json());
        $listado->assertJsonPath('0.id', $id)
            ->assertJsonPath('0.patient.id', $paciente['patientId'])
            ->assertJsonPath('0.patient.person.id', $paciente['personId']);

        // GET por id y por paciente (auditan vista).
        $this->conToken($tokenAdmin)->getJson('/medical-histories/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id)
            ->assertJsonPath('patient.person.id', $paciente['personId']);

        $this->conToken($tokenAdmin)->getJson('/medical-histories/patient/'.$paciente['patientId'])
            ->assertStatus(200)
            ->assertJsonPath('id', $id);

        // PUT actualiza campos mutables.
        $this->conToken($tokenAdmin)->putJson('/medical-histories/'.$id, [
            'diagnosis' => 'Lumbago agudo',
            'medicalHistory' => 'Actualizada',
        ])->assertStatus(200)
            ->assertJsonPath('diagnosis', 'Lumbago agudo')
            ->assertJsonPath('medicalHistory', 'Actualizada')
            ->assertJsonPath('medicalRecordNumber', 'HC-001');

        // DELETE archiva (soft delete) y excluye del listado.
        $this->conToken($tokenAdmin)->deleteJson('/medical-histories/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id)
            ->assertJsonPath('archivedByUserId', fn ($valor) => $valor !== null);

        $this->assertNotNull(DB::table('medical_histories')->where('id', $id)->value('archivedAt'));
        $this->assertSame([], $this->conToken($tokenAdmin)->getJson('/medical-histories')->json());
        $this->conToken($tokenAdmin)->getJson('/medical-histories/'.$id)->assertStatus(404);
        $this->conToken($tokenAdmin)->getJson('/medical-histories/patient/'.$paciente['patientId'])->assertStatus(404)
            ->assertJsonPath('message', 'Medical history for patient '.$paciente['patientId'].' not found');
        $this->conToken($tokenAdmin)->putJson('/medical-histories/'.$id, ['diagnosis' => 'X'])->assertStatus(404);

        // Tras archivar se puede crear una nueva historia activa.
        $this->conToken($tokenAdmin)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
            'diagnosis' => 'Nueva',
        ])->assertStatus(201);

        // Auditorías.
        foreach (['MEDICAL_HISTORY_CREATED', 'MEDICAL_HISTORY_VIEWED', 'MEDICAL_HISTORY_UPDATED', 'MEDICAL_HISTORY_ARCHIVED'] as $evento) {
            $this->assertDatabaseHas('audit_logs', ['eventType' => $evento]);
        }
    }

    public function test_historia_clinica_acceso_por_rol_y_paciente(): void
    {
        $admin = $this->crearAdmin();
        $tokenAdmin = $this->token('admin@test.com');
        $paciente = $this->crearPaciente('paciente@test.com');
        $pacienteOtro = $this->crearPaciente('paciente.otro@test.com');
        $profTratante = $this->crearProfesional('prof.tratante@test.com');
        $profAjeno = $this->crearProfesional('prof.ajeno@test.com');

        $this->vincularTratante($paciente['patientId'], $profTratante['professionalId']);

        $tokenProfTratante = $this->token('prof.tratante@test.com');
        $tokenProfAjeno = $this->token('prof.ajeno@test.com');
        $tokenPaciente = $this->token('paciente@test.com');
        $tokenPacienteOtro = $this->token('paciente.otro@test.com');

        // Profesional no tratante no puede crear.
        $this->conToken($tokenProfAjeno)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$paciente['patientId'].' no encontrado');

        // Profesional tratante crea.
        $creada = $this->conToken($tokenProfTratante)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
            'diagnosis' => 'Diagnóstico',
        ]);
        $creada->assertStatus(201);
        $id = (string) $creada->json('id');

        // Listado del profesional tratante lo ve; el ajeno no.
        $listadoTratante = $this->conToken($tokenProfTratante)->getJson('/medical-histories');
        $listadoTratante->assertStatus(200);
        $this->assertSame([$id], array_column($listadoTratante->json(), 'id'));
        $this->assertSame([], $this->conToken($tokenProfAjeno)->getJson('/medical-histories')->json());

        // Paciente dueño lo ve por my y por id; otro paciente no.
        $this->conToken($tokenPaciente)->getJson('/medical-histories/my')
            ->assertStatus(200)
            ->assertJsonPath('0.id', $id);
        $this->conToken($tokenPaciente)->getJson('/medical-histories/'.$id)
            ->assertStatus(200);
        $this->conToken($tokenPaciente)->getJson('/medical-histories/patient/'.$paciente['patientId'])
            ->assertStatus(200);

        $this->conToken($tokenPacienteOtro)->getJson('/medical-histories/my')->assertStatus(200)->assertJsonCount(0);
        $this->conToken($tokenPacienteOtro)->getJson('/medical-histories/'.$id)->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$paciente['patientId'].' no encontrado');
        $this->conToken($tokenProfAjeno)->getJson('/medical-histories/'.$id)->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$paciente['patientId'].' no encontrado');

        // Clínica distinta: staff de clínica B no escribe ni lee pacientes de A.
        $staffB = $this->crearUsuario('staff.b@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaB);
        $tokenStaffB = $this->token('staff.b@test.com');
        $this->conToken($tokenStaffB)->getJson('/medical-histories/'.$id)->assertStatus(404);
        $this->conToken($tokenStaffB)->getJson('/medical-histories')->assertStatus(200)->assertJsonCount(0);

        // Alias /historias-clinicas y método inexistente PATCH.
        $this->conToken($tokenAdmin)->getJson('/historias-clinicas/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id);
        $this->conToken($tokenAdmin)->patchJson('/medical-histories/'.$id, [])->assertStatus(405);

        // Ids inexistentes.
        $inexistente = (string) Str::uuid();
        $this->conToken($tokenAdmin)->getJson('/medical-histories/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Medical history '.$inexistente.' not found');
        $this->conToken($tokenAdmin)->getJson('/medical-histories/patient/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Medical history for patient '.$inexistente.' not found');
    }

    public function test_historia_clinica_validacion_roles_y_autenticacion(): void
    {
        $this->getJson('/medical-histories')->assertStatus(401);
        $this->getJson('/medical-histories/my')->assertStatus(401);

        $paciente = $this->crearPaciente('paciente@test.com');
        $tokenPaciente = $this->token('paciente@test.com');

        $this->conToken($tokenPaciente)->getJson('/medical-histories')->assertStatus(403);
        $this->conToken($tokenPaciente)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
        ])->assertStatus(403);

        $this->crearAdmin();
        $tokenAdmin = $this->token('admin@test.com');

        $this->conToken($tokenAdmin)->postJson('/medical-histories', [])
            ->assertStatus(400);
        $this->conToken($tokenAdmin)->postJson('/medical-histories', [
            'patientId' => (string) Str::uuid(),
        ])->assertStatus(400);
        $this->conToken($tokenAdmin)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
            'professionalId' => (string) Str::uuid(),
        ])->assertStatus(400);
        $this->conToken($tokenAdmin)->putJson('/medical-histories/'.(string) Str::uuid(), [
            'diagnosis' => 'X',
        ])->assertStatus(404);
        $this->conToken($tokenAdmin)->postJson('/medical-histories', [
            'patientId' => $paciente['patientId'],
            'medicalRecordNumber' => str_repeat('a', 51),
        ])->assertStatus(400)
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);
    }

    public function test_notas_clinicas_flujo_creacion_edicion_firma_y_privacidad(): void
    {
        $this->crearAdmin();
        $tokenAdmin = $this->token('admin@test.com');
        $paciente = $this->crearPaciente('paciente@test.com');
        $pacienteOtro = $this->crearPaciente('paciente.otro@test.com');
        $profesional = $this->crearProfesional('prof@test.com');
        $profesionalAjeno = $this->crearProfesional('prof.ajeno@test.com');
        $this->vincularTratante($paciente['patientId'], $profesional['professionalId']);

        $tokenProf = $this->token('prof@test.com');
        $tokenProfAjeno = $this->token('prof.ajeno@test.com');
        $tokenPaciente = $this->token('paciente@test.com');
        $tokenPacienteOtro = $this->token('paciente.otro@test.com');

        // Admin sin professionalId → 400.
        $this->conToken($tokenAdmin)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'content' => 'Contenido',
        ])->assertStatus(400)
            ->assertJsonPath('message', 'Se requiere un profesional para crear la nota clínica');

        // Profesional tratante crea borrador propio (con trim).
        $creada = $this->conToken($tokenProf)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'content' => '  Evolución favorable  ',
        ]);
        $creada->assertStatus(201)
            ->assertJsonPath('patientId', $paciente['patientId'])
            ->assertJsonPath('professionalId', $profesional['professionalId'])
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('content', 'Evolución favorable')
            ->assertJsonPath('signedAt', null)
            ->assertJsonPath('signedByProfessionalId', null);

        $notaId = (string) $creada->json('id');

        // Contenido vacío o solo espacios → 400.
        $this->conToken($tokenProf)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'content' => '   ',
        ])->assertStatus(400)
            ->assertJsonPath('message', 'El contenido de la nota no puede estar vacío');

        // Profesional tratante no puede crear a nombre de otro.
        $this->conToken($tokenProf)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesionalAjeno['professionalId'],
            'content' => 'Ajeno',
        ])->assertStatus(400)
            ->assertJsonPath('message', 'No se puede crear una nota a nombre de otro profesional');

        // Profesional ajeno no tratante → 404.
        $this->conToken($tokenProfAjeno)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'content' => 'No autorizado',
        ])->assertStatus(404);

        // Admin crea con professionalId explícito.
        $otra = $this->conToken($tokenAdmin)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesionalAjeno['professionalId'],
            'content' => 'Borrador admin',
        ]);
        $otra->assertStatus(201)
            ->assertJsonPath('professionalId', $profesionalAjeno['professionalId']);
        $otraId = (string) $otra->json('id');

        // Staff/profesional ve borradores de pacientes legibles; admin ve todos.
        $this->assertCount(2, $this->conToken($tokenAdmin)->getJson('/clinical-notes')->json());
        $notasProf = array_column(
            $this->conToken($tokenProf)->getJson('/clinical-notes')->json(),
            'id',
        );
        sort($notasProf);
        $esperadas = [$notaId, $otraId];
        sort($esperadas);
        $this->assertSame($esperadas, $notasProf);
        $this->conToken($tokenAdmin)->getJson('/clinical-notes?patientId='.$paciente['patientId'])
            ->assertStatus(200)
            ->assertJsonCount(2);

        // Paciente no ve borradores (ni listado ni detalle).
        $this->conToken($tokenPaciente)->getJson('/clinical-notes')
            ->assertStatus(200)
            ->assertJsonCount(0);
        $this->conToken($tokenPaciente)->getJson('/clinical-notes/my')
            ->assertStatus(200)
            ->assertJsonCount(0);
        $this->conToken($tokenPaciente)->getJson('/clinical-notes/'.$notaId)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Nota clínica '.$notaId.' no encontrada');
        $this->conToken($tokenPacienteOtro)->getJson('/clinical-notes/'.$notaId)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$paciente['patientId'].' no encontrado');

        // Paciente no puede pedir notas de otro paciente por query.
        $this->conToken($tokenPaciente)->getJson('/clinical-notes?patientId='.$pacienteOtro['patientId'])
            ->assertStatus(404);

        // Editar borrador (PUT/PATCH autenticado staff y escritura clínica).
        $this->conToken($tokenProf)->patchJson('/clinical-notes/'.$notaId, [
            'content' => '  Evolución actualizada  ',
        ])->assertStatus(200)
            ->assertJsonPath('content', 'Evolución actualizada');

        // Firmar: setea signedAt y signedByProfessionalId.
        $firmada = $this->conToken($tokenProf)->postJson('/clinical-notes/'.$notaId.'/sign');
        $firmada->assertStatus(200)
            ->assertJsonPath('signedByProfessionalId', $profesional['professionalId'])
            ->assertJsonPath('signedAt', fn ($valor) => $valor !== null);

        $signedAt = $firmada->json('signedAt');

        // Firma idempotente.
        $this->conToken($tokenProf)->postJson('/clinical-notes/'.$notaId.'/sign')
            ->assertStatus(200)
            ->assertJsonPath('signedAt', $signedAt);

        // Editar firmada → 409.
        $this->conToken($tokenProf)->patchJson('/clinical-notes/'.$notaId, [
            'content' => 'No permitido',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'La nota clínica ya está firmada y no puede modificarse');

        // Paciente dueño ahora ve la firmada y no el borrador restante.
        $this->conToken($tokenPaciente)->getJson('/clinical-notes/my')
            ->assertStatus(200)
            ->assertJsonPath('0.id', $notaId);
        $this->conToken($tokenPaciente)->getJson('/clinical-notes/'.$notaId)
            ->assertStatus(200)
            ->assertJsonPath('content', 'Evolución actualizada');
        $this->conToken($tokenPacienteOtro)->getJson('/clinical-notes/my')
            ->assertStatus(200)
            ->assertJsonCount(0);
        $this->conToken($tokenPacienteOtro)->getJson('/clinical-notes/'.$notaId)
            ->assertStatus(404);

        // Filtro patientId como admin y alias /notas-clinicas.
        $this->conToken($tokenAdmin)->getJson('/clinical-notes?patientId='.$pacienteOtro['patientId'])
            ->assertStatus(200)
            ->assertJsonCount(0);
        $this->conToken($tokenAdmin)->getJson('/notas-clinicas/'.$notaId)
            ->assertStatus(200)
            ->assertJsonPath('id', $notaId);

        // Scope de clínica: staff de clínica B no ve notas de A; X-Clinic-Id ajeno → 403.
        $this->crearUsuario('staff.b@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaB);
        $tokenStaffB = $this->token('staff.b@test.com');
        $this->conToken($tokenStaffB)->getJson('/clinical-notes')->assertStatus(200)->assertJsonCount(0);
        $this->conToken($tokenStaffB)->getJson('/clinical-notes/'.$notaId)->assertStatus(404);
        $this->conToken($tokenStaffB)->withHeader('X-Clinic-Id', $this->clinicaA)
            ->getJson('/clinical-notes')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');
        $this->flushHeaders();

        // Id inexistente.
        $inexistente = (string) Str::uuid();
        $this->conToken($tokenAdmin)->getJson('/clinical-notes/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Nota clínica '.$inexistente.' no encontrada');

        // Auditorías.
        foreach (['CLINICAL_NOTE_CREATED', 'CLINICAL_NOTE_VIEWED', 'CLINICAL_NOTE_UPDATED', 'CLINICAL_NOTE_SIGNED'] as $evento) {
            $this->assertDatabaseHas('audit_logs', ['eventType' => $evento]);
        }
        $this->assertSame(1, DB::table('audit_logs')->where('eventType', 'CLINICAL_NOTE_SIGNED')->count());
    }

    public function test_notas_clinicas_validacion_roles_y_restriccion_contenido(): void
    {
        $this->getJson('/clinical-notes')->assertStatus(401);
        $this->postJson('/clinical-notes', [])->assertStatus(401);

        $paciente = $this->crearPaciente('paciente@test.com');
        $profesional = $this->crearProfesional('prof@test.com');
        $tokenPaciente = $this->token('paciente@test.com');

        $this->conToken($tokenPaciente)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'content' => 'X',
        ])->assertStatus(403);

        $this->crearAdmin();
        $tokenAdmin = $this->token('admin@test.com');

        $this->conToken($tokenAdmin)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
        ])->assertStatus(400);

        $this->conToken($tokenAdmin)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'content' => 'X',
            'signedAt' => now()->toIso8601String(),
        ])->assertStatus(400);

        $this->conToken($tokenAdmin)->postJson('/clinical-notes', [
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'content' => str_repeat('a', 10001),
        ])->assertStatus(400);

        // Restricción CHECK a nivel de base de datos.
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('clinical_notes')->insert([
            'id' => (string) Str::uuid(),
            'patientId' => $paciente['patientId'],
            'professionalId' => $profesional['professionalId'],
            'clinicId' => $this->clinicaA,
            'content' => '   ',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
    }
}
