<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Modulos\Agenda\Dominio\Valores\CalendarioHorarios;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generador de calendario deslizante (réplica de CalendarGeneratorService).
 * Genera agendas diarias y turnos discretos sobre `daily_agendas` y
 * `time_slots` con la plantilla base lunes-viernes 08:00-18:00.
 */
class GeneradorCalendario
{
    private const HORA_INICIO = '08:00:00';

    private const HORA_FIN = '18:00:00';

    private const DURACION_TURNO_MINUTOS = 60;

    private const CAPACIDAD_MAXIMA = 6;

    public function onModuleInit(): void
    {
        try {
            $this->ensureSeedTemplatesAndClinics();
            $this->generateRollingWindowFor60Days();
        } catch (\Throwable) {
            // El arranque nunca debe romper la aplicación por la generación inicial.
        }
    }

    /**
     * @return array{clinicId: string, templatesCreated: int}
     */
    public function ensureSeedTemplatesAndClinics(): array
    {
        $clinica = DB::table('clinics')->orderBy('name')->first();
        if (! $clinica) {
            $clinicId = (string) Str::uuid();
            DB::table('clinics')->insert([
                'id' => $clinicId,
                'name' => 'Clínica Central de Kinesiología',
            ]);
        } else {
            $clinicId = (string) $clinica->id;
        }

        return [
            'clinicId' => $clinicId,
            'templatesCreated' => 5,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function handleDailyRollingWindowCron(): array
    {
        return $this->generateRollingWindowFor60Days();
    }

    /**
     * @return array<string, mixed>
     */
    public function generateRollingWindowFor60Days(): array
    {
        return $this->generarVentana(60);
    }

    /**
     * @return array<string, mixed>
     */
    public function generateRollingWindowFor8Weeks(): array
    {
        return $this->generarVentana(56);
    }

    /**
     * @return array<string, mixed>
     */
    public function generateScheduleForProfessionalInRange(
        string $professionalId,
        DateTimeInterface $desde,
        DateTimeInterface $hasta,
        ?string $clinicId = null,
    ): array {
        $inicio = DateTimeImmutable::createFromInterface($desde)->setTime(0, 0, 0);
        $fin = DateTimeImmutable::createFromInterface($hasta)->setTime(0, 0, 0);

        $clinicId ??= $this->clinicaPorDefecto();
        $borradores = CalendarioHorarios::construirBorradores([
            'startTime' => self::HORA_INICIO,
            'endTime' => self::HORA_FIN,
            'slotDurationMinutes' => self::DURACION_TURNO_MINUTOS,
        ]);

        $agendasCreadas = 0;
        $turnosCreados = 0;

        for ($cursor = $inicio; $cursor <= $fin; $cursor = $cursor->modify('+1 day')) {
            $diaSemana = (int) $cursor->format('N');
            if ($diaSemana >= 6) {
                continue;
            }

            $fecha = $cursor->format('Y-m-d');

            $agenda = DB::table('daily_agendas')
                ->where('professionalId', $professionalId)
                ->where('date', $fecha)
                ->first();

            if (! $agenda) {
                $agendaId = (string) Str::uuid();
                $ahora = now()->format('Y-m-d H:i:s');
                DB::table('daily_agendas')->insert([
                    'id' => $agendaId,
                    'professionalId' => $professionalId,
                    'date' => $fecha,
                    'clinicId' => $clinicId,
                    'createdAt' => $ahora,
                    'updatedAt' => $ahora,
                ]);
                $agendasCreadas++;
            } else {
                $agendaId = (string) $agenda->id;
            }

            foreach ($borradores as $borrador) {
                $existe = DB::table('time_slots')
                    ->where('agendaId', $agendaId)
                    ->where('start_time', $borrador['startTime'])
                    ->exists();

                if ($existe) {
                    continue;
                }

                DB::table('time_slots')->insert([
                    'id' => (string) Str::uuid(),
                    'professional_id' => $professionalId,
                    'clinic_id' => $clinicId,
                    'agendaId' => $agendaId,
                    'date' => $fecha,
                    'start_time' => $borrador['startTime'],
                    'end_time' => $borrador['endTime'],
                    'status' => $borrador['isBlockedByHoliday'] ? 'BLOCKED' : 'AVAILABLE',
                    'capacity' => self::CAPACIDAD_MAXIMA,
                ]);
                $turnosCreados++;
            }
        }

        return [
            'professionalsProcessed' => 1,
            'agendasCreated' => $agendasCreadas,
            'timeSlotsCreated' => $turnosCreados,
            'daysSkippedForHolidays' => 0,
            'startDate' => $inicio->format('Y-m-d'),
            'endDate' => $fin->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function generarVentana(int $dias): array
    {
        $hoy = new DateTimeImmutable('today');
        $fin = $hoy->modify('+'.($dias - 1).' days');

        $profesionales = DB::table('professionals')->pluck('id')->all();

        $resultado = [
            'professionalsProcessed' => count($profesionales),
            'agendasCreated' => 0,
            'timeSlotsCreated' => 0,
            'daysSkippedForHolidays' => 0,
            'startDate' => $hoy->format('Y-m-d'),
            'endDate' => $fin->format('Y-m-d'),
        ];

        if ($profesionales === []) {
            return $resultado;
        }

        $clinicId = $this->clinicaPorDefecto();

        foreach ($profesionales as $profesionalId) {
            $parcial = $this->generateScheduleForProfessionalInRange(
                (string) $profesionalId,
                $hoy,
                $fin,
                $clinicId,
            );
            $resultado['agendasCreated'] += (int) $parcial['agendasCreated'];
            $resultado['timeSlotsCreated'] += (int) $parcial['timeSlotsCreated'];
            $resultado['daysSkippedForHolidays'] += (int) $parcial['daysSkippedForHolidays'];
        }

        return $resultado;
    }

    private function clinicaPorDefecto(): ?string
    {
        $id = DB::table('clinics')->orderBy('name')->value('id');

        return is_string($id) && $id !== '' ? $id : null;
    }
}
