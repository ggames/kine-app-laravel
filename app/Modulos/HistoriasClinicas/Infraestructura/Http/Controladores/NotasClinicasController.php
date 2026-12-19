<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\HistoriasClinicas\Aplicacion\Servicios\NotasClinicasService;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\ActualizarNotaClinicaRequest;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\CrearNotaClinicaRequest;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\ListarNotasClinicasRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de notas clínicas (equivalente a ClinicalNotesController). */
class NotasClinicasController extends Controller
{
    public function __construct(
        private readonly NotasClinicasService $service,
    ) {
    }

    public function index(ListarNotasClinicasRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listar($request->validated(), $usuario, $clinicId),
            200,
        );
    }

    public function mine(ListarNotasClinicasRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listar([], $usuario, $clinicId),
            200,
        );
    }

    public function store(CrearNotaClinicaRequest $request): JsonResponse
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

    public function update(ActualizarNotaClinicaRequest $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->actualizar($id, $request->validated(), $this->usuario($request)),
            200,
        );
    }

    public function sign(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->firmar($id, $this->usuario($request)),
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
