<?php

namespace App\Modulos\Recursos\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Recursos\Aplicacion\Servicios\RecursosService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de recursos (ADMIN y CLINIC_ADMIN). */
class RecursosController extends Controller
{
    public function __construct(
        private readonly RecursosService $service,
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
}