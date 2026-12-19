<?php

namespace Tests\Unit\Agenda;

use App\Modulos\Agenda\Dominio\Valores\CalendarioHorarios;
use PHPUnit\Framework\TestCase;

class CalendarioHorariosTest extends TestCase
{
    public function test_parsea_hora_hh_mm_ss_a_minutos(): void
    {
        $this->assertSame(510, CalendarioHorarios::parsearMinutos('08:30:00'));
    }

    public function test_parseo_devuelve_cero_para_partes_invalidas_o_ausentes(): void
    {
        $this->assertSame(0, CalendarioHorarios::parsearMinutos(':'));
        $this->assertSame(0, CalendarioHorarios::parsearMinutos('nope'));
    }

    public function test_formatea_minutos_como_hh_mm_ss_con_relleno(): void
    {
        $this->assertSame('00:00:00', CalendarioHorarios::formatearMinutos(0));
        $this->assertSame('08:30:00', CalendarioHorarios::formatearMinutos(510));
        $this->assertSame('10:00:00', CalendarioHorarios::formatearMinutos(600));
    }

    public function test_crea_turnos_contiguos_para_una_plantilla(): void
    {
        $borradores = CalendarioHorarios::construirBorradores([
            'startTime' => '08:00:00',
            'endTime' => '10:00:00',
            'slotDurationMinutes' => 60,
        ]);

        $this->assertSame([
            ['startTime' => '08:00:00', 'endTime' => '09:00:00', 'isBlockedByHoliday' => false],
            ['startTime' => '09:00:00', 'endTime' => '10:00:00', 'isBlockedByHoliday' => false],
        ], $borradores);
        $this->assertSame($borradores[0]['endTime'], $borradores[1]['startTime']);
    }

    public function test_respeta_la_duracion_configurada_del_turno(): void
    {
        $borradores = CalendarioHorarios::construirBorradores([
            'startTime' => '08:00:00',
            'endTime' => '09:00:00',
            'slotDurationMinutes' => 30,
        ]);

        $this->assertSame([
            ['startTime' => '08:00:00', 'endTime' => '08:30:00', 'isBlockedByHoliday' => false],
            ['startTime' => '08:30:00', 'endTime' => '09:00:00', 'isBlockedByHoliday' => false],
        ], $borradores);
    }

    public function test_no_crea_turnos_cuando_el_rango_no_alcanza_la_duracion(): void
    {
        $this->assertSame([], CalendarioHorarios::construirBorradores([
            'startTime' => '08:00:00',
            'endTime' => '08:30:00',
            'slotDurationMinutes' => 60,
        ]));
    }

    public function test_usa_60_minutos_cuando_la_duracion_es_cero(): void
    {
        $borradores = CalendarioHorarios::construirBorradores([
            'startTime' => '08:00:00',
            'endTime' => '10:00:00',
            'slotDurationMinutes' => 0,
        ]);

        $this->assertCount(2, $borradores);
        $this->assertSame(
            ['startTime' => '08:00:00', 'endTime' => '09:00:00', 'isBlockedByHoliday' => false],
            $borradores[0],
        );
    }

    public function test_usa_60_minutos_cuando_la_duracion_esta_ausente(): void
    {
        $borradores = CalendarioHorarios::construirBorradores([
            'startTime' => '08:00:00',
            'endTime' => '10:00:00',
        ]);

        $this->assertCount(2, $borradores);
        $this->assertSame(
            ['startTime' => '09:00:00', 'endTime' => '10:00:00', 'isBlockedByHoliday' => false],
            $borradores[1],
        );
    }

    public function test_bloquea_turnos_de_feriado_parcial_por_hora_de_inicio(): void
    {
        $borradores = CalendarioHorarios::construirBorradores(
            ['startTime' => '08:00:00', 'endTime' => '12:00:00', 'slotDurationMinutes' => 60],
            ['type' => 'PARTIAL', 'partialStartTime' => '09:00:00', 'partialEndTime' => '10:30:00'],
        );

        $mapa = array_map(
            fn (array $d): array => ['startTime' => $d['startTime'], 'blocked' => $d['isBlockedByHoliday']],
            $borradores,
        );

        $this->assertSame([
            ['startTime' => '08:00:00', 'blocked' => false],
            ['startTime' => '09:00:00', 'blocked' => true],
            ['startTime' => '10:00:00', 'blocked' => true],
            ['startTime' => '11:00:00', 'blocked' => false],
        ], $mapa);
    }

    public function test_no_bloquea_turnos_fuera_del_rango_de_feriado_parcial(): void
    {
        $borradores = CalendarioHorarios::construirBorradores(
            ['startTime' => '08:00:00', 'endTime' => '12:00:00', 'slotDurationMinutes' => 60],
            ['type' => 'PARTIAL', 'partialStartTime' => '09:00:00', 'partialEndTime' => '10:00:00'],
        );

        $porInicio = [];
        foreach ($borradores as $d) {
            $porInicio[$d['startTime']] = $d['isBlockedByHoliday'];
        }

        $this->assertFalse($porInicio['08:00:00']);
        $this->assertFalse($porInicio['10:00:00']);
        $this->assertFalse($porInicio['11:00:00']);
    }

    public function test_trata_el_fin_del_feriado_parcial_como_exclusivo(): void
    {
        $borradores = CalendarioHorarios::construirBorradores(
            ['startTime' => '09:00:00', 'endTime' => '11:00:00', 'slotDurationMinutes' => 60],
            ['type' => 'PARTIAL', 'partialStartTime' => '09:00:00', 'partialEndTime' => '10:00:00'],
        );

        $this->assertSame([
            ['startTime' => '09:00:00', 'endTime' => '10:00:00', 'isBlockedByHoliday' => true],
            ['startTime' => '10:00:00', 'endTime' => '11:00:00', 'isBlockedByHoliday' => false],
        ], $borradores);
    }

    public function test_no_bloquea_ningun_turno_cuando_no_hay_feriado(): void
    {
        $borradores = CalendarioHorarios::construirBorradores([
            'startTime' => '08:00:00',
            'endTime' => '10:00:00',
            'slotDurationMinutes' => 60,
        ]);

        foreach ($borradores as $borrador) {
            $this->assertFalse($borrador['isBlockedByHoliday']);
        }
    }
}
