<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Consulta paginada de profesionales (pública y admin). */
class ListarProfesionalesRequest extends PeticionApi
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
            'clinicId' => ['sometimes', 'nullable', 'uuid'],
            'includeInactive' => ['sometimes', 'nullable', 'in:true,false,1,0,TRUE,FALSE'],
        ];
    }
}
