<?php

namespace App\Modulos\ObrasSociales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear una obra social (réplica de CreateHealthInsuranceDto). */
class CrearObraSocialRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'coverageDetails' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
