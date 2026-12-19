<?php

namespace App\Modulos\Metrics\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;

/** Petición para check de métricas (sin campos de cuerpo). */
class CheckMetricsRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}