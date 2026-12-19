<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\HistoriasClinicas\Aplicacion\Servicios\HistoriasClinicasService;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\ActualizarHistoriaClinicaRequest;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\HistoriaClinicaRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de historias clínicas (equivalente a MedicalHistoriesController). */
class HistoriasClinicasController extends Controller
{
    public function __construct(
        private readonly HistoriasClinicasService $service,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(
            $this->service->listar($this->usuario($request)),
            200,
        );
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(
            $this->service->listar($this->usuario($request)),
            200,
        );
    }

    public function store(HistoriaClinicaRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->crear($request->validated(), $this->usuario($request)),
            201,
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->obtener($id, $this->usuario($request)),
            200,
        );
    }

    public function byPatient(Request $request, string $patientId): JsonResponse
    {
        return response()->json(
            $this->service->obtenerPorPaciente($patientId, $this->usuario($request)),
            200,
        );
    }

    public function update(ActualizarHistoriaClinicaRequest $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->actualizar($id, $request->validated(), $this->usuario($request)),
            200,
        );
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->archivar($id, $this->usuario($request)),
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
