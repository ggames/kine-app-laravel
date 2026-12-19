<?php

namespace App\Modulos\Tratamientos\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Tratamientos\Dominio\Valores\EstadoTratamiento;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar un tratamiento. */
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
            'status' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(EstadoTratamiento::cases()))],
            'startDate' => ['sometimes', 'nullable', 'date'],
            'endDate' => ['sometimes', 'nullable', 'date'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}