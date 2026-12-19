<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\HistoriasClinicas\Dominio\Valores\EstatusHistoria;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar una historia clínica. */
class HistoriaClinicaRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patientId' => ['required', 'uuid', 'exists:patients,id'],
            'professionalId' => ['required', 'uuid', 'exists:professionals,id'],
            'diagnosis' => ['sometimes', 'nullable', 'string'],
            'medicalRecordNumber' => ['sometimes', 'nullable', 'string', 'max:50'],
            'referringDoctor' => ['sometimes', 'nullable', 'string', 'max:200'],
            'medicalReferralDocument' => ['sometimes', 'nullable', 'string', 'max:255'],
            'medicalHistory' => ['sometimes', 'nullable', 'text'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(EstatusHistoria::cases()))],
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
        ];
    }
}