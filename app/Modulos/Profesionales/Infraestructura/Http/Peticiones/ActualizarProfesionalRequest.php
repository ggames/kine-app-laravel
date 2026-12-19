<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para actualizar un profesional (réplica de UpdateProfessionalDto). */
class ActualizarProfesionalRequest extends PeticionApi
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
            'specialty' => ['sometimes', 'string', 'max:255'],
            'licenseNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'email' => ['sometimes', 'nullable', 'email', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }
}
