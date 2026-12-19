<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

class CerrarSesionRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'refresh_token' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
