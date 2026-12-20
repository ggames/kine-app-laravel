<?php

namespace Tests\Unit\Citas;

use App\Modulos\Citas\Aplicacion\Casos_de_Uso\ListarCitas;
use App\Modulos\Citas\Aplicacion\PoliticaAccesoCitas;
use App\Modulos\Citas\Dominio\Contratos\RepositorioCitas;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use PHPUnit\Framework\TestCase;

class ListarCitasTest extends TestCase
{
    public function test_lista_citas_formateadas_con_paginacion(): void
    {
        $repo = new class implements RepositorioCitas {
            public array $ultimoFiltro = [];
            public function buscarPorId(string $id): ?object { return null; }
            public function buscarPorIdConSlot(string $id): ?object { return null; }
            public function bloquearPorId(string $id): ?object { return null; }
            public function insertar(array $fila): void {}
            public function actualizar(string $id, array $cambios): void {}
            public function listar(array $filtros, int $pagina, int $limite): array {
                $this->ultimoFiltro = $filtros + ['_pagina' => $pagina, '_limite' => $limite];
                return [
                    'items' => [
                        (object) [
                            'id' => 'cita-1',
                            'patientId' => 'p1',
                            'professionalId' => 'pro1',
                            'timeSlotId' => 's1',
                            'treatmentId' => null,
                            'clinicId' => 'clinic-1',
                            'status' => 'SCHEDULED',
                            'attendedByProfessionalId' => null,
                            'confirmedAt' => null,
                            'completedAt' => null,
                            'cancelledAt' => null,
                            'cancelledByUserId' => null,
                            'cancellationReason' => null,
                            'noShowAt' => null,
                            'rescheduledAt' => null,
                            'rescheduledByUserId' => null,
                            'notes' => null,
                            'reminderSentAt' => null,
                            'createdAt' => '2026-12-20 10:00:00',
                            'updatedAt' => '2026-12-20 10:00:00',
                            'slotDate' => '2026-12-21',
                            'slotStartTime' => '09:00:00',
                            'slotEndTime' => '10:00:00',
                        ],
                    ],
                    'total' => 1,
                ];
            }
            public function listarPorPaciente(string $patientId): array { return []; }
            public function contarActivasEnSlot(string $slotId): int { return 0; }
            public function tieneCitaActivaEnFecha(string $patientId, string $fecha, ?string $excluirCitaId = null): bool { return false; }
        };

        $politica = new class extends PoliticaAccesoCitas {
            public function esAdmin(UsuarioAutenticado $usuario): bool { return true; }
            public function obtenerProfesionalIdDeUsuario(string $userId): ?string { return null; }
        };

        $caso = new ListarCitas($repo, $politica);
        $usuario = new UsuarioAutenticado('u1', 'admin@test.com', null, 'ADMIN', ['ADMIN'], 0);

        $res = $caso->ejecutar(['page' => 2, 'limit' => 10, 'status' => 'SCHEDULED'], $usuario, null);

        $this->assertSame(2, $res['page']);
        $this->assertSame(10, $res['limit']);
        $this->assertSame(1, $res['total']);
        $this->assertSame('cita-1', $res['data'][0]['id']);
        $this->assertSame('2026-12-21', $res['data'][0]['appointmentDate']);
        $this->assertSame('SCHEDULED', $res['data'][0]['status']);
        $this->assertSame('SCHEDULED', $repo->ultimoFiltro['status']);
    }

    public function test_rechaza_scope_de_otra_clinica_para_no_admin(): void
    {
        $repo = new class implements RepositorioCitas {
            public function buscarPorId(string $id): ?object { return null; }
            public function buscarPorIdConSlot(string $id): ?object { return null; }
            public function bloquearPorId(string $id): ?object { return null; }
            public function insertar(array $fila): void {}
            public function actualizar(string $id, array $cambios): void {}
            public function listar(array $filtros, int $pagina, int $limite): array { return ['items' => [], 'total' => 0]; }
            public function listarPorPaciente(string $patientId): array { return []; }
            public function contarActivasEnSlot(string $slotId): int { return 0; }
            public function tieneCitaActivaEnFecha(string $patientId, string $fecha, ?string $excluirCitaId = null): bool { return false; }
        };
        $politica = new PoliticaAccesoCitas();
        $caso = new ListarCitas($repo, $politica);
        $usuario = new UsuarioAutenticado('u2', 'staff@test.com', 'clinic-a', 'STAFF', ['STAFF'], 0);

        $this->expectException(\App\Compartido\Dominio\Excepciones\ExcepcionProhibida::class);
        $caso->ejecutar([], $usuario, 'clinic-b');
    }
}
