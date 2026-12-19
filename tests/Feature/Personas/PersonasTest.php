<?php

namespace Tests\Feature\Personas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PersonasTest extends TestCase
{
    use RefreshDatabase;

    private function tokenStaff(): string
    {
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF']);

        return $this->iniciarSesion('staff@test.com', 'Password1234')['access_token'];
    }

    public function test_crud_y_listado_paginado_de_personas(): void
    {
        $token = $this->tokenStaff();

        $creada = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Ana',
                'lastName' => 'Gómez',
                'documentId' => '30111222',
                'email' => 'ana@example.com',
            ]);

        $creada->assertStatus(201)
            ->assertJsonPath('firstName', 'Ana')
            ->assertJsonPath('gender', 'NOT_SPECIFIED');

        $id = (string) $creada->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Bruno',
                'lastName' => 'Paz',
                'documentId' => '30999888',
            ])
            ->assertStatus(201);

        $listado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/persons?search=ana&page=1&limit=10');

        $listado->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.patient', null)
            ->assertJsonPath('data.0.professional', null);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/persons/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('documentId', '30111222')
            ->assertJsonPath('user', null);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/persons/'.$id, ['firstName' => 'Ana María'])
            ->assertStatus(200)
            ->assertJsonPath('firstName', 'Ana María');
    }

    public function test_duplicado_documento_devuelve_409_en_crear_y_actualizar(): void
    {
        $token = $this->tokenStaff();

        $primera = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Ana',
                'lastName' => 'Gómez',
                'documentId' => '30111222',
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Otra',
                'lastName' => 'Persona',
                'documentId' => '30111222',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', "Person with document ID '30111222' already exists");

        $segunda = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Bruno',
                'lastName' => 'Paz',
                'documentId' => '30999888',
            ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/persons/'.$segunda->json('id'), ['documentId' => '30111222'])
            ->assertStatus(409);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/persons/'.$primera->json('id'), ['documentId' => '30111222'])
            ->assertStatus(200);
    }

    public function test_archivar_restaurar_y_eliminar(): void
    {
        $token = $this->tokenStaff();
        $creada = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Ana',
                'lastName' => 'Gómez',
                'documentId' => '30111222',
            ])->assertStatus(201);
        $id = (string) $creada->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/persons/'.$id.'/archive')
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', fn ($valor) => $valor !== null);

        $this->assertNotNull(DB::table('persons')->where('id', $id)->value('archivedByUserId'));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/persons')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 0);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/persons/'.$id)
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/persons/'.$id.'/restore')
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', null);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/persons/'.$id.'/restore')
            ->assertStatus(400)
            ->assertJsonPath('message', "Person {$id} is not archived");

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/persons/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('archivedAt', fn ($valor) => $valor !== null);
    }

    public function test_roles_y_validacion(): void
    {
        $this->getJson('/persons')->assertStatus(401);

        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT']);
        $tokenPaciente = $this->iniciarSesion('paciente@test.com', 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$tokenPaciente)
            ->getJson('/persons')
            ->assertStatus(403);

        $token = $this->tokenStaff();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/persons', [
                'firstName' => 'Ana',
                'lastName' => 'Gómez',
                'documentId' => '30111222',
                'campoDesconocido' => true,
            ])
            ->assertStatus(400);

        $inexistente = (string) Str::uuid();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/persons/'.$inexistente)
            ->assertStatus(404)
            ->assertJsonPath('message', "Person {$inexistente} not found")
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);
    }
}
