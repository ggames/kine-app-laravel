<?php

namespace App\Modulos\Citas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear una cita. */
class CrearCitaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['sometimes', 'nullable', 'uuid'],
            'professionalId' => ['sometimes', 'nullable', 'uuid'],
            'timeSlotId' => ['required', 'uuid'],
            'treatmentId' => ['sometimes', 'nullable', 'uuid'],
            'clinicId' => ['sometimes', 'nullable', 'uuid'],
            'appointmentDate' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
