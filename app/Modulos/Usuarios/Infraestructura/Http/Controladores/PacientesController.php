<?php

namespace App\Modulos\Usuarios\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Usuarios\Aplicacion\Servicios\PacientesService;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use App\Modulos\Usuarios\Infraestructura\Http\Peticiones\ActualizarPacienteRequest;
use App\Modulos\Usuarios\Infraestructura\Http\Peticiones\CrearPacienteRequest;
use App\Modulos\Usuarios\Infraestructura\Http\Peticiones\ListarPacientesRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de pacientes (equivalente a PatientsController de NestJS). */
class PacientesController extends Controller
{
    public function __construct(
        private readonly PacientesService $service,
    ) {
    }

    public function index(ListarPacientesRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listar($request->validated(), $usuario, $clinicId),
            200,
        );
    }

    public function store(CrearPacienteRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->crear($request->validated(), $usuario, $clinicId),
            201,
        );
    }

    public function me(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);

        return response()->json(
            $this->service->buscarPorUsuario($usuario->userId),
            200,
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->obtener($id, $usuario, $clinicId),
            200,
        );
    }

    public function showArchived(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->obtenerArchivado($id, $usuario, $clinicId),
            200,
        );
    }

    public function actualizar(ActualizarPacienteRequest $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->actualizar($id, $request->validated(), $usuario, $clinicId),
            200,
        );
    }

    public function archive(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->archivar($id, $usuario, $clinicId),
            200,
        );
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->restaurar($id, $usuario, $clinicId),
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
