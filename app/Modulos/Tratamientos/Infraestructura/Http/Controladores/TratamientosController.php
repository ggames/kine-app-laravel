<?php

namespace App\Modulos\Tratamientos\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Tratamientos\Aplicacion\Servicios\TratamientosService;
use App\Modulos\Tratamientos\Infraestructura\Http\Peticiones\ListarTratamientosRequest;
use App\Modulos\Tratamientos\Infraestructura\Http\Peticiones\TratamientoRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de tratamientos (equivalente a TreatmentsController de NestJS). */
class TratamientosController extends Controller
{
    public function __construct(
        private readonly TratamientosService $service,
    ) {
    }

    public function index(ListarTratamientosRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listar($request->validated(), $usuario, $clinicId),
            200,
        );
    }

    public function mine(ListarTratamientosRequest $request): JsonResponse
    {
        return $this->index($request);
    }

    public function store(TratamientoRequest $request): JsonResponse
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

    public function sessions(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->sesiones($id, $this->usuario($request)),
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
