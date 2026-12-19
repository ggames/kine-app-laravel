<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar una factura. */
class InvoiceRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'status' => ['sometimes', 'nullable', 'string'],
            'isElectronic' => ['sometimes', 'nullable', 'boolean'],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}