<?php

namespace App\Modulos\Pacientes\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

class ActualizarPacienteRequest extends PeticionApi
{
    public function rules(): array
    {
        return [
            'firstName' => ['sometimes', 'string', 'max:100'],
            'lastName' => ['sometimes', 'string', 'max:100'],
            'documentId' => ['sometimes', 'string', 'max:20'],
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
            'nroAfiliado' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
