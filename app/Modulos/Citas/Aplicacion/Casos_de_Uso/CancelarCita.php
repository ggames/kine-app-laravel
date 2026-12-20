<?php

namespace App\Modulos\Citas\Aplicacion\Casos_de_Uso;

use App\Modulos\Citas\Aplicacion\Servicios\CitasService;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;

class CancelarCita
{
    public function __construct(private readonly CitasService $service) {}

    public function ejecutar(string $id, ?string $motivo, UsuarioAutenticado $usuario): array
    {
        return $this->service->cancelar($id, $motivo, $usuario);
    }
}
