<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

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
        ];
    }
}
