<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear un adjunto clínico con contenido base64. */
class CrearAdjuntoRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'appointmentId' => ['sometimes', 'nullable', 'uuid'],
            'treatmentId' => ['sometimes', 'nullable', 'uuid'],
            'fileName' => ['required', 'string', 'max:255'],
            'mimeType' => ['required', 'string', 'max:128'],
            'contentBase64' => ['required', 'string'],
        ];
    }
}
