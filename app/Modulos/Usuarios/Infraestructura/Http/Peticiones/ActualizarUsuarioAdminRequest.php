<?php

namespace App\Modulos\Usuarios\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Illuminate\Validation\Rule;

class ActualizarUsuarioAdminRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['sometimes', 'nullable', 'email'],
            'role' => ['sometimes', 'nullable', 'string', Rule::in(Roles::ASIGNABLES)],
            'roles' => ['sometimes', 'nullable', 'array'],
            'roles.*' => ['string', Rule::in(Roles::ASIGNABLES)],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(array_column(EstadoUsuario::cases(), 'value'))],
            'clinicId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
