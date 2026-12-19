<?php

namespace App\Modulos\Recursos\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Recursos\Dominio\Valores\TipoRecurso;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar un recurso. */
class RecursoRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(TipoRecurso::cases()))],
            'isAvailable' => ['sometimes', 'nullable', 'boolean'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}