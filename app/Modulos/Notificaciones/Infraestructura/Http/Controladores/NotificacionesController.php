<?php

namespace App\Modulos\Notificaciones\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Notificaciones\Aplicacion\Servicios\NotificacionesService;
use App\Modulos\Notificaciones\Infraestructura\Http\Peticiones\ActualizarPreferenciasRequest;
use App\Modulos\Notificaciones\Infraestructura\Http\Peticiones\ListarNotificacionesRequest;
use App\Modulos\Notificaciones\Infraestructura\Http\Peticiones\ListarOutboxRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de notificaciones (outbox y preferencias). */
class NotificacionesController extends Controller
{
    public function __construct(
        private readonly NotificacionesService $service,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    public function mine(ListarNotificacionesRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->listarMias($this->usuario($request), $request->validated()),
            200,
        );
    }

    public function preferences(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);

        return response()->json(
            $this->service->obtenerOCrearPreferencias($usuario->userId),
            200,
        );
    }

    public function updatePreferences(ActualizarPreferenciasRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);

        return response()->json(
            $this->service->actualizarPreferencias($usuario->userId, $request->validated()),
            200,
        );
    }

    public function outbox(ListarOutboxRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        return response()->json(
            $this->service->listarOutbox($request->validated(), $clinicId),
            200,
        );
    }

    public function retryFailed(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        $resultado = $this->service->reintentarFallidos(100, $clinicId);

        $this->auditoria->registrar(
            EventoAuditoria::NOTIFICATION_RETRIED,
            $usuario->userId,
            null,
            $clinicId,
            ['scope' => 'failed', 'retried' => $resultado['retried']],
        );

        return response()->json($resultado, 200);
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));

        $entrada = $this->service->reintentarOutbox($id, $clinicId);

        $this->auditoria->registrar(
            EventoAuditoria::NOTIFICATION_RETRIED,
            $usuario->userId,
            null,
            $clinicId,
            ['outboxId' => $id, 'template' => $entrada['template']],
        );

        return response()->json($entrada, 200);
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
