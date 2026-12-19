<?php

namespace App\Modulos\Tratamientos\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear un tratamiento (réplica de CreateTreatmentDto). */
class TratamientoRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'professionalId' => ['required', 'uuid', 'exists:professionals,id'],
            'description' => ['required', 'string', 'max:255'],
            'totalSessions' => ['required', 'integer', 'min:1'],
            'startDate' => ['sometimes', 'nullable', 'date'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}
