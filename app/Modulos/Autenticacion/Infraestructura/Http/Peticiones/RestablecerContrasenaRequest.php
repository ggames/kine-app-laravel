<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Compartido\Infraestructura\Validacion\ReglasContrasena;

class RestablecerContrasenaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:1'],
            'password' => ReglasContrasena::fuertes(),
        ];
    }
}
