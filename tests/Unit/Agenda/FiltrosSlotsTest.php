<?php

namespace Tests\Unit\Agenda;

use App\Modulos\Agenda\Dominio\Valores\FiltrosSlots;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class FiltrosSlotsTest extends TestCase
{
    private function slot(array $overrides = []): array
    {
        $base = [
            'id' => 'test-uuid',
            'agenda' => [
                'date' => '2024-01-15',
                'professionalId' => 'prof-1',
            ],
            'doctorScheduleTemplate' => [],
            'weeklySchedule' => ['clinic' => []],
            'startTime' => '09:00',
            'endTime' => '10:00',
            'maxCapacity' => 6,
            'currentBookings' => 0,
            'status' => 'AVAILABLE',
        ];

        return array_replace_recursive($base, $overrides);
    }

    public function test_parte_fecha_para_filtros_con_cadena(): void
    {
        $this->assertSame('2024-03-20', FiltrosSlots::parteFechaFiltros('2024-03-20T10:30:00'));
    }

    public function test_parte_fecha_para_filtros_con_fecha(): void
    {
        $this->assertSame('2024-06-15', FiltrosSlots::parteFechaFiltros(new DateTimeImmutable('2024-06-15 12:00:00')));
    }

    public function test_parte_fecha_para_filtros_con_otros_tipos(): void
    {
        $this->assertSame('12345', FiltrosSlots::parteFechaFiltros(12345));
    }

    public function test_parte_fecha_para_filtros_con_null_y_ausente(): void
    {
        $this->assertSame('null', FiltrosSlots::parteFechaFiltros(null));
        $this->assertSame('undefined', FiltrosSlots::parteFechaFiltros());
    }

    public function test_parte_fecha_para_sincronizacion_con_cadena_y_fecha(): void
    {
        $this->assertSame('2024-03-20', FiltrosSlots::parteFechaSincronizacion('2024-03-20T10:30:00'));
        $this->assertSame('2024-06-15', FiltrosSlots::parteFechaSincronizacion(new DateTimeImmutable('2024-06-15 12:00:00')));
    }

    public function test_parte_fecha_para_sincronizacion_retorna_null_para_otros_tipos(): void
    {
        $this->assertNull(FiltrosSlots::parteFechaSincronizacion(12345));
        $this->assertNull(FiltrosSlots::parteFechaSincronizacion(null));
        $this->assertNull(FiltrosSlots::parteFechaSincronizacion());
    }

    public function test_id_clinica_slot_prefiere_plantilla_de_medico(): void
    {
        $slot = $this->slot([
            'doctorScheduleTemplate' => ['clinicId' => '5'],
            'weeklySchedule' => ['clinic' => ['id' => '9']],
        ]);

        $this->assertSame('5', FiltrosSlots::idClinicaSlot($slot));
    }

    public function test_id_clinica_slot_usa_horario_semanal_como_fallback(): void
    {
        $slot = $this->slot([
            'doctorScheduleTemplate' => ['clinicId' => null],
            'weeklySchedule' => ['clinic' => ['id' => '9']],
        ]);

        $this->assertSame('9', FiltrosSlots::idClinicaSlot($slot));
    }

    public function test_id_clinica_slot_retorna_null_sin_datos(): void
    {
        $this->assertNull(FiltrosSlots::idClinicaSlot($this->slot()));

        $sinPlantilla = $this->slot();
        unset($sinPlantilla['doctorScheduleTemplate']);
        $this->assertNull(FiltrosSlots::idClinicaSlot($sinPlantilla));
    }

    public function test_reconoce_uuids_validos_e_invalidos(): void
    {
        $this->assertTrue(FiltrosSlots::esUuid('550e8400-e29b-41d4-a716-446655440000'));
        $this->assertTrue(FiltrosSlots::esUuid('550E8400-E29B-41D4-A716-446655440000'));

        $this->assertFalse(FiltrosSlots::esUuid('not-uuid'));
        $this->assertFalse(FiltrosSlots::esUuid(''));
        $this->assertFalse(FiltrosSlots::esUuid('12345'));
    }

    public function test_coincide_cuando_no_hay_filtros(): void
    {
        $this->assertTrue(FiltrosSlots::coincideFiltros($this->slot()));
    }

    public function test_filtra_por_clinica(): void
    {
        $slot = $this->slot(['doctorScheduleTemplate' => ['clinicId' => '3']]);

        $this->assertTrue(FiltrosSlots::coincideFiltros($slot, null, null, '3'));
        $this->assertFalse(FiltrosSlots::coincideFiltros($slot, null, null, '99'));
    }

    public function test_filtra_por_profesional(): void
    {
        $slot = $this->slot();

        $this->assertTrue(FiltrosSlots::coincideFiltros($slot, null, 'prof-1'));
        $this->assertFalse(FiltrosSlots::coincideFiltros($slot, null, 'prof-99'));
    }

    public function test_filtra_por_fecha(): void
    {
        $slot = $this->slot();

        $this->assertTrue(FiltrosSlots::coincideFiltros($slot, '2024-01-15'));
        $this->assertFalse(FiltrosSlots::coincideFiltros($slot, '2024-01-14'));
        $this->assertFalse(FiltrosSlots::coincideFiltros($slot, '9999-09-99'));
    }

    public function test_respeta_todos_los_filtros_simultaneamente(): void
    {
        $slot = $this->slot([
            'doctorScheduleTemplate' => ['clinicId' => '7'],
            'agenda' => ['professionalId' => 'prof-7', 'date' => '2024-01-15'],
        ]);

        $this->assertTrue(FiltrosSlots::coincideFiltros($slot, '2024-01-15', 'prof-7', '7'));
        $this->assertFalse(FiltrosSlots::coincideFiltros($slot, '2024-01-15', 'prof-7', '99'));
        $this->assertFalse(FiltrosSlots::coincideFiltros($slot, 'wrong-date', 'prof-7', '7'));
    }
}
