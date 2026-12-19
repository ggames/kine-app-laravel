<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WeeklyScheduleService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listar(?string $clinicId): array
    {
        $query = DB::table('weekly_schedules');
        if (is_string($clinicId) && $clinicId !== '') {
            $query->where('clinicId', $clinicId);
        }

        return $query->orderBy('dayOfWeek')->orderBy('startTime')->get()
            ->map(fn (object $fila): array => $this->formatear($fila))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id): array
    {
        $fila = DB::table('weekly_schedules')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada('WeeklySchedule not found');
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, ?string $clinicId): array
    {
        $id = (string) Str::uuid();
        $ahora = now();
        DB::table('weekly_schedules')->insert([
            'id' => $id,
            'dayOfWeek' => (int) $datos['dayOfWeek'],
            'startTime' => (string) $datos['startTime'],
            'endTime' => (string) $datos['endTime'],
            'slotDurationMinutes' => (int) ($datos['slotDurationMinutes'] ?? 60),
            'maxCapacityPerSlot' => (int) ($datos['maxCapacityPerSlot'] ?? 1),
            'clinicId' => $clinicId ?? ($datos['clinicId'] ?? null),
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        return $this->obtener($id);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos): array
    {
        $this->obtener($id);
        $cambios = [];
        foreach (['dayOfWeek', 'startTime', 'endTime', 'slotDurationMinutes', 'maxCapacityPerSlot', 'clinicId'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }
        $cambios['updatedAt'] = now();
        DB::table('weekly_schedules')->where('id', $id)->update($cambios);

        return $this->obtener($id);
    }

    public function eliminar(string $id): void
    {
        $this->obtener($id);
        DB::table('weekly_schedules')->where('id', $id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'dayOfWeek' => (int) $fila->dayOfWeek,
            'startTime' => (string) $fila->startTime,
            'endTime' => (string) $fila->endTime,
            'slotDurationMinutes' => (int) $fila->slotDurationMinutes,
            'maxCapacityPerSlot' => (int) $fila->maxCapacityPerSlot,
            'clinicId' => $fila->clinicId,
            'createdAt' => $fila->createdAt ?? null,
            'updatedAt' => $fila->updatedAt ?? null,
        ];
    }
}
