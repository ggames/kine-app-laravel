<?php

namespace App\Modulos\Citas\Aplicacion\Casos_de_Uso;

use App\Modulos\Citas\Aplicacion\Servicios\CitasService;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;

class CrearCita
{
    public function __construct(private readonly CitasService $service) {}

    /** @param array<string, mixed> $datos */
    public function ejecutar(array $datos, UsuarioAutenticado $usuario): array
    {
        return $this->service->crear($datos, $usuario);
    }
}
