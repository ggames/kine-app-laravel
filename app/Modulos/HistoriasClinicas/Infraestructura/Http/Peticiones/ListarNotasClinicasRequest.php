<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Consulta de notas clínicas (FindClinicalNotesQueryDto). */
class ListarNotasClinicasRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
