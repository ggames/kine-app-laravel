<?php

namespace App\Modulos\Reportes\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Reportes\Aplicacion\Servicios\ReportesService;
use App\Modulos\Reportes\Infraestructura\Http\Peticiones\ReporteRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de reportes (ADMIN, CLINIC_ADMIN, STAFF). */
class ReportesController extends Controller
{
    public function __construct(
        private readonly ReportesService $service,
    ) {
    }

    public function absenteeismAbandonment(ReporteRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->obtenerAusentismoYAbandono($request->validated(), $clinicId),
            200,
        );
    }

    public function agendaOccupancy(ReporteRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->obtenerOcupacionAgenda($request->validated(), $clinicId),
            200,
        );
    }

    public function treatmentStatusSummary(ReporteRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->obtenerResumenTratamientos($request->validated(), $clinicId),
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
