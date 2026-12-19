<?php

namespace Tests\Unit\Agenda;

use App\Modulos\Agenda\Aplicacion\Servicios\GeneradorCalendario;
use PHPUnit\Framework\TestCase;

class GeneradorCalendarioTest extends TestCase
{
    public function test_la_clase_del_servicio_puede_importarse(): void
    {
        $this->assertTrue(class_exists(GeneradorCalendario::class));
    }

    public function test_expone_los_metodos_esperados_por_el_generador(): void
    {
        $metodos = [
            'onModuleInit',
            'handleDailyRollingWindowCron',
            'generateRollingWindowFor60Days',
            'generateRollingWindowFor8Weeks',
            'generateScheduleForProfessionalInRange',
        ];

        foreach ($metodos as $metodo) {
            $this->assertTrue(
                method_exists(GeneradorCalendario::class, $metodo),
                "Falta el método {$metodo} en GeneradorCalendario",
            );
        }
    }
}
