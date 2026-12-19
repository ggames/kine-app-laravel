<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Controladores;

use App\Modulos\Agenda\Aplicacion\Servicios\AgendaService;
use App\Modulos\Agenda\Aplicacion\Servicios\GeneradorCalendario;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\ActualizarCapacidadRequest;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\CrearAgendaDiariaRequest;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de agenda (equivalente a AgendaController de NestJS). */
class AgendaController extends Controller
{
    public function __construct(
        private readonly AgendaService $service,
        private readonly GeneradorCalendario $generador,
    ) {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->service->listarAgendas(), 200);
    }

    public function store(CrearAgendaDiariaRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->crearAgendaDiaria($request->validated()),
            201,
        );
    }

    public function slots(string $agendaId): JsonResponse
    {
        return response()->json($this->service->listarSlotsAgenda($agendaId), 200);
    }

    public function verificarDisponibilidad(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'professional_id' => ['required', 'uuid'],
            'date' => ['required', 'date'],
        ]);

        return response()->json(
            $this->service->verificarDisponibilidad(
                (string) $datos['professional_id'],
                (string) $datos['date'],
            ),
            200,
        );
    }

    public function generateRollingWindow(): JsonResponse
    {
        return response()->json($this->generador->generateRollingWindowFor60Days(), 200);
    }

    public function generateForProfessional(string $professionalId): JsonResponse
    {
        $hoy = new DateTimeImmutable('today');
        $fin = $hoy->modify('+59 days');

        return response()->json(
            $this->generador->generateScheduleForProfessionalInRange($professionalId, $hoy, $fin),
            200,
        );
    }

    public function updateGlobalCapacity(ActualizarCapacidadRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->service->actualizarCapacidadGlobal((int) $datos['maxCapacity']),
            200,
        );
    }

    public function updateAgendaCapacity(ActualizarCapacidadRequest $request, string $agendaId): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->service->actualizarCapacidadAgenda($agendaId, (int) $datos['maxCapacity']),
            200,
        );
    }

    public function updateSlotCapacity(ActualizarCapacidadRequest $request, string $slotId): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(
            $this->service->actualizarCapacidadSlot($slotId, (int) $datos['maxCapacity']),
            200,
        );
    }
}
