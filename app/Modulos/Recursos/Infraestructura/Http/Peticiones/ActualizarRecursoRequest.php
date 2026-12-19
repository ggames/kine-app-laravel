<?php

namespace App\Modulos\Recursos\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para actualizar un recurso (réplica de UpdateResourceDto). */
class ActualizarRecursoRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'max:255'],
            'isAvailable' => ['sometimes', 'boolean'],
        ];
    }
}
