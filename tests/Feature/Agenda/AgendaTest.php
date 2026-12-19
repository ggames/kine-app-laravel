<?php

namespace Tests\Feature\Agenda;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private string $clinicaId;

    private string $profesionalId;

    private string $staffEmail = 'staff-agenda@test.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinicaId = $this->crearClinica('Clínica Agenda');

        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Doctor',
            'lastName' => 'Agenda',
            'documentId' => '10101010',
            'gender' => 'NOT_SPECIFIED',
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $this->profesionalId = (string) Str::uuid();
        DB::table('professionals')->insert([
            'id' => $this->profesionalId,
            'personId' => $personId,
            'specialty' => 'Kinesiología',
            'isActive' => true,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        $this->crearUsuario($this->staffEmail, 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaId);
    }

    private function tokenStaff(): string
    {
        return $this->iniciarSesion($this->staffEmail, 'Password1234')['access_token'];
    }

    public function test_staff_crea_agenda_diaria_genera_turnos_y_lista(): void
    {
        $token = $this->tokenStaff();
        $fecha = date('Y-m-d', strtotime('+10 days'));

        $creada = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/agenda', [
            'professionalId' => $this->profesionalId,
            'date' => $fecha,
            'startHour' => 9,
            'endHour' => 12,
            'maxCapacity' => 4,
        ]);

        $creada->assertStatus(201)
            ->assertJsonPath('professionalId', $this->profesionalId)
            ->assertJsonPath('date', $fecha)
            ->assertJsonPath('slots.0.startTime', '09:00:00')
            ->assertJsonPath('slots.0.maxCapacity', 4);
        $this->assertCount(3, $creada->json('slots'));

        $agendaId = (string) $creada->json('id');

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/agenda')
            ->assertStatus(200)
            ->assertJsonPath('0.id', $agendaId);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/agenda/'.$agendaId.'/slots')
            ->assertStatus(200);

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/agenda', [
            'professionalId' => $this->profesionalId,
            'date' => $fecha,
        ])->assertStatus(400)
            ->assertJsonPath('message', 'Agenda already exists for this professional on this date');
    }

    public function test_verifica_disponibilidad(): void
    {
        $token = $this->tokenStaff();
        $fecha = date('Y-m-d', strtotime('+11 days'));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/agenda/verificar?professional_id='.$this->profesionalId.'&date='.$fecha)
            ->assertStatus(200)
            ->assertJsonPath('disponible', false);

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/agenda', [
            'professionalId' => $this->profesionalId,
            'date' => $fecha,
            'startHour' => 9,
            'endHour' => 10,
        ])->assertStatus(201);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/agenda/verificar?professional_id='.$this->profesionalId.'&date='.$fecha)
            ->assertStatus(200)
            ->assertJsonPath('disponible', true);
    }

    public function test_actualiza_capacidades_global_agenda_y_slot(): void
    {
        $token = $this->tokenStaff();
        $fecha = date('Y-m-d', strtotime('+12 days'));

        $agenda = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/agenda', [
            'professionalId' => $this->profesionalId,
            'date' => $fecha,
            'startHour' => 9,
            'endHour' => 11,
            'maxCapacity' => 2,
        ])->assertStatus(201);

        $agendaId = (string) $agenda->json('id');
        $slotId = (string) $agenda->json('slots.0.id');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/agenda/'.$agendaId.'/capacity', ['maxCapacity' => 5])
            ->assertStatus(200)
            ->assertJsonPath('updated', 2)
            ->assertJsonPath('maxCapacity', 5);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/agenda/slots/'.$slotId.'/capacity', ['maxCapacity' => 3])
            ->assertStatus(200)
            ->assertJsonPath('maxCapacity', 3)
            ->assertJsonPath('id', $slotId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/agenda/capacity/global', ['maxCapacity' => 7])
            ->assertStatus(200)
            ->assertJsonPath('updated', 2)
            ->assertJsonPath('maxCapacity', 7);
    }

    public function test_staff_genera_ventana_y_turnos(): void
    {
        $token = $this->tokenStaff();

        $respuesta = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/agenda/generate-rolling-window');

        $respuesta->assertStatus(200)
            ->assertJsonPath('professionalsProcessed', 1);

        $this->assertGreaterThan(0, (int) $respuesta->json('timeSlotsCreated'));

        $inicio = new \DateTimeImmutable('today');
        $fin = $inicio->modify('+59 days');
        $esperados = 0;
        for ($dia = $inicio; $dia <= $fin; $dia = $dia->modify('+1 day')) {
            if ((int) $dia->format('N') <= 5) {
                $esperados++;
            }
        }
        $this->assertDatabaseCount('daily_agendas', $esperados);
    }

    public function test_requiere_autenticacion_y_rol_staff(): void
    {
        $usuario = $this->crearUsuario('paciente-agenda@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaId);
        $token = $this->iniciarSesion($usuario['email'], 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/agenda', [
            'professionalId' => $this->profesionalId,
            'date' => date('Y-m-d', strtotime('+10 days')),
        ])->assertStatus(403);

        $this->flushHeaders();

        $this->getJson('/agenda')->assertStatus(401);
    }
}
