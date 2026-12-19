<?php

namespace Tests\Feature;

use App\Compartido\Infraestructura\Correo\CifradorTokens;
use App\Modulos\Autenticacion\Dominio\TokenSeguro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_exitoso_emite_access_token_y_cookie_http_only_sin_refresh_en_json(): void
    {
        $usuario = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);

        $respuesta = $this->postJson('/auth/login', [
            'email' => 'ADMIN@Test.com',
            'password' => 'Password1234',
        ]);

        $respuesta->assertStatus(200);
        $respuesta->assertJsonStructure(['access_token', 'user' => ['id', 'email', 'role', 'roles', 'status']]);
        $respuesta->assertJsonPath('user.id', $usuario['id']);
        $respuesta->assertJsonPath('user.role', 'ADMIN');
        $respuesta->assertJsonMissingPath('refresh_token');
        $respuesta->assertHeader('X-API-Version', '1');
        $this->assertNotEmpty($respuesta->headers->get('X-Request-Id'));

        $cookie = $this->obtenerCookie($respuesta, 'refresh_token');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/auth', $cookie->getPath());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame(96, strlen((string) $cookie->getValue()));

        $this->assertDatabaseHas('audit_logs', [
            'eventType' => 'LOGIN_SUCCESS',
            'actorUserId' => $usuario['id'],
        ]);

        $refreshFila = DB::table('refresh_tokens')->where('userId', $usuario['id'])->first();
        $this->assertNotNull($refreshFila);
        $this->assertSame(hash('sha256', (string) $cookie->getValue()), $refreshFila->tokenHash);
        $this->assertNotSame($cookie->getValue(), $refreshFila->tokenHash);
    }

    public function test_login_credenciales_invalidas_audita_fallo_y_respeta_contrato_error(): void
    {
        $this->crearUsuario('user@test.com', 'Password1234', ['PATIENT']);

        $respuesta = $this->postJson('/auth/login', [
            'email' => 'user@test.com',
            'password' => 'Incorrecta1234',
        ]);

        $respuesta->assertStatus(401);
        $respuesta->assertJsonPath('statusCode', 401);
        $respuesta->assertJsonPath('code', 'UNAUTHORIZED');
        $respuesta->assertJsonPath('message', 'Credenciales inválidas');
        $respuesta->assertJsonPath('error', 'Unauthorized');
        $respuesta->assertJsonPath('path', '/auth/login');
        $respuesta->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);
        $respuesta->assertHeader('X-API-Version', '1');

        $this->assertDatabaseHas('audit_logs', ['eventType' => 'LOGIN_FAILED']);
        $this->assertDatabaseCount('login_attempts', 1);
    }

    public function test_cuenta_pendiente_o_inactiva_no_puede_iniciar_sesion(): void
    {
        $this->crearUsuario('pending@test.com', 'Password1234', ['STAFF'], 'PENDING');
        $this->crearUsuario('inactive@test.com', 'Password1234', ['STAFF'], 'INACTIVE');

        $this->postJson('/auth/login', ['email' => 'pending@test.com', 'password' => 'Password1234'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Credenciales inválidas');

        $this->postJson('/auth/login', ['email' => 'inactive@test.com', 'password' => 'Password1234'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Credenciales inválidas');
    }

    public function test_bloqueo_progresivo_tras_diez_intentos_fallidos(): void
    {
        $this->crearUsuario('lock@test.com', 'Password1234', ['PATIENT']);

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->postJson('/auth/login', [
                    'email' => 'lock@test.com',
                    'password' => 'Incorrecta1234',
                ])
                ->assertStatus(401);
        }

        // Incluso la contraseña correcta queda bloqueada hasta que expire el lock.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/auth/login', [
                'email' => 'lock@test.com',
                'password' => 'Password1234',
            ])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Credenciales inválidas');

        $this->assertDatabaseHas('audit_logs', ['eventType' => 'LOGIN_BLOCKED']);
    }

    public function test_rate_limit_login_rechaza_sexta_solicitud_con_429_y_retry_after(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/auth/login', [
                'email' => 'nadie@test.com',
                'password' => 'Password1234',
            ])->assertStatus(401);
        }

        $respuesta = $this->postJson('/auth/login', [
            'email' => 'nadie@test.com',
            'password' => 'Password1234',
        ]);

        $respuesta->assertStatus(429);
        $respuesta->assertJsonPath('code', 'RATE_LIMITED');
        $respuesta->assertJsonPath('message', 'Demasiadas solicitudes. Intentá nuevamente más tarde.');
        $respuesta->assertHeader('Retry-After');
    }

    public function test_validacion_devuelve_400_con_mensaje_array_y_campos_desconocidos_rechazados(): void
    {
        $respuesta = $this->postJson('/auth/login', [
            'email' => 'no-es-email',
            'password' => '',
            'campoExtra' => true,
        ]);

        $respuesta->assertStatus(400);
        $respuesta->assertJsonPath('statusCode', 400);
        $respuesta->assertJsonPath('code', 'BAD_REQUEST');
        $this->assertIsArray($respuesta->json('message'));
        $this->assertNotEmpty($respuesta->json('message'));
        $respuesta->assertHeader('X-API-Version', '1');
        $respuesta->assertHeader('X-Request-Id');
    }

    public function test_registro_paciente_crea_usuario_persona_paciente_y_cookie(): void
    {
        $respuesta = $this->postJson('/auth/register-patient', [
            'email' => 'Paciente@Test.com',
            'password' => 'Password1234',
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '12345678',
            'birthDate' => '1992-08-20',
            'gender' => 'MALE',
            'phone' => '+5491112345678',
            'address' => 'Av. Cabildo 500',
        ]);

        $respuesta->assertStatus(201);
        $respuesta->assertJsonPath('user.email', 'paciente@test.com');
        $respuesta->assertJsonPath('user.role', 'PATIENT');
        $respuesta->assertJsonPath('user.roles', ['PATIENT']);
        $respuesta->assertJsonPath('user.status', 'ACTIVE');
        $respuesta->assertJsonPath('person.firstName', 'Juan');
        $respuesta->assertJsonPath('patient.personId', $respuesta->json('person.id'));
        $respuesta->assertJsonMissingPath('refresh_token');
        $respuesta->assertJsonPath('patient.clinicId', null);

        $cookie = $this->obtenerCookie($respuesta, 'refresh_token');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());

        $this->assertDatabaseHas('users', ['email' => 'paciente@test.com', 'clinicId' => null]);
        $this->assertDatabaseHas('persons', ['documentId' => '12345678', 'gender' => 'MALE']);
        $this->assertDatabaseHas('patients', ['clinicId' => null]);
        $this->assertDatabaseHas('email_outbox', ['to' => 'paciente@test.com', 'template' => 'welcome']);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'PATIENT_REGISTERED']);
    }

    public function test_registro_paciente_rechaza_clinic_id_por_no_ser_campo_del_dto(): void
    {
        $clinica = $this->crearClinica();

        $respuesta = $this->postJson('/auth/register-patient', [
            'email' => 'paciente@test.com',
            'password' => 'Password1234',
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '12345678',
            'clinicId' => $clinica,
        ]);

        $respuesta->assertStatus(400);
        $this->assertIsArray($respuesta->json('message'));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registro_paciente_duplicados_devuelven_409_y_rollback(): void
    {
        $payload = [
            'email' => 'dup@test.com',
            'password' => 'Password1234',
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '99999999',
        ];

        $this->postJson('/auth/register', $payload)->assertStatus(201);

        $this->postJson('/auth/register-patient', $payload)
            ->assertStatus(409)
            ->assertJsonPath('message', "El correo 'dup@test.com' ya se encuentra registrado");

        $this->postJson('/auth/register-patient', array_merge($payload, [
            'email' => 'otro@test.com',
        ]))
            ->assertStatus(409)
            ->assertJsonPath('message', "El documento '99999999' ya se encuentra registrado");

        $this->assertDatabaseMissing('users', ['email' => 'otro@test.com']);
    }

    public function test_registro_paciente_password_debil_es_rechazada(): void
    {
        $this->postJson('/auth/register-patient', [
            'email' => 'debil@test.com',
            'password' => 'Password123',
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '11111111',
        ])->assertStatus(400);
    }

    public function test_alta_profesional_requiere_admin_y_activa_cuenta_con_password_fuerte(): void
    {
        $clinica = $this->crearClinica('Clínica Norte');
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN'], 'ACTIVE', $clinica);
        $paciente = $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT']);
        $adminToken = $this->iniciarSesion($admin['email'], 'Password1234')['access_token'];
        $pacienteToken = $this->iniciarSesion($paciente['email'], 'Password1234')['access_token'];

        $payload = [
            'email' => 'profesional@test.com',
            'firstName' => 'Carlos',
            'lastName' => 'Pérez',
            'documentId' => '28765432',
            'licenseNumber' => 'MP-12345',
            'specialty' => 'Traumatología',
        ];

        $this->withHeader('Authorization', 'Bearer '.$pacienteToken)
            ->postJson('/auth/register-professional', $payload)
            ->assertStatus(403)
            ->assertJsonPath('message', 'Forbidden resource');

        $respuesta = $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->postJson('/auth/register-professional', $payload);

        $respuesta->assertStatus(201);
        $respuesta->assertJsonPath('message', 'Profesional registrado con estado PENDING. Enlace de activación enviado.');
        $respuesta->assertJsonPath('user.status', 'PENDING');
        $respuesta->assertJsonPath('user.role', 'STAFF');
        $respuesta->assertJsonPath('user.roles', ['STAFF']);
        $respuesta->assertJsonPath('professional.specialty', 'Traumatología');
        $respuesta->assertJsonPath('professional.licenseNumber', 'MP-12345');
        $token = $respuesta->json('activationToken');
        $this->assertIsString($token);
        $this->assertSame(64, strlen($token));
        $this->assertStringEndsWith('/activate-account?token='.$token, (string) $respuesta->json('activationLink'));

        $this->assertDatabaseHas('users', [
            'email' => 'profesional@test.com',
            'status' => 'PENDING',
            'clinicId' => $clinica,
            'activationTokenHash' => TokenSeguro::hash($token),
        ]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'PROFESSIONAL_REGISTERED']);

        $outbox = DB::table('email_outbox')->where('to', 'profesional@test.com')->where('template', 'activation')->first();
        $this->assertNotNull($outbox);
        $payloadCorreo = json_decode((string) $outbox->payload, true);
        $url = app(CifradorTokens::class)->descifrar($payloadCorreo['encryptedActivationUrl']);
        $this->assertStringContainsString('http://localhost:3000/activate-account?token='.$token, $url);

        // Antes de activar no puede iniciar sesión.
        $this->postJson('/auth/login', ['email' => 'profesional@test.com', 'password' => 'Password1234'])
            ->assertStatus(401);

        $activacion = $this->postJson('/auth/activate-account', [
            'token' => $token,
            'password' => 'NuevaPassword1234',
        ]);

        $activacion->assertStatus(200);
        $activacion->assertJsonPath('message', 'Cuenta activada exitosamente.');
        $activacion->assertJsonPath('user.status', 'ACTIVE');
        $activacion->assertJsonMissingPath('refresh_token');
        $this->assertNotNull($this->obtenerCookie($activacion, 'refresh_token'));
        $this->assertDatabaseHas('users', [
            'email' => 'profesional@test.com',
            'status' => 'ACTIVE',
            'activationTokenHash' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'ACCOUNT_ACTIVATED']);

        $this->postJson('/auth/activate-account', [
            'token' => $token,
            'password' => 'NuevaPassword1234',
        ])->assertStatus(400)->assertJsonPath('message', 'Token de activación inválido o ya utilizado');

        $this->iniciarSesion('profesional@test.com', 'NuevaPassword1234');
    }

    public function test_alta_profesional_validaciones_roles_y_duplicados(): void
    {
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->iniciarSesion($admin['email'], 'Password1234')['access_token'];

        $base = [
            'email' => 'prof@test.com',
            'firstName' => 'Ana',
            'lastName' => 'Gómez',
            'documentId' => '33445566',
            'licenseNumber' => 'MP-999',
            'specialty' => 'Kinesiología',
        ];

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/auth/register-professional', array_merge($base, ['roles' => ['ADMIN']]))
            ->assertStatus(400);

        $r = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/auth/register-professional', array_merge($base, ['roles' => ['PATIENT']]));
        $r->assertStatus(201);
        $r->assertJsonPath('user.roles', ['STAFF', 'PATIENT']);
        $r->assertJsonPath('user.role', 'STAFF');

        // Email duplicado.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/auth/register-professional', array_merge($base, ['documentId' => '00000001', 'licenseNumber' => 'MP-001']))
            ->assertStatus(409)
            ->assertJsonPath('message', "El correo 'prof@test.com' ya se encuentra registrado");

        // Matrícula duplicada con otro email/documento.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/auth/register-professional', array_merge($base, [
                'email' => 'prof2@test.com',
                'documentId' => '33445567',
            ]))
            ->assertStatus(409)
            ->assertJsonPath('message', "La matrícula 'MP-999' ya se encuentra registrada");
    }

    public function test_activacion_token_expirado_devuelve_400(): void
    {
        $admin = $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->iniciarSesion($admin['email'], 'Password1234')['access_token'];

        $respuesta = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/auth/register-professional', [
                'email' => 'expirado@test.com',
                'firstName' => 'Ana',
                'lastName' => 'Gómez',
                'documentId' => '33445566',
                'licenseNumber' => 'MP-777',
                'specialty' => 'Kinesiología',
            ]);
        $respuesta->assertStatus(201);
        $activationToken = $respuesta->json('activationToken');

        DB::table('users')->where('email', 'expirado@test.com')->update([
            'activationTokenExpiresAt' => now()->subMinute(),
        ]);

        $this->postJson('/auth/activate-account', [
            'token' => $activationToken,
            'password' => 'NuevaPassword1234',
        ])->assertStatus(400)
            ->assertJsonPath('message', 'El token de activación ha expirado (24h de validez)');
    }

    public function test_refresh_rota_token_en_cookie_y_detecta_reutilizacion(): void
    {
        $this->postJson('/auth/register-patient', [
            'email' => 'refresh@test.com',
            'password' => 'Password1234',
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '22222222',
        ])->assertStatus(201);

        $login = $this->postJson('/auth/login', ['email' => 'refresh@test.com', 'password' => 'Password1234']);
        $login->assertStatus(200);
        $tokenOriginal = (string) $this->obtenerCookie($login, 'refresh_token')->getValue();

        $rotable = $this->withCredentials()
            ->withUnencryptedCookie('refresh_token', $tokenOriginal)
            ->postJson('/auth/refresh', []);
        $rotable->assertStatus(200);
        $rotable->assertJsonStructure(['access_token']);
        $rotable->assertJsonMissingPath('refresh_token');
        $tokenNuevo = (string) $this->obtenerCookie($rotable, 'refresh_token')->getValue();
        $this->assertNotSame($tokenOriginal, $tokenNuevo);

        $this->assertDatabaseHas('refresh_tokens', [
            'tokenHash' => TokenSeguro::hash($tokenOriginal),
        ]);
        $filaVieja = DB::table('refresh_tokens')->where('tokenHash', TokenSeguro::hash($tokenOriginal))->first();
        $this->assertNotNull($filaVieja->revokedAt);
        $this->assertNotNull($filaVieja->replacedByTokenId);

        // Alias /refresh-token con token en body (fallback legacy).
        $alias = $this->postJson('/auth/refresh-token', ['refresh_token' => $tokenNuevo]);
        $alias->assertStatus(200);
        $tokenTercero = (string) $this->obtenerCookie($alias, 'refresh_token')->getValue();
        $this->assertNotSame($tokenNuevo, $tokenTercero);

        // Reutilizar el token viejo revoca toda la familia y audita.
        $this->withCredentials()
            ->withUnencryptedCookie('refresh_token', $tokenOriginal)
            ->postJson('/auth/refresh', [])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Refresh token inválido');

        $this->assertDatabaseHas('audit_logs', ['eventType' => 'REFRESH_TOKEN_REUSE']);
        $familia = $filaVieja->familyId;
        $this->assertSame(0, DB::table('refresh_tokens')->where('familyId', $familia)->whereNull('revokedAt')->count());

        // Incluso el token más reciente de la familia quedó revocado.
        $this->postJson('/auth/refresh', ['refresh_token' => $tokenTercero])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Refresh token inválido');
    }

    public function test_refresh_token_expirado_invalido_y_usuario_inactivo(): void
    {
        $usuario = $this->crearUsuario('refresh2@test.com', 'Password1234', ['PATIENT']);
        $token = $this->iniciarSesion($usuario['email'], 'Password1234')['refresh_token'];

        DB::table('refresh_tokens')->where('userId', $usuario['id'])->update([
            'expiresAt' => now()->subMinute(),
        ]);

        $this->postJson('/auth/refresh', ['refresh_token' => $token])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Refresh token expirado');

        $this->postJson('/auth/refresh', ['refresh_token' => 'token-inexistente'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Refresh token inválido');

        $usuario2 = $this->crearUsuario('refresh3@test.com', 'Password1234', ['PATIENT']);
        $token2 = $this->iniciarSesion($usuario2['email'], 'Password1234')['refresh_token'];
        DB::table('users')->where('id', $usuario2['id'])->update(['status' => 'INACTIVE']);

        $this->postJson('/auth/refresh', ['refresh_token' => $token2])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Usuario no habilitado');
    }

    public function test_logout_blacklistea_access_token_revoca_refresh_y_limpia_cookie(): void
    {
        $usuario = $this->crearUsuario('logout@test.com', 'Password1234', ['PATIENT']);
        $sesion = $this->iniciarSesion($usuario['email'], 'Password1234');

        $respuesta = $this->withCredentials()
            ->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->withUnencryptedCookie('refresh_token', (string) $sesion['refresh_token'])
            ->postJson('/auth/logout');

        $respuesta->assertStatus(200);
        $respuesta->assertJsonPath('message', 'Logged out successfully.');
        $cookie = $this->obtenerCookie($respuesta, 'refresh_token');
        $this->assertNotNull($cookie);
        $this->assertLessThan(time(), $cookie->getExpiresTime());
        $this->assertDatabaseHas('token_blacklist', [
            'token' => TokenSeguro::hash($sesion['access_token']),
        ]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'LOGOUT', 'actorUserId' => $usuario['id']]);

        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Token is revoked');

        $this->postJson('/auth/refresh', ['refresh_token' => $sesion['refresh_token']])
            ->assertStatus(401);
    }

    public function test_logout_all_incrementa_token_version_y_revoca_sesiones(): void
    {
        $usuario = $this->crearUsuario('all@test.com', 'Password1234', ['PATIENT']);
        $sesion1 = $this->iniciarSesion($usuario['email'], 'Password1234');
        $sesion2 = $this->iniciarSesion($usuario['email'], 'Password1234');

        $respuesta = $this->withHeader('Authorization', 'Bearer '.$sesion1['access_token'])
            ->postJson('/auth/logout-all');
        $respuesta->assertStatus(200)->assertJsonPath('message', 'Todas las sesiones fueron cerradas.');

        $this->assertDatabaseHas('users', ['id' => $usuario['id'], 'tokenVersion' => 1]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'LOGOUT_ALL']);

        $this->withHeader('Authorization', 'Bearer '.$sesion1['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Token is no longer valid');

        $this->withHeader('Authorization', 'Bearer '.$sesion2['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(401);

        $this->postJson('/auth/refresh', ['refresh_token' => $sesion1['refresh_token']])
            ->assertStatus(401);
    }

    public function test_perfil_consulta_y_actualizacion_limitada(): void
    {
        $clinicaId = $this->crearClinica();
        $seguroId = (string) \Illuminate\Support\Str::uuid();
        DB::table('health_insurances')->insert([
            'id' => $seguroId,
            'name' => 'OSDE',
            'coverageDetails' => '210',
            'createdAt' => now(),
        ]);

        $registro = $this->postJson('/auth/register-patient', [
            'email' => 'perfil@test.com',
            'password' => 'Password1234',
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '55555555',
        ]);
        $registro->assertStatus(201);
        $token = $registro->json('access_token');

        $perfil = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/auth/profile');
        $perfil->assertStatus(200);
        $perfil->assertJsonPath('email', 'perfil@test.com');
        $perfil->assertJsonPath('firstName', 'Juan');
        $perfil->assertJsonPath('personId', $registro->json('person.id'));
        $perfil->assertJsonPath('patientId', $registro->json('patient.id'));
        $perfil->assertJsonPath('role', 'PATIENT');
        $perfil->assertJsonPath('roles', ['PATIENT']);

        $actualizado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/auth/profile', [
                'firstName' => 'Juan Carlos',
                'phone' => '+5491100000000',
                'healthInsuranceId' => $seguroId,
                'nroAfiliado' => 'ABC123',
            ]);
        $actualizado->assertStatus(200);
        $actualizado->assertJsonPath('firstName', 'Juan Carlos');
        $actualizado->assertJsonPath('phone', '+5491100000000');
        $actualizado->assertJsonPath('obraSocial', 'OSDE');
        $actualizado->assertJsonPath('nroAfiliado', 'ABC123');

        // El email no es parte del DTO de perfil propio: se rechaza.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/auth/profile', ['email' => 'otro@test.com'])
            ->assertStatus(400);
        $this->assertDatabaseHas('users', ['id' => $perfil->json('userId'), 'email' => 'perfil@test.com']);
    }

    public function test_cambio_de_contrasena_valida_actual_revoca_sesiones_y_exige_politica(): void
    {
        $usuario = $this->crearUsuario('pass@test.com', 'Password1234', ['PATIENT']);
        $sesion = $this->iniciarSesion($usuario['email'], 'Password1234');

        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->postJson('/auth/change-password', [
                'currentPassword' => 'Incorrecta1234',
                'newPassword' => 'NuevaPassword1234',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'La contraseña actual es incorrecta');

        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->postJson('/auth/change-password', [
                'currentPassword' => 'Password1234',
                'newPassword' => 'Password1234',
            ])
            ->assertStatus(400)
            ->assertJsonPath('message', 'La nueva contraseña debe ser diferente a la actual');

        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->postJson('/auth/change-password', [
                'currentPassword' => 'Password1234',
                'newPassword' => 'debil',
            ])
            ->assertStatus(400);

        $ok = $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->postJson('/auth/change-password', [
                'currentPassword' => 'Password1234',
                'newPassword' => 'NuevaPassword1234',
            ]);
        $ok->assertStatus(200)->assertJsonPath('message', 'Contraseña actualizada exitosamente');
        $this->assertDatabaseHas('users', ['id' => $usuario['id'], 'tokenVersion' => 1]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'PASSWORD_CHANGED']);

        $this->withHeader('Authorization', 'Bearer '.$sesion['access_token'])
            ->getJson('/auth/profile')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Token is no longer valid');

        $this->postJson('/auth/refresh', ['refresh_token' => $sesion['refresh_token']])
            ->assertStatus(401);

        $this->postJson('/auth/login', ['email' => 'pass@test.com', 'password' => 'Password1234'])
            ->assertStatus(401);
        $this->iniciarSesion('pass@test.com', 'NuevaPassword1234');
    }

    public function test_forgot_y_reset_password_flujo_completo_y_token_unico(): void
    {
        $usuario = $this->crearUsuario('reset@test.com', 'Password1234', ['PATIENT']);
        DB::table('persons')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'firstName' => 'Ana',
            'lastName' => 'López',
            'documentId' => '77777777',
            'gender' => 'FEMALE',
            'email' => 'reset@test.com',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $sesion = $this->iniciarSesion($usuario['email'], 'Password1234');

        // Email inexistente responde 200 sin encolar correo (anti-enumeración).
        $this->postJson('/auth/forgot-password', ['email' => 'noexiste@test.com'])->assertStatus(200);
        $this->assertDatabaseCount('email_outbox', 0);

        $this->postJson('/auth/forgot-password', ['email' => 'reset@test.com'])->assertStatus(200);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'PASSWORD_RESET_REQUEST']);

        $outbox = DB::table('email_outbox')->where('to', 'reset@test.com')->where('template', 'reset-password')->first();
        $this->assertNotNull($outbox);
        $payload = json_decode((string) $outbox->payload, true);
        $this->assertSame('Ana', $payload['firstName']);
        $url = app(CifradorTokens::class)->descifrar($payload['encryptedResetUrl']);
        $token = $this->extraerTokenDeUrl($url);
        $this->assertSame(64, strlen($token));
        $this->assertStringStartsWith('http://localhost:3000/reset-password?token=', $url);

        $fila = DB::table('password_reset_tokens')->where('userId', $usuario['id'])->first();
        $this->assertNotNull($fila);
        $this->assertSame(TokenSeguro::hash($token), $fila->tokenHash);

        $this->postJson('/auth/reset-password', ['token' => $token, 'password' => 'debil'])
            ->assertStatus(400);

        $this->postJson('/auth/reset-password', [
            'token' => $token,
            'password' => 'OtraPassword1234',
        ])->assertStatus(200);

        $this->assertDatabaseHas('users', ['id' => $usuario['id'], 'tokenVersion' => 1]);
        $this->assertDatabaseHas('audit_logs', ['eventType' => 'PASSWORD_RESET']);
        $this->postJson('/auth/refresh', ['refresh_token' => $sesion['refresh_token']])->assertStatus(401);

        // Token ya utilizado.
        $this->postJson('/auth/reset-password', [
            'token' => $token,
            'password' => 'OtraPassword1234',
        ])->assertStatus(400)->assertJsonPath('message', 'Token inválido o expirado');

        $this->postJson('/auth/login', ['email' => 'reset@test.com', 'password' => 'Password1234'])->assertStatus(401);
        $this->iniciarSesion('reset@test.com', 'OtraPassword1234');
    }

    public function test_jwt_invalido_ausente_y_secreto_corto(): void
    {
        $this->getJson('/auth/profile')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthorized');

        $this->withHeader('Authorization', 'Bearer token.mal.formado')
            ->getJson('/auth/profile')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthorized');

        $this->withHeader('Authorization', 'Bearer token.mal.formado')
            ->getJson('/auth/profile')
            ->assertHeader('X-API-Version', '1')
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);

        config(['kinesiology.jwt.secret' => 'corto']);
        $this->expectException(\RuntimeException::class);
        new \App\Compartido\Infraestructura\Seguridad\ServicioJwt();
    }

    public function test_cookie_refresh_es_secure_en_produccion_o_configuracion(): void
    {
        $this->crearUsuario('secure@test.com', 'Password1234', ['PATIENT']);
        config(['kinesiology.refresh.cookie.segura' => true]);

        $respuesta = $this->postJson('/auth/login', [
            'email' => 'secure@test.com',
            'password' => 'Password1234',
        ]);
        $respuesta->assertStatus(200);
        $cookie = $this->obtenerCookie($respuesta, 'refresh_token');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
    }
}
