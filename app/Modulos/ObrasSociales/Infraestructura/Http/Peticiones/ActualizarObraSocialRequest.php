<?php

namespace App\Modulos\ObrasSociales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para actualizar una obra social (réplica de UpdateHealthInsuranceDto). */
class ActualizarObraSocialRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'coverageDetails' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
