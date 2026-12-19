<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Facturacion\Aplicacion\Servicios\InvoicesService;
use App\Modulos\Facturacion\Infraestructura\Http\Peticiones\InvoiceRequest;
use App\Modulos\Facturacion\Infraestructura\Http\Peticiones\ListarFacturasRequest;
use App\Modulos\Facturacion\Infraestructura\Http\Peticiones\RecordPaymentRequest;
use App\Modulos\Facturacion\Infraestructura\Http\Peticiones\SetInvoicingStatusRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de facturas. */
class InvoicesController extends Controller
{
    public function __construct(
        private readonly InvoicesService $service,
    ) {
    }

    public function index(ListarFacturasRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listar($request->validated(), $usuario, $clinicId),
            200,
        );
    }

    public function store(InvoiceRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->crear($request->validated(), $usuario, $clinicId),
            201,
        );
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->service->obtener($id, $this->usuario($request)), 200);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return response()->json($this->service->cancelar($id, $this->usuario($request)), 200);
    }

    public function recordPayment(RecordPaymentRequest $request, string $id): JsonResponse
    {
        return response()->json(
            $this->service->registrarPago($id, $request->validated(), $this->usuario($request)),
            200,
        );
    }

    public function pay(RecordPaymentRequest $request, string $id): JsonResponse
    {
        return $this->recordPayment($request, $id);
    }

    public function configStatus(): JsonResponse
    {
        return response()->json(['enabled' => $this->service->estaHabilitado()], 200);
    }

    public function setConfigStatus(SetInvoicingStatusRequest $request): JsonResponse
    {
        $this->usuario($request);

        return response()->json(
            ['enabled' => $this->service->configurarHabilitado((bool) $request->validated('enabled'))],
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
