<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

class WeeklyScheduleRequest extends PeticionApi
{
    public function rules(): array
    {
        $actualizando = $this->route('id') !== null;
        $requerido = $actualizando ? ['sometimes'] : ['required'];

        return [
            'dayOfWeek' => array_merge($requerido, ['integer', 'min:1', 'max:7']),
            'startTime' => array_merge($requerido, ['string', 'max:20']),
            'endTime' => array_merge($requerido, ['string', 'max:20']),
            'slotDurationMinutes' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'maxCapacityPerSlot' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}
