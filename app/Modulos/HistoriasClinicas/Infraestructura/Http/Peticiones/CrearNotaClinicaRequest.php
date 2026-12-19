<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear una nota clínica (CreateClinicalNoteDto). */
class CrearNotaClinicaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'professionalId' => ['sometimes', 'nullable', 'uuid', 'exists:professionals,id'],
            'appointmentId' => ['sometimes', 'nullable', 'uuid', 'exists:appointments,id'],
            'treatmentId' => ['sometimes', 'nullable', 'uuid', 'exists:treatments,id'],
            'content' => ['present', 'string', 'max:10000'],
        ];
    }
}
