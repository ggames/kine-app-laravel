<?php

namespace Tests\Feature\Notificaciones;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificacionesTest extends TestCase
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
     * @param  array<string, mixed>  $extra
     */
    private function insertarOutbox(
        string $destinatario,
        string $estado = 'PENDING',
        ?string $clinicId = null,
        string $template = 'welcome',
        array $extra = [],
    ): string {
        $id = (string) Str::uuid();
        DB::table('email_outbox')->insert(array_merge([
            'id' => $id,
            'to' => strtolower($destinatario),
            'template' => $template,
            'clinicId' => $clinicId,
            'payload' => json_encode(['firstName' => 'Test']),
            'status' => $estado,
            'attempts' => 0,
            'nextAttemptAt' => now(),
            'sentAt' => $estado === 'SENT' ? now() : null,
            'lastError' => $estado === 'FAILED' ? 'SMTP error' : null,
            'createdAt' => now(),
            'updatedAt' => now(),
        ], $extra));

        return $id;
    }

    public function test_mine_solo_propio_con_coincidencia_exacta_y_paginacion(): void
    {
        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaA);
        $token = $this->token('paciente@test.com');

        $this->getJson('/notifications/mine')->assertStatus(401);

        $vieja = $this->insertarOutbox('paciente@test.com', 'SENT', $this->clinicaA, 'welcome', [
            'createdAt' => now()->subMinutes(30),
        ]);
        $media = $this->insertarOutbox('PACIENTE@test.com', 'PENDING', $this->clinicaA, 'activation', [
            'createdAt' => now()->subMinutes(10),
        ]);
        $nueva = $this->insertarOutbox('paciente@test.com', 'FAILED', $this->clinicaA, 'reset-password', [
            'createdAt' => now()->subMinutes(5),
        ]);
        // No deben aparecer: mismo dominio/otro destinatario o coincidencia en template.
        $this->insertarOutbox('otro.paciente@test.com', 'PENDING', $this->clinicaA, 'welcome');
        $this->insertarOutbox('x@test.com', 'PENDING', $this->clinicaA, 'paciente@test.com');

        $respuesta = $this->conToken($token)->getJson('/notifications/mine');
        $respuesta->assertStatus(200)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.limit', 20)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.pageCount', 1)
            ->assertJsonPath('meta.hasNext', false)
            ->assertJsonPath('meta.hasPrevious', false)
            ->assertJsonPath('data.0.id', $nueva)
            ->assertJsonPath('data.1.id', $media)
            ->assertJsonPath('data.2.id', $vieja)
            ->assertJsonPath('data.0.payload.firstName', 'Test');

        $pagina1 = $this->conToken($token)->getJson('/notifications/mine?page=1&limit=2');
        $pagina1->assertStatus(200)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.pageCount', 2)
            ->assertJsonPath('meta.hasNext', true)
            ->assertJsonPath('meta.hasPrevious', false)
            ->assertJsonCount(2, 'data');

        $pagina2 = $this->conToken($token)->getJson('/notifications/mine?page=2&limit=2');
        $pagina2->assertStatus(200)
            ->assertJsonPath('meta.hasPrevious', true)
            ->assertJsonPath('meta.hasNext', false)
            ->assertJsonPath('data.0.id', $vieja)
            ->assertJsonCount(1, 'data');

        // Alias en español.
        $this->conToken($token)->getJson('/notificaciones/mine?limit=1')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 3);

        // Validación de query y campos desconocidos.
        $this->conToken($token)->getJson('/notifications/mine?limit=0')->assertStatus(400);
        $this->conToken($token)->getJson('/notifications/mine?desconocido=1')->assertStatus(400);
    }

    public function test_preferencias_get_or_create_y_actualizacion_parcial(): void
    {
        $usuario = $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaA);
        $token = $this->token('paciente@test.com');

        $this->getJson('/notifications/preferences')->assertStatus(401);

        $inicial = $this->conToken($token)->getJson('/notifications/preferences');
        $inicial->assertStatus(200)
            ->assertJsonPath('userId', $usuario['id'])
            ->assertJsonPath('emailEnabled', true)
            ->assertJsonPath('appointmentReminders', true)
            ->assertJsonPath('appointmentChanges', true);
        $this->assertDatabaseHas('notification_preferences', [
            'userId' => $usuario['id'],
            'emailEnabled' => true,
        ]);

        $actualizada = $this->conToken($token)->patchJson('/notifications/preferences', [
            'emailEnabled' => false,
            'appointmentReminders' => false,
        ]);
        $actualizada->assertStatus(200)
            ->assertJsonPath('emailEnabled', false)
            ->assertJsonPath('appointmentReminders', false)
            ->assertJsonPath('appointmentChanges', true);

        // Persistido en GET posterior y alias.
        $this->conToken($token)->getJson('/notificaciones/preferences')
            ->assertStatus(200)
            ->assertJsonPath('emailEnabled', false)
            ->assertJsonPath('appointmentReminders', false)
            ->assertJsonPath('appointmentChanges', true);

        // Actualización parcial restante.
        $this->conToken($token)->patchJson('/notifications/preferences', [
            'appointmentChanges' => false,
        ])->assertStatus(200)
            ->assertJsonPath('emailEnabled', false)
            ->assertJsonPath('appointmentChanges', false);

        // Validación: tipo inválido y campo desconocido.
        $this->conToken($token)->patchJson('/notifications/preferences', [
            'emailEnabled' => 'no-es-boolean',
        ])->assertStatus(400);
        $this->conToken($token)->patchJson('/notifications/preferences', [
            'smsEnabled' => true,
        ])->assertStatus(400)
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);
    }

    public function test_outbox_listado_filtros_scope_y_roles(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('clinicadmin@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaA);

        $tokenAdmin = $this->token('admin@test.com');
        $tokenClinicAdmin = $this->token('clinicadmin@test.com');
        $tokenStaff = $this->token('staff@test.com');
        $tokenPaciente = $this->token('paciente@test.com');

        $this->getJson('/notifications/outbox')->assertStatus(401);
        $this->conToken($tokenStaff)->getJson('/notifications/outbox')->assertStatus(403);
        $this->conToken($tokenPaciente)->getJson('/notifications/outbox')->assertStatus(403);

        $a1 = $this->insertarOutbox('a1@test.com', 'FAILED', $this->clinicaA, 'welcome', [
            'createdAt' => now()->subMinutes(30),
        ]);
        $a2 = $this->insertarOutbox('a2@test.com', 'SENT', $this->clinicaA, 'activation', [
            'createdAt' => now()->subMinutes(20),
        ]);
        $b1 = $this->insertarOutbox('b1@test.com', 'FAILED', $this->clinicaB, 'welcome', [
            'createdAt' => now()->subMinutes(10),
        ]);

        // Admin global ve todos, orden createdAt DESC y paginación.
        $todos = $this->conToken($tokenAdmin)->getJson('/notifications/outbox');
        $todos->assertStatus(200)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $b1)
            ->assertJsonPath('data.1.id', $a2)
            ->assertJsonPath('data.2.id', $a1);

        $paginado = $this->conToken($tokenAdmin)->getJson('/notifications/outbox?page=2&limit=2');
        $paginado->assertStatus(200)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.pageCount', 2)
            ->assertJsonPath('meta.hasNext', false)
            ->assertJsonPath('meta.hasPrevious', true)
            ->assertJsonPath('data.0.id', $a1);

        // Clinic admin queda limitado a su clínica.
        $clinicList = $this->conToken($tokenClinicAdmin)->getJson('/notifications/outbox');
        $clinicList->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $a2)
            ->assertJsonPath('data.1.id', $a1);
        $clinicList->assertJsonMissing(['id' => $b1]);

        // Header de otra clínica → 403.
        $this->conToken($tokenClinicAdmin)->withHeader('X-Clinic-Id', $this->clinicaB)
            ->getJson('/notifications/outbox')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');
        $this->flushHeaders();

        // Filtros status y search (to/template ILIKE) combinados con clinic scope.
        $this->conToken($tokenClinicAdmin)->getJson('/notifications/outbox?status=FAILED')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $a1);
        $this->conToken($tokenClinicAdmin)->getJson('/notifications/outbox?search=ACTIV')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $a2);
        $this->conToken($tokenAdmin)->getJson('/notifications/outbox?search=b1@')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $b1);
        $this->conToken($tokenAdmin)->getJson('/notifications/outbox?status=FAILED')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2);

        // Admin puede filtrar por X-Clinic-Id.
        $this->conToken($tokenAdmin)->withHeader('X-Clinic-Id', $this->clinicaB)
            ->getJson('/notifications/outbox')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $b1);
        $this->flushHeaders();

        // Validación.
        $this->conToken($tokenAdmin)->getJson('/notifications/outbox?status=OTRO')->assertStatus(400);
        $this->conToken($tokenAdmin)->getJson('/notifications/outbox?desconocido=1')->assertStatus(400);

        // Alias.
        $this->conToken($tokenAdmin)->getJson('/notificaciones/outbox')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_retry_individual_resetea_campos_y_audita(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('clinicadmin@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenClinicAdmin = $this->token('clinicadmin@test.com');
        $tokenStaff = $this->token('staff@test.com');

        $fallida = $this->insertarOutbox('x@test.com', 'FAILED', $this->clinicaA, 'welcome', [
            'attempts' => 4,
            'lastError' => 'Timeout',
        ]);
        $enviada = $this->insertarOutbox('y@test.com', 'SENT', $this->clinicaA, 'activation');
        $otraClinica = $this->insertarOutbox('z@test.com', 'FAILED', $this->clinicaB, 'welcome');

        $this->postJson('/notifications/outbox/'.$fallida.'/retry')->assertStatus(401);
        $this->conToken($tokenStaff)->postJson('/notifications/outbox/'.$fallida.'/retry')->assertStatus(403);

        // 404 inexistente o de otra clínica.
        $inexistente = (string) Str::uuid();
        $this->conToken($tokenAdmin)->postJson('/notifications/outbox/'.$inexistente.'/retry')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Outbox email '.$inexistente.' not found');
        $this->conToken($tokenClinicAdmin)->postJson('/notifications/outbox/'.$otraClinica.'/retry')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Outbox email '.$otraClinica.' not found');

        // SENT → 400.
        $this->conToken($tokenAdmin)->postJson('/notifications/outbox/'.$enviada.'/retry')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Outbox email '.$enviada.' was already sent and cannot be retried');

        // FAILED → vuelve a PENDING con campos reseteados.
        $respuesta = $this->conToken($tokenClinicAdmin)->postJson('/notifications/outbox/'.$fallida.'/retry');
        $respuesta->assertStatus(200)
            ->assertJsonPath('id', $fallida)
            ->assertJsonPath('status', 'PENDING')
            ->assertJsonPath('attempts', 0)
            ->assertJsonPath('lastError', null)
            ->assertJsonPath('template', 'welcome');
        $this->assertDatabaseHas('email_outbox', [
            'id' => $fallida,
            'status' => 'PENDING',
            'attempts' => 0,
            'lastError' => null,
        ]);

        $auditoria = DB::table('audit_logs')
            ->where('eventType', 'NOTIFICATION_RETRIED')
            ->orderByDesc('createdAt')
            ->first();
        $this->assertNotNull($auditoria);
        $meta = json_decode((string) $auditoria->metadata, true);
        $this->assertSame($fallida, $meta['outboxId'] ?? null);
        $this->assertSame('welcome', $meta['template'] ?? null);

        // Alias en español.
        $this->conToken($tokenAdmin)->postJson('/notificaciones/outbox/'.$fallida.'/retry')
            ->assertStatus(200)
            ->assertJsonPath('status', 'PENDING');
    }

    public function test_retry_failed_reencola_hasta_100_solo_failed_y_respeta_clinica(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('clinicadmin@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenClinicAdmin = $this->token('clinicadmin@test.com');

        $filas = [];
        $ahora = now();
        for ($i = 0; $i < 105; $i++) {
            $filas[] = [
                'id' => (string) Str::uuid(),
                'to' => 'a'.$i.'@test.com',
                'template' => 'welcome',
                'clinicId' => $this->clinicaA,
                'payload' => '{}',
                'status' => 'FAILED',
                'attempts' => 3,
                'nextAttemptAt' => $ahora,
                'sentAt' => null,
                'lastError' => 'boom',
                'createdAt' => $ahora->copy()->addSeconds($i),
                'updatedAt' => $ahora,
            ];
        }
        for ($i = 0; $i < 2; $i++) {
            $filas[] = [
                'id' => (string) Str::uuid(),
                'to' => 'b'.$i.'@test.com',
                'template' => 'activation',
                'clinicId' => $this->clinicaB,
                'payload' => '{}',
                'status' => 'FAILED',
                'attempts' => 2,
                'nextAttemptAt' => $ahora,
                'sentAt' => null,
                'lastError' => 'boom',
                'createdAt' => $ahora->copy()->addSeconds(1000 + $i),
                'updatedAt' => $ahora,
            ];
        }
        // No-FAILED que no deben tocarse.
        $pendiente = $this->insertarOutbox('p@test.com', 'PENDING', $this->clinicaA, 'welcome', ['attempts' => 5]);
        $enviada = $this->insertarOutbox('s@test.com', 'SENT', $this->clinicaA, 'welcome', ['attempts' => 9]);
        DB::table('email_outbox')->insert($filas);

        $this->postJson('/notifications/outbox/retry-failed')->assertStatus(401);

        // Admin global: máximo 100, los más antiguos primero (A0..A99).
        $admin = $this->conToken($tokenAdmin)->postJson('/notifications/outbox/retry-failed');
        $admin->assertStatus(200)->assertJsonPath('retried', 100);
        $this->assertSame(5, DB::table('email_outbox')->where('clinicId', $this->clinicaA)->where('status', 'FAILED')->count());
        $this->assertSame(2, DB::table('email_outbox')->where('clinicId', $this->clinicaB)->where('status', 'FAILED')->count());
        $this->assertDatabaseHas('email_outbox', ['to' => 'a0@test.com', 'status' => 'PENDING', 'attempts' => 0, 'lastError' => null]);
        $this->assertDatabaseHas('email_outbox', ['to' => 'a104@test.com', 'status' => 'FAILED']);
        $this->assertDatabaseHas('email_outbox', ['id' => $pendiente, 'status' => 'PENDING', 'attempts' => 5]);
        $this->assertDatabaseHas('email_outbox', ['id' => $enviada, 'status' => 'SENT', 'attempts' => 9]);

        $auditoria = DB::table('audit_logs')->where('eventType', 'NOTIFICATION_RETRIED')->first();
        $meta = json_decode((string) $auditoria->metadata, true);
        $this->assertSame('failed', $meta['scope'] ?? null);
        $this->assertSame(100, $meta['retried'] ?? null);

        // Clinic admin A: sólo las 5 restantes de la clínica A.
        $clinic = $this->conToken($tokenClinicAdmin)->postJson('/notifications/outbox/retry-failed');
        $clinic->assertStatus(200)->assertJsonPath('retried', 5);
        $this->assertSame(0, DB::table('email_outbox')->where('clinicId', $this->clinicaA)->where('status', 'FAILED')->count());
        $this->assertSame(2, DB::table('email_outbox')->where('clinicId', $this->clinicaB)->where('status', 'FAILED')->count());

        // Admin reintenta B (2).
        $restantes = $this->conToken($tokenAdmin)->postJson('/notifications/outbox/retry-failed');
        $restantes->assertStatus(200)->assertJsonPath('retried', 2);

        // Sin fallidos → 0.
        $vacio = $this->conToken($tokenAdmin)->postJson('/notificaciones/outbox/retry-failed');
        $vacio->assertStatus(200)->assertJsonPath('retried', 0);
    }
}
