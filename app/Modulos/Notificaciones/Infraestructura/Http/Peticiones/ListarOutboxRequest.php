<?php

namespace App\Modulos\Notificaciones\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

/** Consulta paginada de outbox (OutboxQueryDto). */
class ListarOutboxRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['PENDING', 'SENDING', 'SENT', 'FAILED'])],
            'search' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
