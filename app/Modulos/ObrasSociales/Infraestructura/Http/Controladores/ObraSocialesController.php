<?php

namespace App\Modulos\ObrasSociales\Infraestructura\Http\Controladores;

use App\Modulos\ObrasSociales\Aplicacion\Servicios\ObraSocialesService;
use App\Modulos\ObrasSociales\Infraestructura\Http\Peticiones\ActualizarObraSocialRequest;
use App\Modulos\ObrasSociales\Infraestructura\Http\Peticiones\CrearObraSocialRequest;
use App\Modulos\ObrasSociales\Infraestructura\Http\Peticiones\ListarObrasSocialesRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/** Controlador de obras sociales / health insurances. */
class ObraSocialesController extends Controller
{
    public function __construct(
        private readonly ObraSocialesService $service,
    ) {
    }

    public function index(ListarObrasSocialesRequest $request): JsonResponse
    {
        return response()->json($this->service->listar($request->validated()), 200);
    }

    public function store(CrearObraSocialRequest $request): JsonResponse
    {
        return response()->json($this->service->crear($request->validated()), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function actualizar(ActualizarObraSocialRequest $request, string $id): JsonResponse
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
