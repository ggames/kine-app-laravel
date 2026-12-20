<?php

namespace App\Modulos\Pacientes\Infraestructura\Http\Controladores;

use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Pacientes\Aplicacion\Servicios\PacientesService;
use App\Modulos\Pacientes\Infraestructura\Http\Peticiones\ActualizarPacienteRequest;
use App\Modulos\Pacientes\Infraestructura\Http\Peticiones\CrearPacienteRequest;
use App\Modulos\Pacientes\Infraestructura\Http\Peticiones\ListarPacientesRequest;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PacientesController extends Controller
{
    public function __construct(private readonly PacientesService $service)
    {
    }

    public function store(CrearPacienteRequest $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->crear($request->validated(), Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId, $usuario->userId),
            201,
        );
    }

    public function index(ListarPacientesRequest $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->listar($request->validated(), Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId), 200);
    }

    public function me(Request $request): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);

        return response()->json($this->service->obtenerMio($usuario->userId), 200);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->obtener($id, Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId), 200);
    }

    public function update(ActualizarPacienteRequest $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->actualizar($id, $request->validated(), Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId),
            200,
        );
    }

    public function archive(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->archivar($id, Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId, $usuario->userId), 200);
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->restaurar($id, Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId), 200);
    }

    public function archived(Request $request, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json($this->service->obtenerArchivado($id, Roles::tieneAlguno($usuario, Roles::ADMIN), $clinicId), 200);
    }
}
