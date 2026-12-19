<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Facturacion\Aplicacion\Servicios\BillingConfigService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing.Controller;

/** Controlador de config de billing (ADMIN y CLINIC_ADMIN). */
class BillingConfigController extends Controller
{
    public function __construct(
        private readonly BillingConfigService $service,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->obtener($usuario?->clinicId),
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

    public function update(Request $request, string $clinicId): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->actualizar($clinicId, $request->validated(), $usuario?->userId),
        );
    }
}