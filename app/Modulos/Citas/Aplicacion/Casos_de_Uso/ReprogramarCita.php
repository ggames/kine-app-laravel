<?php

namespace App\Modulos\Citas\Aplicacion\Casos_de_Uso;

use App\Modulos\Citas\Aplicacion\Servicios\CitasService;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;

class ReprogramarCita
{
    public function __construct(private readonly CitasService $service) {}

    public function ejecutar(string $id, string $nuevoTimeSlotId, ?string $motivo, UsuarioAutenticado $usuario): array
    {
        return $this->service->reprogramar($id, $nuevoTimeSlotId, $motivo, $usuario);
    }
}
