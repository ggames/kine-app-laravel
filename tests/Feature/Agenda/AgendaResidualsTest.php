<?php

namespace Tests\Feature\Agenda;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgendaResidualsTest extends TestCase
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

    /**
     * @return array{userId:string,personId:string,professionalId:string}
     */
    private function crearProfesional(string $email, string $clinicId): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['STAFF'], 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Ana',
            'lastName' => 'Pro',
            'documentId' => (string) random_int(10000000, 99999999),
            'gender' => 'NOT_SPECIFIED',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $professionalId = (string) Str::uuid();
        DB::table('professionals')->insert([
            'id' => $professionalId,
            'personId' => $personId,
            'specialty' => 'Kinesio',
            'isActive' => true,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['userId' => (string) $usuario['id'], 'personId' => $personId, 'professionalId' => $professionalId];
    }

    private function crearAgenda(string $professionalId, string $fecha, ?string $clinicId): string
    {
        $id = (string) Str::uuid();
        DB::table('daily_agendas')->insert([
            'id' => $id,
            'professionalId' => $professionalId,
            'date' => $fecha,
            'clinicId' => $clinicId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return $id;
    }

    private function crearSlot(string $agendaId, string $professionalId, string $fecha, ?string $clinicId, int $capacity = 2): string
    {
        $id = (string) Str::uuid();
        DB::table('time_slots')->insert([
            'id' => $id,
            'professional_id' => $professionalId,
            'clinic_id' => $clinicId,
            'agendaId' => $agendaId,
            'date' => $fecha,
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'status' => 'AVAILABLE',
            'capacity' => $capacity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_daily_agenda_residual_endpoints(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenStaff = $this->token('staff@test.com');

        $prof = $this->crearProfesional('pro@test.com', $this->clinicaA);
        $agendaId = $this->crearAgenda($prof['professionalId'], '2026-12-10', $this->clinicaA);
        $this->crearSlot($agendaId, $prof['professionalId'], '2026-12-10', $this->clinicaA, 3);

        $list = $this->auth($tokenStaff)->getJson('/daily-agenda');
        $list->assertStatus(200)->assertJsonCount(1);
        $this->assertSame($agendaId, $list->json('0.id'));
        $this->assertCount(1, $list->json('0.slots'));

        $show = $this->auth($tokenStaff)->getJson('/daily-agenda/'.$agendaId);
        $show->assertStatus(200)->assertJsonPath('id', $agendaId)->assertJsonPath('professionalId', $prof['professionalId']);

        $this->auth($tokenStaff)->getJson('/daily-agenda/'.Str::uuid())->assertStatus(404);

        $this->auth($tokenStaff)->deleteJson('/daily-agenda/'.$agendaId)->assertStatus(200);
        $this->assertDatabaseMissing('daily_agendas', ['id' => $agendaId]);
        $this->assertDatabaseMissing('time_slots', ['agendaId' => $agendaId]);

        $this->auth($tokenAdmin)->deleteJson('/daily-agenda/'.Str::uuid())->assertStatus(404);
    }

    public function test_holiday_crud_public_list_and_scoped_create(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenStaff = $this->token('staffA@test.com');

        // Public list
        $this->getJson('/holiday')->assertStatus(200)->assertJsonPath('meta.total', 0);

        // Create (scoped)
        $created = $this->auth($tokenStaff)->postJson('/holiday', [
            'date' => '2026-12-25',
            'type' => 'TOTAL',
            'name' => 'Navidad',
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('date', '2026-12-25')
            ->assertJsonPath('type', 'TOTAL')
            ->assertJsonPath('name', 'Navidad')
            ->assertJsonPath('clinicId', $this->clinicaA);

        $id = $created->json('id');

        $this->getJson('/holiday')->assertStatus(200)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson('/holiday/'.$id)->assertStatus(200)->assertJsonPath('id', $id);

        // Update
        $this->auth($tokenStaff)->putJson('/holiday/'.$id, [
            'type' => 'PARTIAL',
            'partialStartTime' => '08:00:00',
            'partialEndTime' => '12:00:00',
        ])->assertStatus(200)
            ->assertJsonPath('type', 'PARTIAL')
            ->assertJsonPath('partialStartTime', '08:00:00');

        // Search + clinic filter
        $this->getJson('/holiday?search=navi')->assertStatus(200)->assertJsonPath('meta.total', 1);
        $this->getJson('/holiday?search=zzz')->assertStatus(200)->assertJsonPath('meta.total', 0);

        // Other clinic can't see when filtering
        $this->getJson('/holiday?clinicId='.$this->clinicaB)->assertStatus(200)->assertJsonPath('meta.total', 0);

        // Auth required for write
        $this->flushHeaders();
        $this->postJson('/holiday', ['date' => '2026-01-01', 'type' => 'TOTAL'])->assertStatus(401);

        $this->auth($tokenAdmin)->deleteJson('/holiday/'.$id)->assertStatus(200);
        $this->getJson('/holiday/'.$id)->assertStatus(404);
    }

    public function test_time_slot_residual_endpoints(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staff@test.com', 'Password1234', ['STAFF'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenStaff = $this->token('staff@test.com');

        $prof = $this->crearProfesional('pro@test.com', $this->clinicaA);
        $agendaId = $this->crearAgenda($prof['professionalId'], '2026-12-10', $this->clinicaA);
        $slotId = $this->crearSlot($agendaId, $prof['professionalId'], '2026-12-10', $this->clinicaA, 2);

        // Public list / by-date aliases
        $this->getJson('/time-slot')->assertStatus(200)->assertJsonCount(1);
        $this->getJson('/time-slot?date=2026-12-10')->assertStatus(200)->assertJsonCount(1);
        $this->getJson('/time-slot/by-date?date=2026-12-10')->assertStatus(200)->assertJsonCount(1);
        $this->getJson('/time-slot/slots?date=2026-12-10')->assertStatus(200)->assertJsonCount(1);
        $this->getJson('/time-slot/api/slots?date=2026-12-10')->assertStatus(200)->assertJsonCount(1);
        $this->getJson('/time-slot/by-date?date=2026-12-11')->assertStatus(200)->assertJsonCount(0);

        // Show
        $this->getJson('/time-slot/'.$slotId)->assertStatus(200)
            ->assertJsonPath('id', $slotId)
            ->assertJsonPath('maxCapacity', 2)
            ->assertJsonPath('currentBookings', 0);

        // Create
        $created = $this->auth($tokenStaff)->postJson('/time-slot', [
            'agendaId' => $agendaId,
            'startTime' => '10:00:00',
            'endTime' => '11:00:00',
            'maxCapacity' => 4,
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('agendaId', $agendaId)
            ->assertJsonPath('startTime', '10:00:00')
            ->assertJsonPath('maxCapacity', 4);
        $newId = $created->json('id');

        // Update
        $this->auth($tokenStaff)->putJson('/time-slot/'.$newId, [
            'startTime' => '10:30:00',
            'maxCapacity' => 5,
        ])->assertStatus(200)->assertJsonPath('startTime', '10:30:00')->assertJsonPath('maxCapacity', 5);

        // Capacity endpoints
        $this->auth($tokenStaff)->patchJson('/time-slot/'.$newId.'/capacity', ['maxCapacity' => 6])
            ->assertStatus(200)->assertJsonPath('maxCapacity', 6);
        $this->auth($tokenStaff)->putJson('/time-slot/agenda/'.$agendaId.'/capacity', ['maxCapacity' => 3])
            ->assertStatus(200)->assertJsonPath('maxCapacity', 3);
        $this->getJson('/time-slot/'.$newId)->assertStatus(200)->assertJsonPath('maxCapacity', 3);

        $this->auth($tokenAdmin)->patchJson('/time-slot/capacity/global', ['maxCapacity' => 7])
            ->assertStatus(200)->assertJsonPath('maxCapacity', 7);

        // Delete
        $this->auth($tokenStaff)->deleteJson('/time-slot/'.$newId)->assertStatus(200);
        $this->getJson('/time-slot/'.$newId)->assertStatus(404);

        // Validation / auth
        $this->flushHeaders();
        $this->postJson('/time-slot', ['startTime' => '09:00:00', 'endTime' => '10:00:00'])->assertStatus(401);
    }

    public function test_weekly_schedule_crud_and_clinic_scope(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('staffB@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaB);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenA = $this->token('staffA@test.com');
        $tokenB = $this->token('staffB@test.com');

        $this->getJson('/weekly-schedule')->assertStatus(401);

        $created = $this->auth($tokenA)->postJson('/weekly-schedule', [
            'dayOfWeek' => 1,
            'startTime' => '08:00:00',
            'endTime' => '12:00:00',
            'slotDurationMinutes' => 30,
            'maxCapacityPerSlot' => 2,
        ]);
        $created->assertStatus(201)
            ->assertJsonPath('dayOfWeek', 1)
            ->assertJsonPath('startTime', '08:00:00')
            ->assertJsonPath('slotDurationMinutes', 30)
            ->assertJsonPath('maxCapacityPerSlot', 2)
            ->assertJsonPath('clinicId', $this->clinicaA);

        $id = $created->json('id');

        // B sees none (scoped)
        $this->auth($tokenB)->getJson('/weekly-schedule')->assertStatus(200)->assertJsonCount(0);
        // A sees own
        $this->auth($tokenA)->getJson('/weekly-schedule')->assertStatus(200)->assertJsonCount(1);
        // Admin sees all
        $this->auth($tokenAdmin)->getJson('/weekly-schedule')->assertStatus(200)->assertJsonCount(1);

        $this->auth($tokenA)->getJson('/weekly-schedule/'.$id)->assertStatus(200)->assertJsonPath('id', $id);

        $this->auth($tokenA)->putJson('/weekly-schedule/'.$id, [
            'endTime' => '13:00:00',
            'maxCapacityPerSlot' => 3,
        ])->assertStatus(200)->assertJsonPath('endTime', '13:00:00')->assertJsonPath('maxCapacityPerSlot', 3);

        $this->auth($tokenA)->deleteJson('/weekly-schedule/'.$id)->assertStatus(200);
        $this->auth($tokenA)->getJson('/weekly-schedule/'.$id)->assertStatus(404);
    }
}
