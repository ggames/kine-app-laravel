<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

class TimeSlotRequest extends PeticionApi
{
    public function rules(): array
    {
        $actualizando = $this->route('id') !== null;
        $requerido = $actualizando ? ['sometimes'] : ['required'];

        return [
            'agendaId' => ['sometimes', 'nullable', 'uuid'],
            'weeklyScheduleId' => ['sometimes', 'nullable', 'uuid'],
            'startTime' => array_merge($requerido, ['string', 'max:20']),
            'endTime' => array_merge($requerido, ['string', 'max:20']),
            'maxCapacity' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
