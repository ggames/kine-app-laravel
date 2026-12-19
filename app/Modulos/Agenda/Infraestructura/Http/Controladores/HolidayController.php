<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Agenda\Aplicacion\Servicios\HolidayService;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\HolidayRequest;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\ListarHolidaysRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class HolidayController extends Controller
{
    public function __construct(private readonly HolidayService $service)
    {
    }

    public function index(ListarHolidaysRequest $request): JsonResponse
    {
        $filtros = $request->validated();
        $usuario = UsuarioActual::obtener($request);
        $scope = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));
        if ($scope !== null) {
            $filtros['clinicId'] = $scope;
        }

        return response()->json($this->service->listar($filtros), 200);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function store(HolidayRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $usuario = UsuarioActual::obtener($request);
        $scope = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));
        if ($scope !== null) {
            $datos['clinicId'] = $scope;
        }

        return response()->json($this->service->crear($datos), 201);
    }

    public function update(HolidayRequest $request, string $id): JsonResponse
    {
        return response()->json($this->service->actualizar($id, $request->validated()), 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->eliminar($id);

        return response()->json(null, 200);
    }
}
