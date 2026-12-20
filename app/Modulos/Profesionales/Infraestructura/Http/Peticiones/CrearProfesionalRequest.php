<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

/** Petición para crear un profesional (réplica de CreateProfessionalDto). */
class CrearProfesionalRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'personId' => ['sometimes', 'nullable', 'uuid'],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'specialty' => ['required', 'string', 'max:255'],
            'documentId' => ['required', 'string', 'max:20'],
            'licenseNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'email', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            // Campos de persona opcionales (el frontend puede enviarlos)
            'birthDate' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', 'string', Rule::in(['MALE', 'FEMALE', 'OTHER', 'NOT_SPECIFIED'])],
            'address' => ['sometimes', 'nullable', 'string', 'max:250'],
            'emergencyContactName' => ['sometimes', 'nullable', 'string', 'max:200'],
            'emergencyContactPhone' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}
