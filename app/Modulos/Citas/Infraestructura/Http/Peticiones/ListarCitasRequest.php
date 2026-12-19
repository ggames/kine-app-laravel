<?php

namespace App\Modulos\Citas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;

/** Petición para listar citas con filtros y paginación. */
class ListarCitasRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dateFrom' => ['sometimes', 'nullable', 'date'],
            'dateTo' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', EstadoCita::todos())],
            'professionalId' => ['sometimes', 'nullable', 'uuid'],
            'patientId' => ['sometimes', 'nullable', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
