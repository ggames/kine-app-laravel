<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

class HolidayRequest extends PeticionApi
{
    public function rules(): array
    {
        $actualizando = $this->route('id') !== null;
        $requerido = $actualizando ? ['sometimes'] : ['required'];

        return [
            'id' => ['sometimes', 'nullable', 'uuid'],
            'date' => array_merge($requerido, ['date_format:Y-m-d']),
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'type' => array_merge($requerido, [Rule::in(['TOTAL', 'PARTIAL'])]),
            'partialStartTime' => ['sometimes', 'nullable', 'string', 'max:20'],
            'partialEndTime' => ['sometimes', 'nullable', 'string', 'max:20'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}
