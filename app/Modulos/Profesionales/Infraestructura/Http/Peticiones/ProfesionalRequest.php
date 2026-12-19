<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Profesionales\Dominio\Valores\Especialidad;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar un profesional. */
class ProfesionalRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'personId' => ['required', 'uuid', 'exists:persons,id'],
            'specialty' => ['required', 'string', Rule::in(array_keys(Especialidad::cases()))],
            'licenseNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}