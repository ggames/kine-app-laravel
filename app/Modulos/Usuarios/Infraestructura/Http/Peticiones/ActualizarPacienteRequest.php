<?php

namespace App\Modulos\Usuarios\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para actualizar un paciente. */
class ActualizarPacienteRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'firstName' => ['sometimes', 'string', 'max:100'],
            'lastName' => ['sometimes', 'string', 'max:100'],
            'documentId' => ['sometimes', 'string', 'max:20'],
            'birthDate' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', 'string', 'in:MALE,FEMALE,OTHER,NOT_SPECIFIED'],
            'address' => ['sometimes', 'nullable', 'string', 'max:250'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:100'],
            'emergencyContactName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'emergencyContactPhone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'healthInsuranceId' => ['sometimes', 'nullable', 'string', 'max:64'],
            'obraSocialId' => ['sometimes', 'nullable', 'string', 'max:64'],
            'prepagaId' => ['sometimes', 'nullable', 'string', 'max:64'],
            'nroAfiliado' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
