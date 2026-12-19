<?php

namespace App\Modulos\Notificaciones\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Notificaciones\Aplicacion\Servicios\NotificacionesService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de notificaciones (ADMIN y CLINIC_ADMIN). */
class NotificacionesController extends Controller
{
    public function __construct(
        private readonly NotificacionesService $service,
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
}