<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Profesionales\Aplicacion\Servicios\ProfesionalesService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/** Controlador de profesionales (ADMIN y CLINIC_ADMIN). */
class ProfesionalesController extends Controller
{
    public function __construct(
        private readonly ProfesionalesService $service,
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

    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->actualizarEstado($id, $request->validated(), $usuario?->userId),
        );
    }
}