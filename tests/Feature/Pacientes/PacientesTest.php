<?php

namespace Tests\Feature\Pacientes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PacientesTest extends TestCase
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

    private function auth(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_post_patients_crea_paciente_y_persona(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->token('admin@test.com');

        $res = $this->auth($token)->postJson('/patients', [
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => '12345678',
            'email' => 'juan@example.com',
            'clinicId' => $this->clinicaA,
            'nroAfiliado' => 'ABC123',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('person.firstName', 'Juan')
            ->assertJsonPath('person.lastName', 'Pérez')
            ->assertJsonPath('person.documentId', '12345678')
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('nroAfiliado', 'ABC123')
            ->assertJsonPath('medicalHistory', null);

        $this->assertDatabaseHas('patients', ['id' => $res->json('id'), 'clinicId' => $this->clinicaA]);
        $this->assertDatabaseHas('persons', ['documentId' => '12345678', 'firstName' => 'Juan']);

        // Empty strings en campos opcionales no deben romper (nullable UUID/date).
        $res2 = $this->auth($token)->postJson('/patients', [
            'firstName' => 'Maria',
            'lastName' => 'Lopez',
            'documentId' => '99999999',
            'birthDate' => '',
            'email' => '',
            'phone' => '',
            'healthInsuranceId' => '',
            'obraSocialId' => '',
            'prepagaId' => '',
            'clinicId' => $this->clinicaA,
            'nroAfiliado' => '',
        ]);
        $res2->assertStatus(201)->assertJsonPath('person.documentId', '99999999');
    }

    public function test_listado_paginado_busqueda_y_scope_clinica(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('staffB@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaB);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenA = $this->token('staffA@test.com');
        $tokenB = $this->token('staffB@test.com');

        $p1 = $this->auth($tokenAdmin)->postJson('/patients', [
            'firstName' => 'Ana', 'lastName' => 'Gómez', 'documentId' => '100', 'clinicId' => $this->clinicaA,
        ])->assertStatus(201)->json('id');
        $this->auth($tokenAdmin)->postJson('/patients', [
            'firstName' => 'Bruno', 'lastName' => 'Paz', 'documentId' => '200', 'clinicId' => $this->clinicaB,
        ])->assertStatus(201);

        $listA = $this->auth($tokenA)->getJson('/patients?search=ana');
        $listA->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $p1)
            ->assertJsonPath('data.0.person.firstName', 'Ana');

        $this->auth($tokenB)->getJson('/patients')->assertStatus(200)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.person.firstName', 'Bruno');
        $this->auth($tokenAdmin)->getJson('/patients')->assertStatus(200)->assertJsonPath('meta.total', 2);
    }

    public function test_me_show_update_archive_restore(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $token = $this->token('admin@test.com');

        $created = $this->auth($token)->postJson('/patients', [
            'firstName' => 'Ana', 'lastName' => 'Gómez', 'documentId' => '30111222', 'clinicId' => $this->clinicaA,
        ])->assertStatus(201);
        $id = (string) $created->json('id');
        $personId = (string) $created->json('personId');

        $pacienteUser = $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaA);
        DB::table('persons')->where('id', $personId)->update(['userId' => $pacienteUser['id']]);
        $tokenPaciente = $this->token('paciente@test.com');

        $this->auth($tokenPaciente)->getJson('/patients/me')
            ->assertStatus(200)
            ->assertJsonPath('id', $id)
            ->assertJsonPath('person.documentId', '30111222');

        $this->auth($token)->getJson('/patients/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('person.firstName', 'Ana');

        $this->auth($token)->patchJson('/patients/'.$id, ['firstName' => 'Ana María', 'nroAfiliado' => '999'])
            ->assertStatus(200)
            ->assertJsonPath('person.firstName', 'Ana María')
            ->assertJsonPath('nroAfiliado', '999');

        $this->auth($token)->patchJson('/patients/'.$id.'/archive')
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', fn ($v) => $v !== null);

        $this->auth($token)->getJson('/patients/'.$id)->assertStatus(404);
        $this->auth($token)->getJson('/patients/'.$id.'/archived')->assertStatus(200)->assertJsonPath('id', $id);

        $this->auth($token)->patchJson('/patients/'.$id.'/restore')
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', null);

        $this->auth($token)->getJson('/patients/'.$id)->assertStatus(200)->assertJsonPath('id', $id);
    }

    public function test_validacion_scope_y_conflicto_documento(): void
    {
        $this->postJson('/patients', ['firstName' => 'X', 'lastName' => 'Y', 'documentId' => '9'])->assertStatus(401);

        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenA = $this->token('staffA@test.com');

        $this->auth($tokenAdmin)->postJson('/patients', [
            'firstName' => 'Ana', 'lastName' => 'Gómez', 'documentId' => '1', 'clinicId' => $this->clinicaA, 'hacker' => true,
        ])->assertStatus(400)->assertJsonPath('code', 'BAD_REQUEST');

        $p1 = $this->auth($tokenAdmin)->postJson('/patients', [
            'firstName' => 'Ana', 'lastName' => 'Gómez', 'documentId' => '100', 'clinicId' => $this->clinicaA,
        ])->assertStatus(201)->json('id');
        $p2 = $this->auth($tokenAdmin)->postJson('/patients', [
            'firstName' => 'Bruno', 'lastName' => 'Paz', 'documentId' => '200', 'clinicId' => $this->clinicaB,
        ])->assertStatus(201)->json('id');

        $this->auth($tokenA)->getJson('/patients/'.$p2)->assertStatus(404);
        $this->auth($tokenAdmin)->patchJson('/patients/'.$p2, ['documentId' => '100'])->assertStatus(409);
        $this->auth($tokenAdmin)->patchJson('/patients/'.$p1.'/restore')->assertStatus(400);
    }
}
