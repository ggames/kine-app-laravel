<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Compartido\Infraestructura\Validacion\ReglasContrasena;

class CambiarContrasenaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'currentPassword' => ['required', 'string', 'min:1'],
            'newPassword' => ReglasContrasena::fuertes(),
        ];
    }
}
