<?php

namespace App\Modulos\Privacidad\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Privacidad\Aplicacion\Servicios\PrivacidadService;
use App\Modulos\Privacidad\Infraestructura\Http\Peticiones\AnonimizacionRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de privacidad (ADMIN): exportación y anonimización de pacientes. */
class PrivacidadController extends Controller
{
    public function __construct(
        private readonly PrivacidadService $service,
    ) {
    }

    public function export(Request $request, string $patientId): JsonResponse
    {
        return response()->json(
            $this->service->exportarPaciente($patientId, $this->usuario($request)),
            200,
        );
    }

    public function anonymize(AnonimizacionRequest $request, string $patientId): JsonResponse
    {
        return response()->json(
            $this->service->anonimizarPaciente($patientId, $this->usuario($request)),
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
