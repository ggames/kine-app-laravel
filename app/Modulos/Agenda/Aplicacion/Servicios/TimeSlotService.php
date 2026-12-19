<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TimeSlotService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listar(?string $date, ?string $professionalId, ?string $clinicId): array
    {
        $query = DB::table('time_slots as ts')
            ->leftJoin('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
            ->select('ts.*', 'da.professionalId as agendaProfessionalId', 'da.date as agendaDate', 'da.clinicId as agendaClinicId');

        if (is_string($professionalId) && $professionalId !== '') {
            $query->where(function ($q) use ($professionalId): void {
                $q->where('ts.professional_id', $professionalId)
                    ->orWhere('da.professionalId', $professionalId);
            });
        }

        if (is_string($date) && $date !== '') {
            $date = substr($date, 0, 10);
            $query->where(function ($q) use ($date): void {
                $q->where('ts.date', $date)->orWhere('da.date', $date);
            });
        }

        if (is_string($clinicId) && $clinicId !== '') {
            $query->where(function ($q) use ($clinicId): void {
                $q->where('ts.clinic_id', $clinicId)->orWhere('da.clinicId', $clinicId);
            });
        }

        return $query->orderBy('ts.start_time')->get()->map(fn (object $fila): array => $this->formatear($fila))->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarPorFecha(string $date, ?string $professionalId, ?string $clinicId): array
    {
        return $this->listar(substr($date, 0, 10), $professionalId, $clinicId);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id): array
    {
        $fila = $this->buscar($id);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("TimeSlot con ID o parámetro {$id} no encontrado");
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos): array
    {
        $id = (string) Str::uuid();
        $agendaId = $datos['agendaId'] ?? null;
        $agenda = null;
        if (is_string($agendaId) && $agendaId !== '') {
            $agenda = DB::table('daily_agendas')->where('id', $agendaId)->first();
            if (! $agenda) {
                throw new ExcepcionNoEncontrada('Agenda not found');
            }
        }

        DB::table('time_slots')->insert([
            'id' => $id,
            'professional_id' => $agenda->professionalId ?? null,
            'clinic_id' => $agenda->clinicId ?? null,
            'agendaId' => $agendaId,
            'weeklyScheduleId' => $datos['weeklyScheduleId'] ?? null,
            'date' => $agenda->date ?? null,
            'start_time' => (string) $datos['startTime'],
            'end_time' => (string) $datos['endTime'],
            'status' => 'AVAILABLE',
            'capacity' => max(1, (int) ($datos['maxCapacity'] ?? 1)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->obtener($id);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos): array
    {
        $actual = $this->buscar($id);
        if (! $actual) {
            throw new ExcepcionNoEncontrada("TimeSlot con ID o parámetro {$id} no encontrado");
        }

        $cambios = [];
        if (array_key_exists('startTime', $datos)) {
            $cambios['start_time'] = $datos['startTime'];
        }
        if (array_key_exists('endTime', $datos)) {
            $cambios['end_time'] = $datos['endTime'];
        }
        if (array_key_exists('agendaId', $datos)) {
            $cambios['agendaId'] = $datos['agendaId'];
        }
        if (array_key_exists('weeklyScheduleId', $datos)) {
            $cambios['weeklyScheduleId'] = $datos['weeklyScheduleId'];
        }
        if (array_key_exists('maxCapacity', $datos)) {
            $nueva = (int) $datos['maxCapacity'];
            $activas = $this->contarActivas((string) $actual->id);
            if ($nueva < $activas) {
                throw new ExcepcionReglaDeNegocio(
                    "La capacidad máxima ({$nueva}) no puede ser menor a las reservas activas actualizadas ({$activas}).",
                );
            }
            $cambios['capacity'] = $nueva;
            $cambios['status'] = $nueva <= $activas ? 'BOOKED' : 'AVAILABLE';
        }

        if ($cambios !== []) {
            $cambios['updated_at'] = now();
            DB::table('time_slots')->where('id', $actual->id)->update($cambios);
        }

        return $this->obtener((string) $actual->id);
    }

    public function eliminar(string $id): void
    {
        $this->obtener($id);
        DB::table('time_slots')->where('id', $id)->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function actualizarCapacidadAgenda(string $agendaId, int $maxCapacity): array
    {
        $slots = DB::table('time_slots')->where('agendaId', $agendaId)->get();
        if ($slots->isEmpty()) {
            throw new ExcepcionNoEncontrada("No se encontraron slots para la agenda {$agendaId}");
        }
        foreach ($slots as $slot) {
            $activas = $this->contarActivas((string) $slot->id);
            if ($maxCapacity < $activas) {
                throw new ExcepcionReglaDeNegocio(
                    "No se puede aplicar capacidad ({$maxCapacity}) porque el slot {$slot->start_time} - {$slot->end_time} posee {$activas} reservas activas.",
                );
            }
        }
        foreach ($slots as $slot) {
            $activas = $this->contarActivas((string) $slot->id);
            DB::table('time_slots')->where('id', $slot->id)->update([
                'capacity' => $maxCapacity,
                'status' => $maxCapacity <= $activas ? 'BOOKED' : 'AVAILABLE',
                'updated_at' => now(),
            ]);
        }

        return $this->listar(null, null, null);
    }

    private function buscar(string $id): ?object
    {
        $fila = DB::table('time_slots as ts')
            ->leftJoin('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
            ->select('ts.*', 'da.professionalId as agendaProfessionalId', 'da.date as agendaDate', 'da.clinicId as agendaClinicId')
            ->where('ts.id', $id)
            ->first();
        if ($fila) {
            return $fila;
        }

        // Compatibilidad NestJS: findOne acepta startTime o agendaId.
        return DB::table('time_slots as ts')
            ->leftJoin('daily_agendas as da', 'da.id', '=', 'ts.agendaId')
            ->select('ts.*', 'da.professionalId as agendaProfessionalId', 'da.date as agendaDate', 'da.clinicId as agendaClinicId')
            ->where('ts.start_time', $id)
            ->orWhere('ts.agendaId', $id)
            ->first();
    }

    private function contarActivas(string $slotId): int
    {
        return (int) DB::table('appointments')
            ->where('timeSlotId', $slotId)
            ->whereIn('status', EstadoCita::activos())
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        $id = (string) $fila->id;
        $activas = $this->contarActivas($id);
        $capacidad = (int) ($fila->capacity ?? 1);

        return [
            'id' => $id,
            'agendaId' => $fila->agendaId ?? null,
            'weeklyScheduleId' => $fila->weeklyScheduleId ?? null,
            'professionalId' => $fila->professional_id ?? $fila->agendaProfessionalId ?? null,
            'clinicId' => $fila->clinic_id ?? $fila->agendaClinicId ?? null,
            'date' => $fila->date ?? $fila->agendaDate ?? null,
            'startTime' => $fila->start_time ?? null,
            'endTime' => $fila->end_time ?? null,
            'status' => $fila->status ?? 'AVAILABLE',
            'maxCapacity' => $capacidad,
            'capacity' => $capacidad,
            'currentBookings' => $activas,
        ];
    }
}
