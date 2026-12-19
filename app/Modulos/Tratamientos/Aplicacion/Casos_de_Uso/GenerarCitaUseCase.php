<?php

namespace App\Modulos\Tratamientos\Aplicacion\Casos_de_Uso;

use App\Modulos\Tratamientos\Dominio\Valores\EstadoTratamiento;
use App\Modulos\Tratamientos\Dominio\Valores\EstadoCitaTratamiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GenerarCitaUseCase
{
    /** Crear una nueva cita para un tratamiento */
    public function ejecutar(string $tratamientoId, string $pacienteId, string $profesionalId, string $fecha, string $horaInicio, string $horaFin): array
    {
        // Buscar tratamiento existente
        $tratamiento = DB::table("tratamientos")->where("id", $tratamientoId)->first();
        if (!$tratamiento) {
            throw new Exception("Tratamiento no encontrado");
        }

        // Crear nueva cita con estado ACTIVO
        $citaId = DB::table("citas")->insertGetId([
            "tratamiento_id" => $tratamientoId,
            "paciente_id" => $pacienteId,
            "profesional_id" => $profesionalId,
            "fecha" => $fecha,
            "hora_inicio" => $horaInicio,
            "hora_fin" => $horaFin,
            "estado" => "ACTIVO",
            "created_at" => now(),
        ]);

        return [
            "cita_id" => $citaId,
            "mensaje" => "Cita generada exitosamente",
            "puede_cancelar" => true,
            "puede_reprogramar" => true,
        ];
    }
}
