<?php

namespace App\Modulos\Usuarios\Aplicacion\CasosDeUso;

use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;

/** Lista usuarios con paginación y filtros para administradores. */
class ListarUsuariosAdmin
{
    public function __construct(private readonly RepositorioUsuarios $repositorio)
    {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function ejecutar(array $datos): array
    {
        $pagina = max(1, (int) ($datos['page'] ?? 1));
        $limite = max(1, min(100, (int) ($datos['limit'] ?? 20)));

        $resultado = $this->repositorio->listarAdmin(
            $pagina,
            $limite,
            $datos['status'] ?? null,
            $datos['role'] ?? null,
            $datos['search'] ?? null,
        );

        $total = $resultado['total'];
        $cantidadPaginas = max(1, (int) ceil($total / $limite));

        return [
            'data' => $resultado['data'],
            'meta' => [
                'page' => $pagina,
                'limit' => $limite,
                'total' => $total,
                'pageCount' => $cantidadPaginas,
                'hasNext' => $pagina < $cantidadPaginas,
                'hasPrevious' => $pagina > 1,
            ],
        ];
    }
}
