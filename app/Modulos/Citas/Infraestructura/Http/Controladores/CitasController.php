<?php

namespace App\Modulos\Citas\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Citas\Aplicacion\Servicios\CitasService;
use App\Compartido\Infraestructura\Idempotencia\ServicioIdempotencia;
use App\Modulos\Citas\Infraestructura\Http\Peticiones\CancelarCitaRequest;
use App\Modulos\Citas\Infraestructura\Http\Peticiones\CompletarCitaRequest;
use App\Modulos\Citas\Infraestructura\Http\Peticiones\CrearCitaRequest;
use App\Modulos\Citas\Infraestructura\Http\Peticiones\ListarCitasRequest;
use App\Modulos\Citas\Infraestructura\Http\Peticiones\ReprogramarCitaRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de citas (equivalente a AppointmentsController de NestJS). */
class CitasController extends Controller
{
    public function __construct(
        private readonly CitasService $service,
        private readonly ServicioIdempotencia $idempotencia,
    ) {
    }

    public function misCitas(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);

        return response()->json(
            $this->service->misCitas($usuario->userId),
            200,
        );
    }

    public function store(CrearCitaRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $datos = $request->validated();

        $cita = $this->idempotencia->ejecutar(
            clave: $request->header('Idempotency-Key'),
            userId: $usuario->userId,
            scope: 'appointments.create',
            payload: $datos,
            estadoExito: 201,
            accion: fn (): array => $this->service->crear($datos, $usuario),
        );

        return response()->json($cita, 201);
    }

    public function index(ListarCitasRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listar($request->validated(), $usuario, $clinicId),
            200,
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->obtener($id, $this->usuario($request)),
            200,
        );
    }

    public function confirmar(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->confirmar($id, $this->usuario($request)),
            200,
        );
    }

    public function completar(CompletarCitaRequest $request, string $id): JsonResponse
    {
        $datos = $request->validated();
        $notas = isset($datos['notes']) && $datos['notes'] !== null ? (string) $datos['notes'] : null;

        return response()->json(
            $this->service->completar($id, $notas, $this->usuario($request)),
            200,
        );
    }

    public function marcarAusencia(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->marcarAusencia($id, $this->usuario($request)),
            200,
        );
    }

    public function cancelar(CancelarCitaRequest $request, string $id): JsonResponse
    {
        $datos = $request->validated();
        $motivo = isset($datos['reason']) && $datos['reason'] !== null ? (string) $datos['reason'] : null;

        return response()->json(
            $this->service->cancelar($id, $motivo, $this->usuario($request)),
            200,
        );
    }

    public function reprogramar(ReprogramarCitaRequest $request, string $id): JsonResponse
    {
        $datos = $request->validated();
        $motivo = isset($datos['reason']) && $datos['reason'] !== null ? (string) $datos['reason'] : null;

        return response()->json(
            $this->service->reprogramar(
                $id,
                (string) $datos['timeSlotId'],
                $motivo,
                $this->usuario($request),
            ),
            200,
        );
    }

    private function usuario(Request $request): UsuarioAutenticado
    {
        $usuario = UsuarioActual::obtener($request);
        if (! $usuario) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        return $usuario;
    }
}
