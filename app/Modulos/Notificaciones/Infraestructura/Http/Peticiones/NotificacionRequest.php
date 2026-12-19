<?php

namespace App\Modulos\Notificaciones\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Notificaciones\Dominio\Valores\TipoNotificacion;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar una notificación. */
class NotificacionRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'userId' => ['required', 'uuid'],
            'type' => ['required', 'string', Rule::in(array_keys(TipoNotificacion::cases()))],
            'title' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string'],
            'data' => ['sometimes', 'nullable', 'array'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}