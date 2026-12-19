<?php

namespace App\Modulos\Notificaciones\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Actualización parcial de preferencias de notificación. */
class ActualizarPreferenciasRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'emailEnabled' => ['sometimes', 'boolean'],
            'appointmentReminders' => ['sometimes', 'boolean'],
            'appointmentChanges' => ['sometimes', 'boolean'],
        ];
    }
}
