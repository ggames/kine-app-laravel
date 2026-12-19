<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

class RegistrarProfesionalRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'firstName' => ['required', 'string'],
            'lastName' => ['required', 'string'],
            'documentId' => ['required', 'string'],
            'licenseNumber' => ['required', 'string'],
            'specialty' => ['required', 'string'],
            'roles' => ['sometimes', 'nullable', 'array'],
            'roles.*' => ['string', Rule::in(['STAFF', 'PATIENT'])],
            'password' => ['sometimes', 'nullable', 'string', 'max:72'],
            'clinicId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
