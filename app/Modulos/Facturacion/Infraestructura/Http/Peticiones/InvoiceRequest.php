<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear una factura. */
class InvoiceRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:1'],
            'items.*.unitPrice' => ['required', 'numeric', 'min:0'],
            'paymentMethod' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
