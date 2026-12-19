<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class UsuariosAuditoriaTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuarios_admin_crud_filtros_revocacion_y_auditoria(): void
    {
        $clinicaA = $this->crearClinica('Clínica A');
        $clinicaB = $this->crearClinica('Clínica B');
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->iniciarSesion($admin['email'], 'Password1234')['access_token'];

        $crear = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/users', [
                'email' => 'clinicadmin@test.com',
                'password' => 'Password1234',
                'roles' => ['CLINIC_ADMIN'],
                'clinicId' => $clinicaA,
            ]);
        $crear->assertStatus(201);
        $crear->assertJsonPath('email', 'clinicadmin@test.com');
        $crear->assertJsonPath('role', 'CLINIC_ADMIN');
        $crear->assertJsonPath('roles', ['CLINIC_ADMIN']);
        $crear->assertJsonPath('status', 'ACTIVE');
        $crear->assertJsonPath('clinicId', $clinicaA);
        $id = (string) $crear->json('id');
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'USER_UPDATED', 'targetUserId' => $id]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/users', [
                'email' => 'clinicadmin@test.com',
                'password' => 'Password1234',
                'role' => 'STAFF',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', "Email 'clinicadmin@test.com' already registered");

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/users', [
                'email' => 'otro@test.com',
                'password' => 'Password1234',
                'role' => 'SUPERADMIN',
            ])
            ->assertStatus(400);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/users', [
                'email' => 'extra@test.com',
                'password' => 'Password1234',
                'desconocido' => 'x',
            ])
            ->assertStatus(400);

        // Listado paginado + filtros por rol y estado.
        $listado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/users?page=1&limit=1&role=CLINIC_ADMIN&status=ACTIVE');
        $listado->assertStatus(200);
        $listado->assertJsonStructure([
            'data',
            'meta' => ['page', 'limit', 'total', 'pageCount', 'hasNext', 'hasPrevious'],
        ]);
        $listado->assertJsonPath('meta.total', 1);
        $listado->assertJsonPath('data.0.id', $id);

        $detalle = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/users/'.$id);
        $detalle->assertStatus(200)->assertJsonPath('id', $id);

        $inexistente = (string) Str::uuid();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/users/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', 'User '.$inexistente.' not found');

        // Sesiones del usuario recién creado.
        $sesion = $this->iniciarSesion('clinicadmin@test.com', 'Password1234');
        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(200)
            ->assertJsonPath('role', 'CLINIC_ADMIN');

        // Revocar sesiones incrementa tokenVersion y revoca refresh tokens.
        $revocar = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/users/'.$id.'/revoke-sessions');
        $revocar->assertStatus(201)->assertJsonPath('revoked', 1);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'USER_SESSIONS_REVOKED', 'targetUserId' => $id]);
        $this->assertDatabaseHas('users', ['id' => $id, 'tokenVersion' => 1]);
        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(401);
        $this->postJson('/auth/refresh', ['refresh_token' => $sesion['refresh_token']])
            ->assertStatus(401);

        // Actualización: email, roles, clínica y estado no activo.
        $sesion2 = $this->iniciarSesion('clinicadmin@test.com', 'Password1234');
        $actualizar = $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/users/'.$id, [
                'email' => 'clinicadmin2@test.com',
                'roles' => ['ADMIN', 'CLINIC_ADMIN'],
                'clinicId' => $clinicaB,
                'status' => 'INACTIVE',
            ]);
        $actualizar->assertStatus(200);
        $actualizar->assertJsonPath('email', 'clinicadmin2@test.com');
        $actualizar->assertJsonPath('role', 'ADMIN');
        $actualizar->assertJsonPath('roles', ['ADMIN', 'CLINIC_ADMIN']);
        $actualizar->assertJsonPath('clinicId', $clinicaB);
        $actualizar->assertJsonPath('status', 'INACTIVE');
        $this->assertDatabaseHas('users', ['id' => $id, 'tokenVersion' => 2]);
        $this->withHeader('Authorization', 'Bearer '.$sesion2['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(401);
        $this->postJson('/auth/refresh', ['refresh_token' => $sesion2['refresh_token']])
            ->assertStatus(401);

        // Activar de nuevo no incrementa tokenVersion.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/users/'.$id, ['status' => 'ACTIVE'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'ACTIVE');
        $this->assertDatabaseHas('users', ['id' => $id, 'tokenVersion' => 2]);
    }

    public function test_roles_insuficientes_devuelven_403(): void
    {
        $paciente = $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT']);
        $clinicAdmin = $this->crearUsuario('clinicadmin@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->crearClinica());
        $staff = $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF']);

        $tokenPaciente = $this->iniciarSesion($paciente['email'], 'Password1234')['access_token'];
        $tokenClinic = $this->iniciarSesion($clinicAdmin['email'], 'Password1234')['access_token'];
        $tokenStaff = $this->iniciarSesion($staff['email'], 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$tokenPaciente)
            ->getJson('/users')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Forbidden resource');

        $this->withHeader('Authorization', 'Bearer '.$tokenStaff)
            ->getJson('/audit-logs')
            ->assertStatus(403);

        // CLINIC_ADMIN no puede administrar usuarios (sólo ADMIN).
        $this->withHeader('Authorization', 'Bearer '.$tokenClinic)
            ->getJson('/users')
            ->assertStatus(403);

        // PROFESSIONAL se normaliza como STAFF en el JWT y roles.
        $profesional = $this->crearUsuario('professional@test.com', 'Password1234', ['PROFESSIONAL'], 'ACTIVE', $this->crearClinica());
        $sesion = $this->iniciarSesion($profesional['email'], 'Password1234');
        $this->assertSame('STAFF', $sesion['respuesta']->json('user.role'));
        $this->assertSame(['STAFF'], $sesion['respuesta']->json('user.roles'));
    }

    public function test_auditoria_scope_por_clinica_filtros_y_export_csv(): void
    {
        $clinicaA = $this->crearClinica('Clínica A');
        $clinicaB = $this->crearClinica('Clínica B');
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $clinicA = $this->crearUsuario('adminA@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $clinicaA);
        $clinicB = $this->crearUsuario('adminB@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $clinicaB);

        $tokenAdmin = $this->iniciarSesion($admin['email'], 'Password1234')['access_token'];
        $tokenA = $this->iniciarSesion($clinicA['email'], 'Password1234')['access_token'];
        $this->iniciarSesion($clinicB['email'], 'Password1234');

        $this->assertDatabaseHas('audit_logs', ['eventType' => 'LOGIN_SUCCESS', 'clinicId' => $clinicaA]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'LOGIN_SUCCESS', 'clinicId' => $clinicaB]);

        // CLINIC_ADMIN sólo ve eventos de su clínica.
        $listadoA = $this->withHeader('Authorization', 'Bearer '.$tokenA)->getJson('/audit-logs');
        $listadoA->assertStatus(200);
        $listadoA->assertJsonPath('meta.total', 1);
        $listadoA->assertJsonPath('data.0.clinicId', $clinicaA);
        $listadoA->assertJsonPath('data.0.actorUser.email', 'admina@test.com');

        // Pedir otra clínica por header devuelve 403.
        $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->withHeader('X-Clinic-Id', $clinicaB)
            ->getJson('/audit-logs')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');

        // ADMIN puede filtrar por clínica vía header y por tipo de evento.
        $listadoAdmin = $this->withHeader('Authorization', 'Bearer '.$tokenAdmin)
            ->withHeader('X-Clinic-Id', $clinicaB)
            ->getJson('/audit-logs?eventType=LOGIN_SUCCESS');
        $listadoAdmin->assertStatus(200);
        $listadoAdmin->assertJsonPath('meta.total', 1);
        $listadoAdmin->assertJsonPath('data.0.clinicId', $clinicaB);

        // Filtros por fecha y búsqueda.
        $this->withHeader('Authorization', 'Bearer '.$tokenAdmin)
            ->getJson('/audit-logs?from='.urlencode(now()->subDay()->toIso8601String()).'&to='.urlencode(now()->addDay()->toIso8601String()).'&search=LOGIN')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer '.$tokenAdmin)
            ->getJson('/audit-logs?eventType=NO_EXISTE')
            ->assertStatus(400);

        // Export CSV.
        $export = $this->withHeader('Authorization', 'Bearer '.$tokenAdmin)
            ->withHeader('X-Clinic-Id', $clinicaA)
            ->get('/audit-logs/export');
        $export->assertStatus(200);
        $export->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $this->assertStringContainsString('attachment; filename="audit-logs-', (string) $export->headers->get('Content-Disposition'));
        $contenido = $export->getContent();
        $this->assertStringContainsString('id,eventType,actorUserId,actorUserName,actorUserEmail,targetUserId,ip,requestId,metadata,createdAt', $contenido);
        $this->assertStringContainsString('LOGIN_SUCCESS', $contenido);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'AUDIT_EXPORTED', 'clinicId' => $clinicaA]);
    }

    public function test_export_csv_escapa_formulas_y_comillas(): void
    {
        $usuario = $this->crearUsuario('=cmd@test.com', 'Password1234', ['ADMIN']);
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'eventType' => 'LOGIN_FAILED',
            'actorUserId' => $usuario['id'],
            'targetUserId' => null,
            'clinicId' => null,
            'ip' => '127.0.0.1',
            'userAgent' => 'test',
            'requestId' => 'req-1',
            'metadata' => json_encode(['nota' => '"hola"']),
            'createdAt' => now(),
        ]);
        $token = $this->iniciarSesion('=cmd@test.com', 'Password1234')['access_token'];

        $export = $this->withHeader('Authorization', 'Bearer '.$token)->get('/audit-logs/export');
        $export->assertStatus(200);
        $csv = $export->getContent();
        $this->assertStringContainsString("\"'=cmd@test.com\"", $csv);
        $this->assertStringContainsString('"{""nota"":""\\""hola\\""""}"', $csv);
    }

    public function test_comandos_de_limpieza_y_retencion(): void
    {
        $usuario = $this->crearUsuario('cleanup@test.com', 'Password1234', ['PATIENT']);

        DB::table('refresh_tokens')->insert([
            'id' => (string) Str::uuid(),
            'userId' => $usuario['id'],
            'tokenHash' => hash('sha256', 'expirado'),
            'familyId' => (string) Str::uuid(),
            'expiresAt' => now()->subMinute(),
            'createdAt' => now()->subDays(2),
        ]);
        DB::table('token_blacklist')->insert([
            'token' => hash('sha256', 'token-viejo'),
            'expiresAt' => now()->subMinute(),
        ]);
        DB::table('email_outbox')->insert([
            'id' => (string) Str::uuid(),
            'to' => 'cleanup@test.com',
            'template' => 'welcome',
            'clinicId' => null,
            'payload' => '{}',
            'status' => 'SENT',
            'attempts' => 1,
            'nextAttemptAt' => now(),
            'sentAt' => now()->subDays(200),
            'createdAt' => now()->subDays(200),
            'updatedAt' => now()->subDays(200),
        ]);
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'eventType' => 'LOGIN_SUCCESS',
            'actorUserId' => $usuario['id'],
            'clinicId' => null,
            'metadata' => '{}',
            'createdAt' => now()->subDays(400),
        ]);

        $this->artisan('auth:limpiar-tokens')->assertSuccessful();
        $this->assertDatabaseCount('refresh_tokens', 0);
        $this->assertDatabaseCount('token_blacklist', 0);

        $this->artisan('auditoria:retencion')->assertSuccessful();
        $this->assertDatabaseCount('email_outbox', 0);
        $this->assertDatabaseMissing('audit_logs', ['createdAt' => now()->subDays(400)]);
    }
}
