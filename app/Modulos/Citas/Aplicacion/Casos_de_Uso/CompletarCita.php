<?php

namespace App\Modulos\Citas\Aplicacion\Casos_de_Uso;

use App\Modulos\Citas\Aplicacion\Servicios\CitasService;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;

class CompletarCita
{
    public function __construct(private readonly CitasService $service) {}

    public function ejecutar(string $id, ?string $notas, UsuarioAutenticado $usuario): array
    {
        return $this->service->completar($id, $notas, $usuario);
    }
}
