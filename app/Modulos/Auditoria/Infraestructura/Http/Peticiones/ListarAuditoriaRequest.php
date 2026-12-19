<?php

namespace App\Modulos\Auditoria\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use Illuminate\Validation\Rule;

class ListarAuditoriaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string'],
            'eventType' => ['sometimes', 'nullable', 'string', Rule::in(EventoAuditoria::valores())],
            'actorUserId' => ['sometimes', 'nullable', 'uuid'],
            'targetUserId' => ['sometimes', 'nullable', 'uuid'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
