<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\HistoriasClinicas\Aplicacion\Servicios\AdjuntosService;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\CrearAdjuntoRequest;
use App\Modulos\HistoriasClinicas\Infraestructura\Http\Peticiones\SubirAdjuntoMultipartRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de adjuntos clínicos (equivalente a AttachmentsController de NestJS). */
class AdjuntosController extends Controller
{
    public function __construct(
        private readonly AdjuntosService $service,
    ) {
    }

    public function store(CrearAdjuntoRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->crear($request->validated(), $this->usuario($request)),
            201,
        );
    }

    public function storeMultipart(SubirAdjuntoMultipartRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->crearDesdeSubida(
                $request->validated(),
                $request->file('file'),
                $this->usuario($request),
            ),
            201,
        );
    }

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'patientId' => ['required', 'uuid'],
        ]);

        return response()->json(
            $this->service->listar((string) $datos['patientId'], $this->usuario($request)),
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

    public function download(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->descargar($id, $this->usuario($request)),
            200,
        );
    }

    public function archive(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->archivar($id, $this->usuario($request)),
            200,
        );
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->restaurar($id, $this->usuario($request)),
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
