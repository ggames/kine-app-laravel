<?php

namespace App\Modulos\Reportes\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Filtros para reportes (absentismo/ocupación/resumen tratamientos). */
class ReporteRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fechaInicio' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'fechaFin' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'professionalId' => ['sometimes', 'nullable', 'uuid', 'exists:professionals,id'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
