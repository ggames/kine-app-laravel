<?php

namespace App\Modulos\Usuarios\Aplicacion\CasosDeUso;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;

/** Obtiene el detalle administrativo de un usuario. */
class ObtenerUsuarioAdmin
{
    public function __construct(private readonly RepositorioUsuarios $repositorio)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function ejecutar(string $id): array
    {
        $usuario = $this->repositorio->buscarAdminPorId($id);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada("User {$id} not found");
        }

        return $usuario;
    }
}
