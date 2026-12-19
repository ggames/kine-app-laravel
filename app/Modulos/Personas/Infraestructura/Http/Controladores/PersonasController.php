<?php

namespace App\Modulos\Personas\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Personas\Aplicacion\Servicios\PersonasService;
use App\Modulos\Personas\Infraestructura\Http\Peticiones\ActualizarPersonaRequest;
use App\Modulos\Personas\Infraestructura\Http\Peticiones\CrearPersonaRequest;
use App\Modulos\Personas\Infraestructura\Http\Peticiones\ListarPersonasRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de personas (ADMIN, CLINIC_ADMIN y STAFF). */
class PersonasController extends Controller
{
    public function __construct(
        private readonly PersonasService $service,
    ) {
    }

    public function index(ListarPersonasRequest $request): JsonResponse
    {
        return response()->json($this->service->listar($request->validated()), 200);
    }

    public function store(CrearPersonaRequest $request): JsonResponse
    {
        return response()->json($this->service->crear($request->validated()), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function update(ActualizarPersonaRequest $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->actualizar($id, $request->validated()),
            200,
        );
    }

    public function archive(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);

        return response()->json(
            $this->service->archivar($id, $usuario?->userId),
            200,
        );
    }

    public function restore(string $id): JsonResponse
    {
        return response()->json($this->service->restaurar($id), 200);
    }

    public function remove(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);

        return response()->json(
            $this->service->eliminar($id, $usuario?->userId),
            200,
        );
    }
}
