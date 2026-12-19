<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Controladores;

use App\Modulos\Agenda\Aplicacion\Servicios\DailyAgendaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

class DailyAgendaController extends Controller
{
    public function __construct(private readonly DailyAgendaService $service)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->service->listar(), 200);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->eliminar($id);

        return response()->json(null, 200);
    }
}
