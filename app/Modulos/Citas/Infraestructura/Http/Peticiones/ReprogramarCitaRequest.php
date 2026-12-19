<?php

namespace App\Modulos\Citas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para reprogramar una cita a un nuevo turno. */
class ReprogramarCitaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'timeSlotId' => ['required', 'uuid'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
