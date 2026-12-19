<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use Illuminate\Support\Facades\DB;

/** Servicio para el residual /daily-agenda (compatibilidad NestJS). */
class DailyAgendaService
{
    public function __construct(private readonly AgendaService $agendaService)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listar(): array
    {
        return $this->agendaService->listarAgendas();
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id): array
    {
        $agenda = DB::table('daily_agendas')->where('id', $id)->first();
        if (! $agenda) {
            throw new ExcepcionNoEncontrada('DailyAgenda not found');
        }

        return $this->agendaService->formatearAgendaPublica($agenda);
    }

    public function eliminar(string $id): void
    {
        $agenda = DB::table('daily_agendas')->where('id', $id)->first();
        if (! $agenda) {
            throw new ExcepcionNoEncontrada('DailyAgenda not found');
        }

        DB::transaction(function () use ($id): void {
            DB::table('time_slots')->where('agendaId', $id)->delete();
            DB::table('daily_agendas')->where('id', $id)->delete();
        });
    }
}
