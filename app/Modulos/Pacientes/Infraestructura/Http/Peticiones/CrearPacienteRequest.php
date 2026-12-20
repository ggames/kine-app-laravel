<?php

namespace App\Modulos\Pacientes\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

class CrearPacienteRequest extends PeticionApi
{
    public function rules(): array
    {
        return [
            'personId' => ['sometimes', 'nullable', 'uuid'],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'documentId' => ['required', 'string', 'max:20'],
            'birthDate' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', 'string', Rule::in(['MALE', 'FEMALE', 'OTHER', 'NOT_SPECIFIED'])],
            'address' => ['sometimes', 'nullable', 'string', 'max:250'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:100'],
            'emergencyContactName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'emergencyContactPhone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'healthInsuranceId' => ['sometimes', 'nullable', 'uuid'],
            'obraSocialId' => ['sometimes', 'nullable', 'uuid'],
            'prepagaId' => ['sometimes', 'nullable', 'uuid'],
            'clinicId' => ['sometimes', 'nullable', 'uuid'],
            'nroAfiliado' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
