<?php

namespace App\Modulos\Agenda\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Agenda\Aplicacion\Servicios\ServicioClinicas;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\ActualizarClinicaRequest;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\CrearClinicaRequest;
use App\Modulos\Agenda\Infraestructura\Http\Peticiones\ListarClinicasRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de clínicas (equivalente a ClinicController de NestJS). */
class ClinicasController extends Controller
{
    public function __construct(
        private readonly ServicioClinicas $service,
    ) {
    }

    public function index(ListarClinicasRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->findAll($request->validated(), $clinicId, $usuario),
            200,
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->findOne($id, $clinicId, $usuario),
            200,
        );
    }

    public function store(CrearClinicaRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->create($request->validated()),
            201,
        );
    }

    public function update(ActualizarClinicaRequest $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->update($id, $request->validated()),
            200,
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->remove($id);

        return response()->json(null, 200);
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
