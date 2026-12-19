<?php

namespace App\Modulos\Profesionales\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Profesionales\Aplicacion\Servicios\ProfesionalesService;
use App\Modulos\Profesionales\Infraestructura\Http\Peticiones\ActualizarProfesionalRequest;
use App\Modulos\Profesionales\Infraestructura\Http\Peticiones\CrearProfesionalRequest;
use App\Modulos\Profesionales\Infraestructura\Http\Peticiones\ListarProfesionalesRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de profesionales (equivalente a ProfessionalsController de NestJS). */
class ProfesionalesController extends Controller
{
    public function __construct(
        private readonly ProfesionalesService $service,
    ) {
    }

    public function index(ListarProfesionalesRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->listarPublico(
                $request->validated(),
                $this->incluirInactivos($request),
            ),
            200,
        );
    }

    public function adminIndex(ListarProfesionalesRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listarAdmin(
                $request->validated(),
                $clinicId,
                $usuario,
                $this->incluirInactivos($request),
            ),
            200,
        );
    }

    public function adminShow(ListarProfesionalesRequest $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->obtenerAdmin($id, $clinicId, $usuario),
            200,
        );
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->service->obtenerPublico($id), 200);
    }

    public function store(CrearProfesionalRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->crear($request->validated(), $clinicId, $usuario),
            201,
        );
    }

    public function actualizar(ActualizarProfesionalRequest $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->actualizar($id, $request->validated(), $clinicId, $usuario),
            200,
        );
    }

    public function desactivar(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->desactivar($id, $clinicId, $usuario),
            200,
        );
    }

    public function reactivar(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->reactivar($id, $clinicId, $usuario),
            200,
        );
    }

    private function incluirInactivos(Request $request): bool
    {
        $valor = $request->query('includeInactive');

        return $valor === true
            || (is_string($valor) && in_array(strtolower($valor), ['true', '1'], true));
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
