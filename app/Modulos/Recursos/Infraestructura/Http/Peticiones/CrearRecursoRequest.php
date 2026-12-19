<?php

namespace App\Modulos\Recursos\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear un recurso (réplica de CreateResourceDto). */
class CrearRecursoRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:255'],
            'isAvailable' => ['sometimes', 'boolean'],
        ];
    }
}
