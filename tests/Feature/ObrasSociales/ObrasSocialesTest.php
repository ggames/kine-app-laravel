<?php

namespace Tests\Feature\ObrasSociales;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ObrasSocialesTest extends TestCase
{
    use RefreshDatabase;

    private function tokenStaff(): string
    {
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF']);

        return $this->iniciarSesion('staff@test.com', 'Password1234')['access_token'];
    }

    public function test_crud_publico_y_eliminacion_en_uso(): void
    {
        $token = $this->tokenStaff();

        $creada = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/health-insurances', [
                'name' => 'OSDE',
                'coverageDetails' => 'Plan 210',
            ]);
        $creada->assertStatus(201)
            ->assertJsonPath('name', 'OSDE')
            ->assertJsonPath('coverageDetails', 'Plan 210');

        $id = (string) $creada->json('id');

        // Listado público sin autenticación.
        $this->getJson('/health-insurances?search=osd')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.name', 'OSDE');

        $this->getJson('/health-insurances/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('coverageDetails', 'Plan 210');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/health-insurances/'.$id, [
                'name' => 'OSDE 310',
                'coverageDetails' => 'Plan 310',
            ])
            ->assertStatus(200)
            ->assertJsonPath('name', 'OSDE 310')
            ->assertJsonPath('coverageDetails', 'Plan 310');

        // Alias en español.
        $this->getJson('/obras-sociales/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('name', 'OSDE 310');

        // La obra social en uso no puede eliminarse.
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Paciente',
            'lastName' => 'Uno',
            'documentId' => '40111222',
            'gender' => 'NOT_SPECIFIED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        DB::table('patients')->insert([
            'id' => (string) Str::uuid(),
            'personId' => $personId,
            'healthInsuranceId' => $id,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/health-insurances/'.$id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Health insurance is in use and cannot be deleted');

        // Otra obra social sin uso sí puede eliminarse.
        $otra = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/health-insurances', ['name' => 'Swiss Medical'])
            ->assertStatus(201);
        $otraId = (string) $otra->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/health-insurances/'.$otraId)
            ->assertStatus(200);

        $this->getJson('/health-insurances/'.$otraId)
            ->assertStatus(404)
            ->assertJsonPath('message', "HealthInsurance #{$otraId} not found");
    }

    public function test_roles_y_validacion(): void
    {
        $this->postJson('/health-insurances', ['name' => 'OSDE'])->assertStatus(401);

        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT']);
        $paciente = $this->iniciarSesion('paciente@test.com', 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$paciente)
            ->postJson('/health-insurances', ['name' => 'OSDE'])
            ->assertStatus(403);

        $token = $this->tokenStaff();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/health-insurances', [
                'name' => 'OSDE',
                'type' => 'PREPAGA',
            ])
            ->assertStatus(400);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/health-insurances', [
                'coverageDetails' => 'Sin nombre',
            ])
            ->assertStatus(400)
            ->assertJsonStructure(['statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp']);
    }
}
