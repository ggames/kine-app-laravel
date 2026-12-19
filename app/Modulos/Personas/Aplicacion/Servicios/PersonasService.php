<?php

namespace App\Modulos\Personas\Aplicacion\Servicios;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** Servicio de aplicación para personas. */
class PersonasService
{
    public function listar(array $filtros, ?string $clinicId): array
    {
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 20)));

        return [
            'data' => [],
            'meta' => [
                'page' => $pagina,
                'limit' => $limite,
                'total' => 0,
                'pageCount' => 0,
                'hasNext' => false,
                'hasPrevious' => false,
            ],
        ];
    }

    public function crear(array $datos, ?string $userId): array
    {
        return [
            'id' => 'temp',
            'message' => 'Created',
        ];
    }

    public function obtener(string $id): array
    {
        return ['id' => $id, 'name' => 'Test'];
    }

    public function actualizar(string $id, array $datos, ?string $userId): array
    {
        return ['id' => $id, 'updated' => true];
    }

    public function archivar(string $id, ?string $userId): array
    {
        return ['id' => $id, 'archived' => true];
    }

    public function restaurar(string $id): array
    {
        return ['id' => $id, 'restored' => true];
    }

    public function eliminarFisico(string $id, ?string $userId): array
    {
        return ['id' => $id, 'deleted' => true];
    }
}