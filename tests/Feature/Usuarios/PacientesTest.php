<?php

namespace Tests\Feature\Usuarios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Aplicacion\Servicios\PacientesService;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PacientesTest extends TestCase
{
    use RefreshDatabase;

    private string $clinicaId;

    private string $otraClinicaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinicaId = $this->crearClinica('Clínica Pacientes');
        $this->otraClinicaId = $this->crearClinica('Clínica Otra');
    }

    private function crearPersona(
        string $nombre = 'Juan',
        string $apellido = 'Pérez',
        ?string $documento = null,
        ?string $userId = null,
    ): string {
        $personId = (string) Str::uuid();
        $documento ??= (string) random_int(10000000, 99999999);

        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => $nombre,
            'lastName' => $apellido,
            'documentId' => $documento,
            'gender' => 'NOT_SPECIFIED',
            'userId' => $userId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $personId;
    }

    /**
     * @return array{patientId: string, personId: string}
     */
    private function crearPaciente(
        string $clinicaId,
        string $nombre = 'Juan',
        string $apellido = 'Pérez',
        ?string $documento = null,
        ?string $userId = null,
    ): array {
        $personId = $this->crearPersona($nombre, $apellido, $documento, $userId);

        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $clinicaId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['patientId' => $patientId, 'personId' => $personId];
    }

    private function tokenPara(string $email): string
    {
        return $this->iniciarSesion($email, 'Password1234')['access_token'];
    }

    public function test_servicio_rechaza_no_admin_sin_scope(): void
    {
        $servicio = new PacientesService();
        $usuarios = [
            new UsuarioAutenticado('u1', 'u1@test.com', $this->clinicaId, 'STAFF', ['STAFF'], 0),
            new UsuarioAutenticado('u2', 'u2@test.com', $this->clinicaId, 'CLINIC_ADMIN', ['CLINIC_ADMIN'], 0),
        ];

        foreach ($usuarios as $usuario) {
            try {
                $servicio->listar(['page' => 1], $usuario, null);
                $this->fail('Debe rechazar no-admin sin clínica');
            } catch (ExcepcionNoEncontrada $excepcion) {
                $this->assertSame('Resource not found', $excepcion->getMessage());
            }
        }
    }

    public function test_servicio_crea_reutilizando_persona_por_documento_y_por_id(): void
    {
        $servicio = new PacientesService();
        $usuario = new UsuarioAutenticado('admin-1', 'admin@test.com', null, 'ADMIN', ['ADMIN'], 0);

        $personaPorDocumento = $this->crearPersona('Ana', 'Gómez', '99887766');
        $personaPorId = $this->crearPersona('Luis', 'Paz');

        $creadoPorDocumento = $servicio->crear([
            'firstName' => 'Otro',
            'lastName' => 'Nombre',
            'documentId' => '99887766',
        ], $usuario, $this->clinicaId);

        $this->assertSame($personaPorDocumento, $creadoPorDocumento['personId']);
        $this->assertSame(1, DB::table('persons')->where('documentId', '99887766')->count());

        $creadoPorId = $servicio->crear([
            'personId' => $personaPorId,
            'firstName' => 'Ignorado',
            'lastName' => 'Ignorado',
            'documentId' => '00000000',
        ], $usuario, $this->otraClinicaId);

        $this->assertSame($personaPorId, $creadoPorId['personId']);
        $this->assertSame($this->otraClinicaId, $creadoPorId['clinicId']);
        $this->assertSame(1, DB::table('persons')->where('id', $personaPorId)->count());
    }

    public function test_staff_lista_pacientes_de_su_clinica_con_busqueda_y_meta(): void
    {
        $this->crearPaciente($this->clinicaId, 'Juan', 'Pérez', '11111111');
        $this->crearPaciente($this->clinicaId, 'Ana', 'Gómez', '22222222');
        $this->crearPaciente($this->otraClinicaId, 'Carlos', 'López', '33333333');

        $staff = $this->crearUsuario('staff-pac@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $token = $this->tokenPara($staff['email']);

        $respuesta = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/pacientes');
        $respuesta->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.limit', 20)
            ->assertJsonPath('meta.pageCount', 1)
            ->assertJsonPath('meta.hasNext', false)
            ->assertJsonPath('meta.hasPrevious', false);

        $this->assertCount(2, $respuesta->json('data'));

        $busqueda = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/pacientes?search=juan');
        $busqueda->assertStatus(200)->assertJsonPath('meta.total', 1);
        $this->assertSame('Juan', $busqueda->json('data.0.person.firstName'));

        $paginado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/pacientes?page=1&limit=1');
        $paginado->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.limit', 1)
            ->assertJsonPath('meta.pageCount', 2)
            ->assertJsonPath('meta.hasNext', true);
        $this->assertCount(1, $paginado->json('data'));
    }

    public function test_staff_no_puede_listar_otra_clinica_y_admin_lista_todas(): void
    {
        $this->crearPaciente($this->clinicaId);
        $this->crearPaciente($this->otraClinicaId);

        $staff = $this->crearUsuario('staff-scope@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $tokenStaff = $this->tokenPara($staff['email']);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$tokenStaff,
            'X-Clinic-Id' => $this->otraClinicaId,
        ])->getJson('/pacientes')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');

        $this->flushHeaders();

        $admin = $this->crearUsuario('admin-pac@test.com', 'Password1234', ['ADMIN']);
        $tokenAdmin = $this->tokenPara($admin['email']);

        $this->withHeader('Authorization', 'Bearer '.$tokenAdmin)->getJson('/pacientes')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2);

        $this->withHeaders([
            'Authorization' => 'Bearer '.$tokenAdmin,
            'X-Clinic-Id' => $this->otraClinicaId,
        ])->getJson('/pacientes')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_crear_paciente_por_http_reutiliza_persona_existente(): void
    {
        $staff = $this->crearUsuario('staff-crear@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $token = $this->tokenPara($staff['email']);

        $creado = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/pacientes', [
            'firstName' => 'Lucía',
            'lastName' => 'Fernández',
            'documentId' => '44556677',
            'birthDate' => '1992-04-15',
            'gender' => 'FEMALE',
            'phone' => '555-0001',
            'email' => 'lucia@test.com',
        ]);

        $creado->assertStatus(201)
            ->assertJsonPath('clinicId', $this->clinicaId)
            ->assertJsonPath('person.firstName', 'Lucía')
            ->assertJsonPath('person.documentId', '44556677')
            ->assertJsonPath('archivedAt', null);

        $patientId = (string) $creado->json('id');
        $this->assertNotSame('', $patientId);
        $this->assertDatabaseHas('patients', ['id' => $patientId, 'clinicId' => $this->clinicaId]);

        $personaExistente = $this->crearPersona('Pedro', 'Ruiz', '77777777');
        $antes = DB::table('persons')->count();

        $reutilizado = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/pacientes', [
            'personId' => $personaExistente,
            'firstName' => 'Pedro',
            'lastName' => 'Ruiz',
            'documentId' => '77777777',
        ]);

        $reutilizado->assertStatus(201)
            ->assertJsonPath('personId', $personaExistente);
        $this->assertSame($antes, DB::table('persons')->count());
    }

    public function test_crear_paciente_valida_campos_y_rechaza_propiedades_desconocidas(): void
    {
        $staff = $this->crearUsuario('staff-val@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $token = $this->tokenPara($staff['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/pacientes', [
            'lastName' => 'SinNombre',
            'documentId' => '123',
        ])->assertStatus(400)
            ->assertJsonPath('code', 'BAD_REQUEST');

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/pacientes', [
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '12345678',
            'campoDesconocido' => 'x',
        ])->assertStatus(400)
            ->assertJsonPath('code', 'BAD_REQUEST');
    }

    public function test_no_admin_sin_clinica_asignada_recibe_404(): void
    {
        $staff = $this->crearUsuario('staff-sin-clinica@test.com', 'Password1234', ['STAFF']);
        $token = $this->tokenPara($staff['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/pacientes')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found');

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/pacientes', [
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '12345678',
        ])->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found');
    }

    public function test_muestra_paciente_y_restringe_por_clinica(): void
    {
        $propio = $this->crearPaciente($this->clinicaId, 'María', 'Sosa');
        $ajeno = $this->crearPaciente($this->otraClinicaId, 'Diego', 'Torres');

        $staff = $this->crearUsuario('staff-show-pac@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $tokenStaff = $this->tokenPara($staff['email']);

        $this->withHeader('Authorization', 'Bearer '.$tokenStaff)
            ->getJson('/pacientes/'.$propio['patientId'])
            ->assertStatus(200)
            ->assertJsonPath('id', $propio['patientId'])
            ->assertJsonPath('person.firstName', 'María');

        $this->withHeader('Authorization', 'Bearer '.$tokenStaff)
            ->getJson('/pacientes/'.$ajeno['patientId'])
            ->assertStatus(404)
            ->assertJsonPath('message', 'Patient '.$ajeno['patientId'].' not found');

        $admin = $this->crearUsuario('admin-show-pac@test.com', 'Password1234', ['ADMIN']);
        $tokenAdmin = $this->tokenPara($admin['email']);

        $this->withHeader('Authorization', 'Bearer '.$tokenAdmin)
            ->getJson('/pacientes/'.$ajeno['patientId'])
            ->assertStatus(200)
            ->assertJsonPath('id', $ajeno['patientId']);
    }

    public function test_me_devuelve_paciente_del_usuario_autenticado(): void
    {
        $usuario = $this->crearUsuario('paciente-me@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaId);
        $paciente = $this->crearPaciente($this->clinicaId, 'Elena', 'Vega', null, (string) $usuario['id']);

        $token = $this->tokenPara($usuario['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/pacientes/me')
            ->assertStatus(200)
            ->assertJsonPath('id', $paciente['patientId'])
            ->assertJsonPath('person.firstName', 'Elena');

        $otro = $this->crearUsuario('sin-perfil@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaId);
        $tokenOtro = $this->tokenPara($otro['email']);

        $this->withHeader('Authorization', 'Bearer '.$tokenOtro)
            ->getJson('/pacientes/me')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Perfil de paciente no encontrado');
    }

    public function test_actualizar_paciente_sin_cambiar_clinica_y_rechaza_documento_duplicado(): void
    {
        $paciente = $this->crearPaciente($this->clinicaId, 'Rosa', 'Díaz', '55555555');
        $this->crearPaciente($this->otraClinicaId, 'Otro', 'Paciente', '66666666');

        $staff = $this->crearUsuario('staff-upd@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $token = $this->tokenPara($staff['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/pacientes/'.$paciente['patientId'], [
                'firstName' => 'Rosalía',
                'nroAfiliado' => 'OS-12345',
            ])
            ->assertStatus(200)
            ->assertJsonPath('person.firstName', 'Rosalía')
            ->assertJsonPath('nroAfiliado', 'OS-12345')
            ->assertJsonPath('clinicId', $this->clinicaId);

        $this->assertDatabaseHas('persons', [
            'id' => $paciente['personId'],
            'firstName' => 'Rosalía',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/pacientes/'.$paciente['patientId'], [
                'documentId' => '66666666',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CONFLICT')
            ->assertJsonPath('message', "Person with document ID '66666666' already exists");
    }

    public function test_archivar_listar_archivados_y_restaurar(): void
    {
        $paciente = $this->crearPaciente($this->clinicaId, 'Archivable', 'Test', '88888888');

        $staff = $this->crearUsuario('staff-arch@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
        $token = $this->tokenPara($staff['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/pacientes/'.$paciente['patientId'].'/archive')
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', fn ($valor) => $valor !== null)
            ->assertJsonPath('archivedByUserId', $staff['id']);

        $this->assertNotNull(DB::table('patients')->where('id', $paciente['patientId'])->value('archivedAt'));
        $this->assertNotNull(DB::table('persons')->where('id', $paciente['personId'])->value('archivedAt'));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/pacientes/'.$paciente['patientId'])
            ->assertStatus(404);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/pacientes')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 0);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/pacientes/'.$paciente['patientId'].'/archived')
            ->assertStatus(200)
            ->assertJsonPath('id', $paciente['patientId']);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/pacientes/'.$paciente['patientId'].'/restore')
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', null);

        $this->assertNull(DB::table('patients')->where('id', $paciente['patientId'])->value('archivedAt'));
        $this->assertNull(DB::table('persons')->where('id', $paciente['personId'])->value('archivedAt'));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/pacientes/'.$paciente['patientId'].'/restore')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Patient '.$paciente['patientId'].' is not archived');
    }

    public function test_paciente_no_accede_al_modulo_y_requiere_autenticacion(): void
    {
        $usuario = $this->crearUsuario('paciente-forbid@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaId);
        $token = $this->tokenPara($usuario['email']);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/pacientes')
            ->assertStatus(403);

        $this->flushHeaders();

        $this->getJson('/pacientes')->assertStatus(401);
        $this->postJson('/pacientes', [])->assertStatus(401);
    }
}
