<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Agenda\Aplicacion\Servicios\AgendaService;
use App\Modulos\Agenda\Aplicacion\Servicios\TimeSlotService;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\ActualizarCapacidadRequest;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\TimeSlotRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class TimeSlotController extends Controller
{
    public function __construct(
        private readonly TimeSlotService $service,
        private readonly AgendaService $agendaService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id')) ?? $request->query('clinicId');
        $date = $request->query('date');
        $professionalId = $request->query('professionalId');

        if (is_string($date) && $date !== '') {
            return response()->json($this->service->listarPorFecha($date, is_string($professionalId) ? $professionalId : null, is_string($clinicId) ? $clinicId : null), 200);
        }

        return response()->json($this->service->listar(null, is_string($professionalId) ? $professionalId : null, is_string($clinicId) ? $clinicId : null), 200);
    }

    public function byDate(Request $request): JsonResponse
    {
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id')) ?? $request->query('clinicId');
        $professionalId = $request->query('professionalId');

        return response()->json(
            $this->service->listarPorFecha((string) $request->query('date'), is_string($professionalId) ? $professionalId : null, is_string($clinicId) ? $clinicId : null),
            200,
        );
    }

    public function store(TimeSlotRequest $request): JsonResponse
    {
        return response()->json($this->service->crear($request->validated()), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id), 200);
    }

    public function update(TimeSlotRequest $request, string $id): JsonResponse
    {
        return response()->json($this->service->actualizar($id, $request->validated()), 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->eliminar($id);

        return response()->json(null, 200);
    }

    public function updateCapacity(ActualizarCapacidadRequest $request, string $id): JsonResponse
    {
        $datos = $request->validated();

        return response()->json($this->agendaService->actualizarCapacidadSlot($id, (int) $datos['maxCapacity']), 200);
    }

    public function updateAgendaCapacity(ActualizarCapacidadRequest $request, string $agendaId): JsonResponse
    {
        $datos = $request->validated();

        return response()->json($this->agendaService->actualizarCapacidadAgenda($agendaId, (int) $datos['maxCapacity']), 200);
    }

    public function updateGlobalCapacity(ActualizarCapacidadRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json($this->agendaService->actualizarCapacidadGlobal((int) $datos['maxCapacity']), 200);
    }
}
