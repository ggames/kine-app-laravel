<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Agenda\Aplicacion\Servicios\WeeklyScheduleService;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\WeeklyScheduleRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class WeeklyScheduleController extends Controller
{
    public function __construct(private readonly WeeklyScheduleService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->listar($clinicId), 200);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function store(WeeklyScheduleRequest $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->crear($request->validated(), $clinicId), 201);
    }

    public function update(WeeklyScheduleRequest $request, string $id): JsonResponse
    {
        return response()->json($this->service->actualizar($id, $request->validated()), 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->eliminar($id);

        return response()->json(null, 200);
    }
}
