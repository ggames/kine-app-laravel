<?php

namespace App\Modulos\Recursos\Infraestructura\Http\Controladores;

use App\Modulos\Recursos\Aplicacion\Servicios\RecursosService;
use App\Modulos\Recursos\Infraestructura\Http\Peticiones\ActualizarRecursoRequest;
use App\Modulos\Recursos\Infraestructura\Http\Peticiones\CrearRecursoRequest;
use App\Modulos\Recursos\Infraestructura\Http\Peticiones\ListarRecursosRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/** Controlador de recursos (equivalente a ResourcesController de NestJS). */
class RecursosController extends Controller
{
    public function __construct(
        private readonly RecursosService $service,
    ) {
    }

    public function index(ListarRecursosRequest $request): JsonResponse
    {
        return response()->json($this->service->listar($request->validated()), 200);
    }

    public function store(CrearRecursoRequest $request): JsonResponse
    {
        return response()->json($this->service->crear($request->validated()), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function actualizar(ActualizarRecursoRequest $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->actualizar($id, $request->validated()),
            200,
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->eliminar($id);

        return response()->json(null, 200);
    }
}
