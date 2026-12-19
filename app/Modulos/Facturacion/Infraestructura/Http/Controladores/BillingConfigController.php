<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Controladores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Facturacion\Aplicacion\Servicios\BillingConfigService;
use App\Modulos\Facturacion\Infraestructura\Http\Peticiones\ActualizarBillingConfigRequest;
use App\Modulos\Facturacion\Infraestructura\Http\Peticiones\BillingConfigRequest;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador de configuración de facturación. */
class BillingConfigController extends Controller
{
    public function __construct(
        private readonly BillingConfigService $service,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = $this->resolverClinica($usuario, $request, null);

        return response()->json($this->service->obtenerOCrear($clinicId, $usuario), 200);
    }

    public function store(BillingConfigRequest $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $datos = $request->validated();
        $clinicId = $this->resolverClinica($usuario, $request, $datos['clinicId'] ?? null);
        $datos['clinicId'] = $clinicId;

        return response()->json($this->service->crear($datos, $usuario), 201);
    }

    public function update(ActualizarBillingConfigRequest $request, string $clinicId): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = $this->resolverClinica($usuario, $request, $clinicId);

        return response()->json($this->service->actualizar($clinicId, $request->validated(), $usuario), 200);
    }

    public function showByClinic(Request $request, string $clinicId): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = $this->resolverClinica($usuario, $request, $clinicId);

        return response()->json($this->service->obtenerPorClinica($clinicId, $usuario), 200);
    }

    public function destroy(Request $request, string $clinicId): JsonResponse
    {
        $usuario = $this->usuario($request);
        $clinicId = $this->resolverClinica($usuario, $request, $clinicId);
        $this->service->eliminar($clinicId, $usuario);

        return response()->json(null, 204);
    }

    private function resolverClinica(UsuarioAutenticado $usuario, Request $request, ?string $clinicId): string
    {
        $scope = AlcanceClinica::resolver($usuario, $request->header('X-Clinic-Id'));
        $resuelta = $scope ?? $clinicId ?? $usuario->clinicId;
        if (! is_string($resuelta) || $resuelta === '') {
            throw new ExcepcionReglaDeNegocio('Se requiere clinicId');
        }

        // Si vino clinicId explícita distinta al scope no-admin, AlcanceClinica ya habría fallado;
        // para admin con scope explícito, forzamos el scope.
        if ($scope !== null && $clinicId !== null && $scope !== $clinicId && ! \App\Modulos\Usuarios\Dominio\Valores\Roles::tieneAlguno($usuario, \App\Modulos\Usuarios\Dominio\Valores\Roles::ADMIN)) {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }

        // Admin: si hay scope/header usarlo; si no, usar path/body.
        if (\App\Modulos\Usuarios\Dominio\Valores\Roles::tieneAlguno($usuario, \App\Modulos\Usuarios\Dominio\Valores\Roles::ADMIN)) {
            return $scope ?? $clinicId ?? $usuario->clinicId ?? throw new ExcepcionReglaDeNegocio('Se requiere clinicId');
        }

        return $scope ?? $usuario->clinicId ?? throw new ExcepcionReglaDeNegocio('Se requiere clinicId');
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
