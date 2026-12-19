<?php

namespace App\Modulos\Usuarios\Dominio\Contratos;

use App\Modulos\Usuarios\Dominio\Entidades\Usuario;

/** Puerto de salida para la persistencia y consultas administrativas de usuarios. */
interface RepositorioUsuarios
{
    public function buscarPorId(string $id): ?Usuario;

    public function buscarPorEmail(string $email): ?Usuario;

    public function buscarPorHashActivacion(string $hash): ?Usuario;

    public function insertar(Usuario $usuario): void;

    public function actualizar(Usuario $usuario): void;

    /**
     * @return array{data: array<int, array<string, mixed>>, total: int}
     */
    public function listarAdmin(
        int $pagina,
        int $limite,
        ?string $estado,
        ?string $rol,
        ?string $busqueda,
    ): array;

    /**
     * @return array<string, mixed>|null
     */
    public function buscarAdminPorId(string $id): ?array;
}
