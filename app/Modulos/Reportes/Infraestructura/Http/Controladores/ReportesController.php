<?php

namespace App\Modulos\Reportes\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Reportes\Aplicacion\Servicios\ReportesService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de reportes (ADMIN y CLINIC_ADMIN). */
class ReportesController extends Controller
{
    public function __construct(
        private readonly ReportesService $service,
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
}