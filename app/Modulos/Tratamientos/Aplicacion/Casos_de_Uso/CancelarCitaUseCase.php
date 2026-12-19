<?php

namespace App\Modulos\Tratamientos\Aplicacion\Casos_de_Uso;

use App\Modulos\Tratamientos\Dominio\Valores\EstadoCitaTratamiento;

class CancelarCitaUseCase
{
    /** Cancelar una cita */
    public function ejecutar(string $citaId, string $motivo = null): array
    {
        // Buscar cita existente
        $cita = DB::table("citas")->where("id", $citaId)->first();
        if (!$cita) {
            throw new Exception("Cita no encontrada");
        }

        // Verificar si se puede cancelar (no es estado terminal)
        if (!EstadoCitaTratamiento::esTerminal($cita['estado'])) {
            // Actualizar estado a CANCELADO
            DB::table("citas")->where("id", $citaId)->update(['estado' => EstadoCitaTratamiento::CANCELADO]);

            return [
                'citaId' => $citaId,
                'estadoActual' => EstadoCitaTratamiento::CANCELADO,
                'motivo' => $motivo,
                'mensaje' => 'Cita cancelada exitosamente',
            ];
        }

        throw new Exception("No se puede cancelar una cita ya terminal");
    }
}
