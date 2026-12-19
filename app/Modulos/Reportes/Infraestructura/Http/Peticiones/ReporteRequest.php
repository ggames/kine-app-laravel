<?php

namespace App\Modulos\Reportes\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Reportes\Dominio\Valores\EstadoCita;
use Illuminate\Validation\Rule;

/** Petición para generar un reporte. */
class ReporteRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string'],
            'fechaInicio' => ['sometimes', 'nullable', 'date'],
            'fechaFin' => ['sometimes', 'nullable', 'date'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
            'professionalId' => ['sometimes', 'nullable', 'uuid', 'exists:professionals,id'],
            'patientId' => ['sometimes', 'nullable', 'uuid', 'exists:patients,id'],
        ];
    }
}