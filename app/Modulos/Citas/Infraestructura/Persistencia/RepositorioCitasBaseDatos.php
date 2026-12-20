<?php

namespace App\Modulos\Citas\Infraestructura\Persistencia;

use App\Modulos\Citas\Dominio\Contratos\RepositorioCitas;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use Illuminate\Support\Facades\DB;

/** Implementación de persistencia de citas con Query Builder. */
class RepositorioCitasBaseDatos implements RepositorioCitas
{
    public function buscarPorId(string $id): ?object
    {
        $fila = DB::table('appointments')->where('id', $id)->first();

        return $fila ?: null;
    }

    public function buscarPorIdConSlot(string $id): ?object
    {
        $fila = DB::table('appointments')
            ->leftJoin('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId')
            ->where('appointments.id', $id)
            ->select(
                'appointments.*',
                'time_slots.date as slotDate',
                'time_slots.start_time as slotStartTime',
                'time_slots.end_time as slotEndTime',
            )
            ->first();

        return $fila ?: null;
    }

    public function bloquearPorId(string $id): ?object
    {
        $fila = DB::table('appointments')->where('id', $id)->lockForUpdate()->first();

        return $fila ?: null;
    }

    public function insertar(array $fila): void
    {
        DB::table('appointments')->insert($fila);
    }

    public function actualizar(string $id, array $cambios): void
    {
        DB::table('appointments')->where('id', $id)->update($cambios);
    }

    public function listar(array $filtros, int $pagina, int $limite): array
    {
        $query = DB::table('appointments')
            ->leftJoin('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId');

        if (! empty($filtros['clinicId'])) {
            $query->where('appointments.clinicId', (string) $filtros['clinicId']);
        }
        if (! empty($filtros['professionalId'])) {
            $query->where('appointments.professionalId', (string) $filtros['professionalId']);
        }
        if (! empty($filtros['patientId'])) {
            $query->where('appointments.patientId', (string) $filtros['patientId']);
        }
        if (! empty($filtros['status'])) {
            $query->where('appointments.status', (string) $filtros['status']);
        }
        if (! empty($filtros['dateFrom'])) {
            $query->where('time_slots.date', '>=', (string) $filtros['dateFrom']);
        }
        if (! empty($filtros['dateTo'])) {
            $query->where('time_slots.date', '<=', (string) $filtros['dateTo']);
        }

        $total = (clone $query)->count();
        $items = $query
            ->select(
                'appointments.*',
                'time_slots.date as slotDate',
                'time_slots.start_time as slotStartTime',
                'time_slots.end_time as slotEndTime',
            )
            ->orderByDesc('time_slots.date')
            ->orderByDesc('time_slots.start_time')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get()
            ->all();

        return ['items' => $items, 'total' => $total];
    }

    public function listarPorPaciente(string $patientId): array
    {
        return DB::table('appointments')
            ->leftJoin('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId')
            ->where('appointments.patientId', $patientId)
            ->select(
                'appointments.*',
                'time_slots.date as slotDate',
                'time_slots.start_time as slotStartTime',
                'time_slots.end_time as slotEndTime',
            )
            ->orderByDesc('time_slots.date')
            ->orderByDesc('time_slots.start_time')
            ->get()
            ->all();
    }

    public function contarActivasEnSlot(string $slotId): int
    {
        return DB::table('appointments')
            ->where('timeSlotId', $slotId)
            ->whereIn('status', EstadoCita::activos())
            ->count();
    }

    public function tieneCitaActivaEnFecha(string $patientId, string $fecha, ?string $excluirCitaId = null): bool
    {
        $query = DB::table('appointments')
            ->join('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId')
            ->where('appointments.patientId', $patientId)
            ->where('time_slots.date', $fecha)
            ->whereIn('appointments.status', EstadoCita::activos());

        if ($excluirCitaId !== null) {
            $query->where('appointments.id', '!=', $excluirCitaId);
        }

        return $query->exists();
    }
}
