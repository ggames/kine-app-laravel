<?php

namespace App\Modulos\ObrasSociales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\ObrasSociales\Dominio\Valores\TipoCobertura;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar una obra social. */
class ObraSocialRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(TipoCobertura::cases()))],
            'coverageDetails' => ['sometimes', 'nullable', 'string'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}