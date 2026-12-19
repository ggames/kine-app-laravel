<?php

namespace App\Modulos\Privacidad\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\ManejadorExcepcionesApi;
use App\Modulos\Privacidad\Aplicacion\Servicios\PrivacidadService;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de privacidad (ADMIN). */
class PrivacidadController extends Controller
{
    public function __construct(
        private readonly PrivacidadService $service,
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

    public function anonymize(Request $request, string $patientId): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        return response()->json(
            $this->service->anonimizar($patientId, $request->validated(), $usuario?->userId),
        );
    }
}