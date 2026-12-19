<?php

namespace Tests\Feature\Recursos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecursosTest extends TestCase
{
    use RefreshDatabase;

    private function tokenStaff(): string
    {
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF']);

        return $this->iniciarSesion('staff@test.com', 'Password1234')['access_token'];
    }

    public function test_crud_busqueda_y_eliminacion_en_uso(): void
    {
        $token = $this->tokenStaff();

        $creado = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/resources', [
                'name' => 'Camilla eléctrica',
                'type' => 'EQUIPO',
            ]);
        $creado->assertStatus(201)
            ->assertJsonPath('name', 'Camilla eléctrica')
            ->assertJsonPath('type', 'EQUIPO')
            ->assertJsonPath('isAvailable', true);

        $id = (string) $creado->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/resources', [
                'name' => 'Pelota suiza',
                'type' => 'MATERIAL',
                'isAvailable' => false,
            ])
            ->assertStatus(201)
            ->assertJsonPath('isAvailable', false);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/resources?search=equipo')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/resources/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('name', 'Camilla eléctrica');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/resources/'.$id, ['name' => 'Camilla hidráulica', 'isAvailable' => false])
            ->assertStatus(200)
            ->assertJsonPath('name', 'Camilla hidráulica')
            ->assertJsonPath('isAvailable', false);

        // Recurso en uso por una cita no puede eliminarse.
        DB::table('appointments')->insert([
            'id' => (string) Str::uuid(),
            'resourceId' => $id,
            'status' => 'SCHEDULED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/resources/'.$id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Resource is in use and cannot be deleted');

        // Alias /recursos y eliminación de recurso sin uso.
        $sinUso = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/recursos', ['name' => 'Banqueta', 'type' => 'INSTRUMENTO'])
            ->assertStatus(201);
        $sinUsoId = (string) $sinUso->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/recursos/'.$sinUsoId)
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/resources/'.$sinUsoId)
            ->assertStatus(404)
            ->assertJsonPath('message', "Resource #{$sinUsoId} not found");
    }

    public function test_roles_y_validacion(): void
    {
        $this->getJson('/resources')->assertStatus(401);

        $this->crearUsuario('paciente@test.com', 'Password1234', ['PATIENT']);
        $paciente = $this->iniciarSesion('paciente@test.com', 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$paciente)
            ->getJson('/resources')
            ->assertStatus(403);

        $token = $this->tokenStaff();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/resources', ['name' => 'Camilla', 'type' => 'EQUIPO', 'clinicId' => $this->crearClinica()])
            ->assertStatus(400);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/resources', ['name' => 'Camilla'])
            ->assertStatus(400);
    }
}
