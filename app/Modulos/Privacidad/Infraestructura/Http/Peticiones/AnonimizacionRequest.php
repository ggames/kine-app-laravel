<?php

namespace App\Modulos\Privacidad\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para anonimizar un paciente (AnonymizePatientDto). */
class AnonimizacionRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirm' => [
                'required',
                'boolean',
                function (string $atributo, mixed $valor, \Closure $fail): void {
                    if ($valor !== true) {
                        $fail('confirm debe ser true para anonimizar');
                    }
                },
            ],
        ];
    }
}
