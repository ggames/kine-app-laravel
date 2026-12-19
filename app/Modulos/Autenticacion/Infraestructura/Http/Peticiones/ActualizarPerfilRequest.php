<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

class ActualizarPerfilRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'firstName' => ['sometimes', 'nullable', 'string', 'max:100'],
            'lastName' => ['sometimes', 'nullable', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'healthInsuranceId' => ['sometimes', 'nullable', 'uuid'],
            'nroAfiliado' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
