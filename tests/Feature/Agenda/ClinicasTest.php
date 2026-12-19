<?php

namespace Tests\Feature\Agenda;

use App\Modulos\Agenda\Aplicacion\Servicios\ServicioClinicas;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClinicasTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, ?string $clinicId = null): UsuarioAutenticado
    {
        return new UsuarioAutenticado('user-1', 'user@test.com', $clinicId, $rol, [$rol], 0);
    }

    public function test_find_all_rechaza_no_admin_sin_scope(): void
    {
        $servicio = new ServicioClinicas();

        foreach (['CLINIC_ADMIN', 'STAFF', 'PATIENT'] as $rol) {
            try {
                $servicio->findAll(['page' => 1], null, $this->usuario($rol, 'clinic-a'));
                $this->fail("Debe rechazar {$rol} sin scope");
            } catch (ExcepcionNoEncontrada $excepcion) {
                $this->assertSame('Resource not found', $excepcion->getMessage());
            }
        }

        try {
            $servicio->findAll(['page' => 1], null, null);
            $this->fail('Debe rechazar petición sin usuario');
        } catch (ExcepcionNoEncontrada) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_find_all_filtra_por_clinica_para_no_admin(): void
    {
        $clinicaA = $this->crearClinica('Clínica A');
        $this->crearClinica('Clínica B');

        $servicio = new ServicioClinicas();
        $resultado = $servicio->findAll(
            ['page' => 1, 'limit' => 20],
            $clinicaA,
            $this->usuario('STAFF', $clinicaA),
        );

        $this->assertCount(1, $resultado['data']);
        $this->assertSame($clinicaA, $resultado['data'][0]['id']);
    }

    public function test_find_all_admin_global_y_con_scope(): void
    {
        $clinicaA = $this->crearClinica('Clínica A');
        $clinicaB = $this->crearClinica('Clínica B');
        $servicio = new ServicioClinicas();

        $global = $servicio->findAll(['page' => 1], null, $this->usuario('ADMIN'));
        $this->assertCount(2, $global['data']);

        $filtrado = $servicio->findAll(['page' => 1], $clinicaB, $this->usuario('ADMIN'));
        $this->assertCount(1, $filtrado['data']);
        $this->assertSame($clinicaB, $filtrado['data'][0]['id']);
        $this->assertNotSame($clinicaA, $filtrado['data'][0]['id']);
    }

    public function test_find_all_busca_por_nombre_sin_distinguir_mayusculas_y_pagina(): void
    {
        $this->crearClinica('Clínica Central');
        $this->crearClinica('Clínica Norte');
        $this->crearClinica('Clínica Sur');

        $servicio = new ServicioClinicas();
        $admin = $this->usuario('ADMIN');

        $busqueda = $servicio->findAll(['search' => 'CENTRAL'], null, $admin);
        $this->assertCount(1, $busqueda['data']);
        $this->assertSame('Clínica Central', $busqueda['data'][0]['name']);

        $pagina = $servicio->findAll(['page' => 2, 'limit' => 2], null, $admin);
        $this->assertSame(3, $pagina['meta']['total']);
        $this->assertSame(2, $pagina['meta']['page']);
        $this->assertSame(2, $pagina['meta']['limit']);
        $this->assertSame(2, $pagina['meta']['pageCount']);
        $this->assertFalse($pagina['meta']['hasNext']);
        $this->assertTrue($pagina['meta']['hasPrevious']);
        $this->assertCount(1, $pagina['data']);
    }

    public function test_find_one_respeta_scope_y_existencia(): void
    {
        $clinicaA = $this->crearClinica('Clínica A');
        $clinicaB = $this->crearClinica('Clínica B');
        $servicio = new ServicioClinicas();

        $encontrada = $servicio->findOne($clinicaA, $clinicaA, $this->usuario('STAFF', $clinicaA));
        $this->assertSame($clinicaA, $encontrada['id']);

        $admin = $servicio->findOne($clinicaB, null, $this->usuario('ADMIN'));
        $this->assertSame($clinicaB, $admin['id']);

        try {
            $servicio->findOne($clinicaA, $clinicaB, $this->usuario('STAFF', $clinicaB));
            $this->fail('Debe rechazar clínica fuera de scope');
        } catch (ExcepcionNoEncontrada $excepcion) {
            $this->assertSame('Clinic not found', $excepcion->getMessage());
        }

        try {
            $servicio->findOne((string) Str::uuid(), null, $this->usuario('ADMIN'));
            $this->fail('Debe rechazar clínica inexistente');
        } catch (ExcepcionNoEncontrada $excepcion) {
            $this->assertSame('Clinic not found', $excepcion->getMessage());
        }
    }

    public function test_mutaciones_internas_actualizan_sin_scope(): void
    {
        $clinicaId = $this->crearClinica('Clínica Original');
        $servicio = new ServicioClinicas();

        $actualizada = $servicio->update($clinicaId, ['name' => 'Clínica Renombrada', 'phone' => '123456']);
        $this->assertSame('Clínica Renombrada', $actualizada['name']);
        $this->assertSame('123456', $actualizada['phone']);

        $servicio->remove($clinicaId);
        $this->assertDatabaseMissing('clinics', ['id' => $clinicaId]);
    }

    public function test_admin_puede_gestionar_clinicas_por_http(): void
    {
        $admin = $this->crearUsuario('admin-clinic@test.com', 'Password1234', ['ADMIN']);
        $token = $this->iniciarSesion('admin-clinic@test.com', 'Password1234')['access_token'];

        $creada = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/clinic', [
            'name' => 'Clínica Nueva',
            'address' => 'Calle 123',
            'phone' => '555-1234',
            'email' => 'nueva@clinic.test',
        ]);

        $creada->assertStatus(201)
            ->assertJsonPath('name', 'Clínica Nueva')
            ->assertJsonPath('address', 'Calle 123')
            ->assertJsonPath('email', 'nueva@clinic.test');

        $id = (string) $creada->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/clinic')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/clinic/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id);

        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/clinic/'.$id, [
            'name' => 'Clínica Editada',
        ])->assertStatus(200)->assertJsonPath('name', 'Clínica Editada');

        $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/clinic/'.$id)
            ->assertStatus(200);

        $this->assertDatabaseMissing('clinics', ['id' => $id]);
    }

    public function test_no_admin_solo_lee_su_clinica_y_no_puede_mutar(): void
    {
        $clinicaPropia = $this->crearClinica('Clínica Propia');
        $clinicaAjena = $this->crearClinica('Clínica Ajena');

        $staff = $this->crearUsuario('staff-clinic@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $clinicaPropia);
        $token = $this->iniciarSesion($staff['email'], 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/clinic')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $clinicaPropia);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/clinic/'.$clinicaPropia)
            ->assertStatus(200)
            ->assertJsonPath('id', $clinicaPropia);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/clinic/'.$clinicaAjena)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Clinic not found');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Clinic-Id' => $clinicaAjena,
        ])->getJson('/clinic')
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene acceso a la clínica solicitada');

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/clinic', [
            'name' => 'No permitido',
        ])->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/clinic/'.$clinicaPropia, [
            'name' => 'No permitido',
        ])->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/clinic/'.$clinicaPropia)
            ->assertStatus(403);
    }

    public function test_requiere_autenticacion(): void
    {
        $this->getJson('/clinic')->assertStatus(401);
        $this->postJson('/clinic', ['name' => 'X'])->assertStatus(401);
    }
}
