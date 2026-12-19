<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para crear una historia clínica (CreateMedicalHistoryDto). */
class HistoriaClinicaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'medicalRecordNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'diagnosis' => ['sometimes', 'nullable', 'string'],
            'referringDoctor' => ['sometimes', 'nullable', 'string', 'max:200'],
            'medicalReferralDocument' => ['sometimes', 'nullable', 'string', 'max:255'],
            'medicalHistory' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
