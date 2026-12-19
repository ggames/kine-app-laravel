<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para subir un adjunto clínico por multipart/form-data. */
class SubirAdjuntoMultipartRequest extends PeticionApi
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
            'file' => ['required', 'file'],
        ];
    }
}
