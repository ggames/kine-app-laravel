<?php

namespace App\Modulos\Citas\Aplicacion\Casos_de_Uso;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;
use App\Modulos\Citas\Aplicacion\PoliticaAccesoCitas;
use App\Modulos\Citas\Dominio\Contratos\RepositorioCitas;
use App\Modulos\Citas\Dominio\Entidades\Cita;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;

class ListarCitas
{
    public function __construct(
        private readonly RepositorioCitas $citas,
        private readonly PoliticaAccesoCitas $politica,
    ) {
    }

    /** @param array<string, mixed> $filtros */
    public function ejecutar(array $filtros, UsuarioAutenticado $usuario, ?string $clinicIdScope = null): array
    {
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 20)));
        $esAdmin = $this->politica->esAdmin($usuario);
        $roles = $usuario->rolesNormalizados();

        if ($clinicIdScope !== null && $clinicIdScope !== '' && ! $esAdmin && $clinicIdScope !== $usuario->clinicId) {
            throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }

        $clinicId = $clinicIdScope !== null && $clinicIdScope !== '' ? $clinicIdScope : null;
        if (! $esAdmin && $clinicId === null) {
            $clinicId = $usuario->clinicId;
        }
        if (! $esAdmin && $clinicId === null) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $f = $filtros;
        $f['clinicId'] = $clinicId;

        $puedeVerTodosProfesionales = $esAdmin || in_array(Roles::CLINIC_ADMIN, $roles, true);
        $professionalId = isset($filtros['professionalId']) ? (string) $filtros['professionalId'] : null;
        if (! $puedeVerTodosProfesionales) {
            $propio = $this->politica->obtenerProfesionalIdDeUsuario($usuario->userId);
            if ($propio !== null) {
                if ($professionalId !== null && $professionalId !== $propio) {
                    throw new ExcepcionNoEncontrada('Resource not found');
                }
                $professionalId = $propio;
            }
        }
        $f['professionalId'] = $professionalId ?: ($filtros['professionalId'] ?? null);

        $resultado = $this->citas->listar($f, $pagina, $limite);
        $data = array_map(fn (object $fila): array => $this->formatearFila($fila), $resultado['items']);

        return [
            'data' => $data,
            'total' => $resultado['total'],
            'page' => $pagina,
            'limit' => $limite,
        ];
    }

    /** @return array<string, mixed> */
    private function formatearFila(object $fila): array
    {
        $cita = Cita::reconstituir($fila)->aArreglo();
        $cita['appointmentDate'] = $fila->slotDate ?? null;
        $cita['timeSlot'] = [
            'id' => $fila->timeSlotId,
            'date' => $fila->slotDate ?? null,
            'startTime' => $fila->slotStartTime ?? null,
            'endTime' => $fila->slotEndTime ?? null,
        ];

        return $cita;
    }
}
