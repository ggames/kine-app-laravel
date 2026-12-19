<?php

namespace App\Modulos\Usuarios\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Illuminate\Validation\Rule;

class ListarUsuariosRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(array_column(EstadoUsuario::cases(), 'value'))],
            'role' => ['sometimes', 'nullable', 'string', Rule::in(Roles::ASIGNABLES)],
        ];
    }
}
