<?php

namespace Tests\Unit\Citas;

use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use PHPUnit\Framework\TestCase;

class MaquinaEstadosCitaTest extends TestCase
{
    public function test_permite_las_transiciones_validas(): void
    {
        $this->assertTrue(EstadoCita::puedeTransicionar(EstadoCita::SCHEDULED, EstadoCita::CONFIRMED));
        $this->assertTrue(EstadoCita::puedeTransicionar(EstadoCita::SCHEDULED, EstadoCita::CANCELLED));
        $this->assertTrue(EstadoCita::puedeTransicionar(EstadoCita::CONFIRMED, EstadoCita::COMPLETED));
        $this->assertTrue(EstadoCita::puedeTransicionar(EstadoCita::CONFIRMED, EstadoCita::NO_SHOW));
    }

    public function test_rechaza_transiciones_desde_estados_terminales(): void
    {
        $this->assertFalse(EstadoCita::puedeTransicionar(EstadoCita::CANCELLED, EstadoCita::SCHEDULED));
        $this->assertFalse(EstadoCita::puedeTransicionar(EstadoCita::COMPLETED, EstadoCita::CONFIRMED));
        $this->assertFalse(EstadoCita::puedeTransicionar(EstadoCita::NO_SHOW, EstadoCita::COMPLETED));
    }

    public function test_marca_correctamente_los_estados_terminales(): void
    {
        $this->assertTrue(EstadoCita::esTerminal(EstadoCita::CANCELLED));
        $this->assertTrue(EstadoCita::esTerminal(EstadoCita::NO_SHOW));
        $this->assertFalse(EstadoCita::esTerminal(EstadoCita::SCHEDULED));
    }

    public function test_solo_los_estados_activos_ocupan_capacidad(): void
    {
        $this->assertTrue(EstadoCita::ocupaCapacidad(EstadoCita::SCHEDULED));
        $this->assertTrue(EstadoCita::ocupaCapacidad(EstadoCita::CONFIRMED));
        $this->assertTrue(EstadoCita::ocupaCapacidad(EstadoCita::COMPLETED));
        $this->assertFalse(EstadoCita::ocupaCapacidad(EstadoCita::CANCELLED));
        $this->assertFalse(EstadoCita::ocupaCapacidad(EstadoCita::NO_SHOW));
    }
}
