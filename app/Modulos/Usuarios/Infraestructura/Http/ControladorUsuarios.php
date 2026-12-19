<?php

namespace App\Modulos\Usuarios\Infraestructura\Http;

use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Modulos\Usuarios\Aplicacion\CasosDeUso\ActualizarUsuarioAdmin;
use App\Modulos\Usuarios\Aplicacion\CasosDeUso\CrearUsuarioAdmin;
use App\Modulos\Usuarios\Aplicacion\CasosDeUso\ListarUsuariosAdmin;
use App\Modulos\Usuarios\Aplicacion\CasosDeUso\ObtenerUsuarioAdmin;
use App\Modulos\Usuarios\Aplicacion\CasosDeUso\RevocarSesionesUsuario;
use App\Modulos\Usuarios\Infraestructura\Http\Peticiones\ActualizarUsuarioAdminRequest;
use App\Modulos\Usuarios\Infraestructura\Http\Peticiones\CrearUsuarioAdminRequest;
use App\Modulos\Usuarios\Infraestructura\Http\Peticiones\ListarUsuariosRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Controlador administrativo de usuarios (sólo ADMIN). */
class ControladorUsuarios extends Controller
{
    public function __construct(
        private readonly ListarUsuariosAdmin $listar,
        private readonly CrearUsuarioAdmin $crear,
        private readonly ObtenerUsuarioAdmin $obtener,
        private readonly ActualizarUsuarioAdmin $actualizar,
        private readonly RevocarSesionesUsuario $revocarSesiones,
    ) {
    }

    public function index(ListarUsuariosRequest $peticion): JsonResponse
    {
        return response()->json($this->listar->ejecutar($peticion->validated()));
    }

    public function store(CrearUsuarioAdminRequest $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);

        return response()->json(
            $this->crear->ejecutar($peticion->validated(), $usuario?->userId),
            201,
        );
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->obtener->ejecutar($id));
    }

    public function update(ActualizarUsuarioAdminRequest $peticion, string $id): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);

        return response()->json(
            $this->actualizar->ejecutar($id, $peticion->validated(), $usuario?->userId),
        );
    }

    public function revokeSessions(string $id, Request $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);

        return response()->json(
            $this->revocarSesiones->ejecutar($id, $usuario?->userId),
            201,
        );
    }
}
