<?php

namespace App\Modulos\Privacidad\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Privacidad\Dominio\Valores\AnonimizacionNivel;
use Illuminate\Validation\Rule;

/** Petición para anonimizar un paciente. */
class AnonimizacionRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'nivel' => ['required', 'string', Rule::in(array_keys(AnonimizacionNivel::cases()))],
            'datosAAnonimizar' => ['sometimes', 'nullable', 'array'],
        ];
    }
}