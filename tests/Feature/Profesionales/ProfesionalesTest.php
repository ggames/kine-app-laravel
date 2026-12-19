<?php

namespace Tests\Feature\Profesionales;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProfesionalesTest extends TestCase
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

    private function tokenAdmin(): string
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);

        return $this->iniciarSesion('admin@test.com', 'Password1234')['access_token'];
    }

    private function tokenStaff(string $email, ?string $clinicId): string
    {
        $this->crearUsuario($email, 'Password1234', ['STAFF'], 'ACTIVE', $clinicId);

        return $this->iniciarSesion($email, 'Password1234')['access_token'];
    }

    /**
     * @return array{userId: string, personId: string}
     */
    private function personaConUsuario(string $email, ?string $clinicId, string $documento): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['STAFF'], 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Persona',
            'lastName' => 'Existente',
            'documentId' => $documento,
            'gender' => 'NOT_SPECIFIED',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['userId' => (string) $usuario['id'], 'personId' => $personId];
    }

    private function crearProfesionalAdmin(string $token, string $documento, string $matricula): string
    {
        return (string) $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/professionals', [
                'firstName' => 'Carlos',
                'lastName' => 'Pérez',
                'specialty' => 'Traumatología',
                'documentId' => $documento,
                'licenseNumber' => $matricula,
                'email' => strtolower($matricula).'@example.com',
            ])
            ->assertStatus(201)
            ->json('id');
    }

    public function test_admin_crea_profesional_y_endpoints_publicos_no_exponen_datos_sensibles(): void
    {
        $token = $this->tokenAdmin();

        $creado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/professionals', [
                'firstName' => 'Carlos',
                'lastName' => 'Pérez',
                'specialty' => 'Traumatología',
                'documentId' => '28765432',
                'licenseNumber' => 'MP-12345',
                'email' => 'carlos@example.com',
                'phone' => '+5491112345678',
            ]);

        $creado->assertStatus(201)
            ->assertJsonPath('specialty', 'Traumatología')
            ->assertJsonPath('licenseNumber', 'MP-12345')
            ->assertJsonPath('isActive', true)
            ->assertJsonPath('person.firstName', 'Carlos')
            ->assertJsonPath('person.documentId', '28765432');

        $id = (string) $creado->json('id');

        $listado = $this->getJson('/professionals?search=carlos');
        $listado->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.firstName', 'Carlos')
            ->assertJsonPath('data.0.lastName', 'Pérez')
            ->assertJsonPath('data.0.specialty', 'Traumatología')
            ->assertJsonMissingPath('data.0.documentId')
            ->assertJsonMissingPath('data.0.person');

        $this->getJson('/professionals/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id)
            ->assertJsonPath('firstName', 'Carlos')
            ->assertJsonPath('lastName', 'Pérez')
            ->assertJsonPath('specialty', 'Traumatología')
            ->assertJsonMissingPath('documentId');

        $inexistente = (string) Str::uuid();
        $this->getJson('/professionals/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', "Professional {$inexistente} not found");

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/professionals/admin/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('person.documentId', '28765432')
            ->assertJsonPath('person.email', 'carlos@example.com');
    }

    public function test_staff_con_scope_crea_y_lista_solo_su_clinica(): void
    {
        $staffA = $this->tokenStaff('staffa@test.com', $this->clinicaA);
        $staffB = $this->tokenStaff('staffb@test.com', $this->clinicaB);
        $staffSinClinica = $this->tokenStaff('staffnone@test.com', null);

        $personaA = $this->personaConUsuario('persona.a@test.com', $this->clinicaA, '30000001');
        $personaB = $this->personaConUsuario('persona.b@test.com', $this->clinicaB, '30000002');

        // Staff A crea profesional sobre persona de su clínica.
        $creado = $this->withHeader('Authorization', 'Bearer '.$staffA)
            ->postJson('/professionals', [
                'personId' => $personaA['personId'],
                'firstName' => 'Persona',
                'lastName' => 'Existente',
                'specialty' => 'Kinesiología',
                'documentId' => '30000001',
            ]);
        $creado->assertStatus(201)
            ->assertJsonPath('personId', $personaA['personId'])
            ->assertJsonPath('specialty', 'Kinesiología');

        $profA = (string) $creado->json('id');

        // Staff B no puede crear con persona de clínica A.
        $this->withHeader('Authorization', 'Bearer '.$staffB)
            ->postJson('/professionals', [
                'personId' => $personaA['personId'],
                'firstName' => 'Persona',
                'lastName' => 'Existente',
                'specialty' => 'Kinesiología',
                'documentId' => '30000001',
            ])
            ->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found');

        // Staff sin clínica recibe 404 Resource not found.
        $this->withHeader('Authorization', 'Bearer '.$staffSinClinica)
            ->getJson('/professionals/admin')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found');

        // Staff A ve su profesional y no el de otra clínica.
        $adminA = $this->tokenAdmin();
        $this->withHeader('Authorization', 'Bearer '.$adminA)
            ->postJson('/professionals', [
                'firstName' => 'Otra',
                'lastName' => 'Clínica',
                'specialty' => 'Fisioterapia',
                'documentId' => '30000003',
            ])->assertStatus(201);

        $listadoA = $this->withHeader('Authorization', 'Bearer '.$staffA)
            ->getJson('/professionals/admin');
        $listadoA->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $profA);

        $this->withHeader('Authorization', 'Bearer '.$staffB)
            ->getJson('/professionals/admin/'.$profA)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Professional not found');

        $this->withHeader('Authorization', 'Bearer '.$staffA)
            ->getJson('/professionals/admin/'.$profA)
            ->assertStatus(200)
            ->assertJsonPath('person.user.clinicId', $this->clinicaA);

        // Filtro público por clínica usando la clínica del usuario de la persona.
        $this->getJson('/professionals?clinicId='.$this->clinicaA)
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $profA);
    }

    public function test_actualizar_desactivar_reactivar_y_conflictos(): void
    {
        $token = $this->tokenAdmin();
        $primero = $this->crearProfesionalAdmin($token, '28765432', 'MP-1');
        $segundo = $this->crearProfesionalAdmin($token, '28765433', 'MP-2');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/professionals/'.$primero, [
                'firstName' => 'Carlos Alberto',
                'specialty' => 'Kinesiología',
                'email' => 'nuevo@example.com',
            ])
            ->assertStatus(200)
            ->assertJsonPath('person.firstName', 'Carlos Alberto')
            ->assertJsonPath('specialty', 'Kinesiología')
            ->assertJsonPath('person.email', 'nuevo@example.com');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/professionals/'.$primero, ['documentId' => '28765433'])
            ->assertStatus(409)
            ->assertJsonPath('message', "Person with document ID '28765433' already exists");

        $desactivado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/professionals/'.$primero.'/deactivate');
        $desactivado->assertStatus(200)
            ->assertJsonPath('isActive', false)
            ->assertJsonPath('deactivatedAt', fn ($valor) => $valor !== null);

        $this->getJson('/professionals')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $segundo);

        $this->getJson('/professionals?includeInactive=true')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 2);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/professionals/'.$primero.'/reactivate')
            ->assertStatus(200)
            ->assertJsonPath('isActive', true)
            ->assertJsonPath('deactivatedAt', null);

        // Matrícula duplicada.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/professionals', [
                'firstName' => 'Otro',
                'lastName' => 'Más',
                'specialty' => 'Otro',
                'documentId' => '28765434',
                'licenseNumber' => 'MP-1',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', "License number 'MP-1' already exists");
    }

    public function test_roles_y_validacion(): void
    {
        $this->postJson('/professionals', [])->assertStatus(401);
        $this->withHeader('Authorization', 'Bearer '.$this->tokenAdmin())
            ->postJson('/professionals', [
                'firstName' => 'Ana',
                'lastName' => 'Gómez',
                'specialty' => 'Kinesiología',
                'documentId' => '12345678',
                'campoDesconocido' => true,
            ])
            ->assertStatus(400);

        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT']);
        $paciente = $this->iniciarSesion('paciente@test.com', 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$paciente)
            ->getJson('/professionals/admin')
            ->assertStatus(403);
        $this->withHeader('Authorization', 'Bearer '.$paciente)
            ->postJson('/professionals', [])
            ->assertStatus(403);
    }
}
