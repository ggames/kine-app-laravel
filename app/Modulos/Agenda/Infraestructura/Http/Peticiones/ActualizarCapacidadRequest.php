<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para actualizar la capacidad máxima de turnos. */
class ActualizarCapacidadRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'maxCapacity' => ['required', 'integer', 'min:1'],
        ];
    }
}
