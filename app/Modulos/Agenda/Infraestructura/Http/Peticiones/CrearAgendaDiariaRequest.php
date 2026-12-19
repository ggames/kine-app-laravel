<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear una agenda diaria con turnos automáticos. */
class CrearAgendaDiariaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'professionalId' => ['required', 'uuid'],
            'date' => ['required', 'date'],
            'startHour' => ['sometimes', 'integer', 'min:0', 'max:23'],
            'endHour' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'maxCapacity' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
