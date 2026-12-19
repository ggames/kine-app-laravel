<?php

namespace App\Modulos\Usuarios\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Compartido\Infraestructura\Validacion\ReglasContrasena;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Illuminate\Validation\Rule;

class CrearUsuarioAdminRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ReglasContrasena::basicas(8),
            'roles' => ['sometimes', 'nullable', 'array'],
            'roles.*' => ['string', Rule::in(Roles::ASIGNABLES)],
            'role' => ['sometimes', 'nullable', 'string', Rule::in(Roles::ASIGNABLES)],
            'clinicId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
