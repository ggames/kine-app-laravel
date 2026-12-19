<?php

namespace App\Modulos\Personas\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Personas\Dominio\Valores\DocumentId;
use App\Modulos\Personas\Aplicacion\Servicios\PersonasService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** Controlador de personas (ADMIN y CLINIC_ADMIN). */
class PersonasController extends Controller
{
    public function __construct(
        private readonly PersonasService $service,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->listar($request->all(), $usuario?->clinicId),
            200,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->crear($request->validated(), $usuario?->userId),
            201,
        );
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->actualizar($id, $request->validated(), $usuario?->userId),
        );
    }

    public function archive(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->archivar($id, $usuario?->userId),
        );
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->restaurar($id),
        );
    }

    public function remove(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->eliminarFisico($id, $usuario?->userId),
        );
    }
}