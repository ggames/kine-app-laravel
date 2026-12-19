<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

/** Petición para registrar un pago. */
class RecordPaymentRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['sometimes', 'nullable', 'string', Rule::in(['CASH', 'CARD', 'TRANSFER', 'INSURANCE'])],
            'paymentMethod' => ['sometimes', 'nullable', 'string', Rule::in(['CASH', 'CARD', 'TRANSFER', 'INSURANCE'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'referenceNumber' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
