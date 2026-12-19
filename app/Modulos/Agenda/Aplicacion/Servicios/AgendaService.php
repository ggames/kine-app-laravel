<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de aplicación de agenda diaria y turnos (réplica de AgendaService). */
class AgendaService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarAgendas(): array
    {
        $agendas = DB::table('daily_agendas')
            ->orderByDesc('date')
            ->get();

        return $agendas
            ->map(fn (object $agenda): array => $this->formatearAgenda($agenda))
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarSlotsAgenda(string $agendaId): array
    {
        $agenda = DB::table('daily_agendas')->where('id', $agendaId)->first();
        if (! $agenda) {
            throw new ExcepcionNoEncontrada('Agenda not found');
        }

        return $this->slotsDeAgenda($agendaId);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crearAgendaDiaria(array $datos): array
    {
        $professionalId = (string) $datos['professionalId'];
        $fecha = substr((string) $datos['date'], 0, 10);

        $profesionalExiste = DB::table('professionals')->where('id', $professionalId)->exists();
        if (! $profesionalExiste) {
            throw new ExcepcionNoEncontrada("Profesional {$professionalId} no encontrado");
        }

        $existente = DB::table('daily_agendas')
            ->where('professionalId', $professionalId)
            ->where('date', $fecha)
            ->exists();
        if ($existente) {
            throw new ExcepcionReglaDeNegocio('Agenda already exists for this professional on this date');
        }

        $horaInicio = (int) ($datos['startHour'] ?? 8);
        $horaFin = (int) ($datos['endHour'] ?? 18);
        $capacidad = max(1, (int) ($datos['maxCapacity'] ?? 6));
        $clinicId = DB::table('clinics')->orderBy('name')->value('id');
        $ahora = now()->format('Y-m-d H:i:s');

        $agendaId = (string) Str::uuid();
        DB::table('daily_agendas')->insert([
            'id' => $agendaId,
            'professionalId' => $professionalId,
            'date' => $fecha,
            'clinicId' => is_string($clinicId) ? $clinicId : null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        for ($hora = $horaInicio; $hora < $horaFin; $hora++) {
            DB::table('time_slots')->insert([
                'id' => (string) Str::uuid(),
                'professional_id' => $professionalId,
                'clinic_id' => is_string($clinicId) ? $clinicId : null,
                'agendaId' => $agendaId,
                'date' => $fecha,
                'start_time' => sprintf('%02d:00:00', $hora),
                'end_time' => sprintf('%02d:00:00', $hora + 1),
                'status' => 'AVAILABLE',
                'capacity' => $capacidad,
            ]);
        }

        return $this->formatearAgenda(
            DB::table('daily_agendas')->where('id', $agendaId)->first(),
        );
    }

    /**
     * @return array{disponible: bool, message: string}
     */
    public function verificarDisponibilidad(string $professionalId, string $fecha): array
    {
        $slots = DB::table('time_slots')
            ->where('professional_id', $professionalId)
            ->where('date', substr($fecha, 0, 10))
            ->where('status', 'AVAILABLE')
            ->where('capacity', '>', 0)
            ->get();

        foreach ($slots as $slot) {
            $activas = $this->contarActivasEnSlot((string) $slot->id);
            if ($activas < max(1, (int) $slot->capacity)) {
                return [
                    'disponible' => true,
                    'message' => 'Profesional disponible en la fecha solicitada',
                ];
            }
        }

        return [
            'disponible' => false,
            'message' => 'No hay turnos disponibles para la fecha solicitada',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function actualizarCapacidadGlobal(int $maxCapacity): array
    {
        $actualizados = DB::table('time_slots')->update([
            'capacity' => $maxCapacity,
            'updated_at' => now()->format('Y-m-d H:i:s'),
        ]);

        return [
            'updated' => $actualizados,
            'maxCapacity' => $maxCapacity,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function actualizarCapacidadAgenda(string $agendaId, int $maxCapacity): array
    {
        $agenda = DB::table('daily_agendas')->where('id', $agendaId)->first();
        if (! $agenda) {
            throw new ExcepcionNoEncontrada('Agenda not found');
        }

        $actualizados = DB::table('time_slots')
            ->where('agendaId', $agendaId)
            ->update([
                'capacity' => $maxCapacity,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);

        return [
            'agendaId' => $agendaId,
            'updated' => $actualizados,
            'maxCapacity' => $maxCapacity,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function actualizarCapacidadSlot(string $slotId, int $maxCapacity): array
    {
        $slot = DB::table('time_slots')->where('id', $slotId)->first();
        if (! $slot) {
            throw new ExcepcionNoEncontrada('Time slot not found');
        }

        DB::table('time_slots')
            ->where('id', $slotId)
            ->update([
                'capacity' => $maxCapacity,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);

        $actualizado = DB::table('time_slots')->where('id', $slotId)->first();

        return $this->formatearSlot($actualizado);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatearAgendaPublica(object $agenda): array
    {
        return $this->formatearAgenda($agenda);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearAgenda(object $agenda): array
    {
        return [
            'id' => (string) $agenda->id,
            'professionalId' => (string) $agenda->professionalId,
            'date' => (string) $agenda->date,
            'clinicId' => $agenda->clinicId ?? null,
            'slots' => $this->slotsDeAgenda((string) $agenda->id),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function slotsDeAgenda(string $agendaId): array
    {
        return DB::table('time_slots')
            ->where('agendaId', $agendaId)
            ->orderBy('start_time')
            ->get()
            ->map(fn (object $slot): array => $this->formatearSlot($slot))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearSlot(object $slot): array
    {
        $id = (string) $slot->id;
        $activas = $this->contarActivasEnSlot($id);

        return [
            'id' => $id,
            'agendaId' => $slot->agendaId ?? null,
            'professionalId' => $slot->professional_id ?? null,
            'clinicId' => $slot->clinic_id ?? null,
            'date' => $slot->date ?? null,
            'startTime' => $slot->start_time ?? null,
            'endTime' => $slot->end_time ?? null,
            'status' => $slot->status ?? 'AVAILABLE',
            'maxCapacity' => (int) ($slot->capacity ?? 1),
            'currentBookings' => $activas,
        ];
    }

    private function contarActivasEnSlot(string $slotId): int
    {
        return DB::table('appointments')
            ->where('timeSlotId', $slotId)
            ->whereIn('status', EstadoCita::activos())
            ->count();
    }
}
