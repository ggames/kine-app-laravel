<?php

namespace App\Modulos\Autenticacion\Infraestructura\Http;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Http\UsuarioActual;
use App\Compartido\Infraestructura\Seguridad\ServicioCookieRefresco;
use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioAutenticacion;
use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioGestionContrasena;
use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioPerfil;
use App\Modulos\Autenticacion\Aplicacion\Servicios\ServicioRegistro;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\ActivarCuentaRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\ActualizarPerfilRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\CambiarContrasenaRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\CerrarSesionRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\LoginRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\OlvidarContrasenaRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\RefrescarTokenRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\RegistrarPacienteRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\RegistrarProfesionalRequest;
use App\Modulos\Autenticacion\Infraestructura\Http\Peticiones\RestablecerContrasenaRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/** Controlador de autenticación, perfil y gestión de contraseña. */
class ControladorAutenticacion extends Controller
{
    public function __construct(
        private readonly ServicioAutenticacion $autenticacion,
        private readonly ServicioRegistro $registro,
        private readonly ServicioGestionContrasena $contrasenas,
        private readonly ServicioPerfil $perfil,
        private readonly ServicioCookieRefresco $cookies,
    ) {
    }

    public function login(LoginRequest $peticion): JsonResponse
    {
        $resultado = $this->autenticacion->iniciarSesion($peticion->validated());

        return $this->responderConRefresco($resultado['respuesta'], $resultado['refresh_token']);
    }

    public function registrarPaciente(RegistrarPacienteRequest $peticion): JsonResponse
    {
        $resultado = $this->registro->registrarPaciente($peticion->validated());

        return $this->responderConRefresco($resultado['respuesta'], $resultado['refresh_token'], 201);
    }

    public function registrar(RegistrarPacienteRequest $peticion): JsonResponse
    {
        return $this->registrarPaciente($peticion);
    }

    public function registrarProfesional(RegistrarProfesionalRequest $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);
        $resultado = $this->registro->registrarProfesional(
            $peticion->validated(),
            $usuario?->userId,
        );

        return response()->json($resultado, 201);
    }

    public function activarCuenta(ActivarCuentaRequest $peticion): JsonResponse
    {
        $resultado = $this->registro->activarCuenta($peticion->validated());

        return $this->responderConRefresco($resultado['respuesta'], $resultado['refresh_token']);
    }

    public function refrescar(RefrescarTokenRequest $peticion): JsonResponse
    {
        $token = $peticion->input('refresh_token');
        if (! is_string($token) || $token === '') {
            $cookie = $peticion->cookie($this->cookies->nombreCookie());
            $token = is_string($cookie) ? $cookie : '';
        }

        if ($token === '') {
            throw new ExcepcionNoAutorizada('Refresh token inválido');
        }

        $resultado = $this->autenticacion->refrescar($token);

        return $this->responderConRefresco($resultado['respuesta'], $resultado['refresh_token']);
    }

    public function refrescarAlias(RefrescarTokenRequest $peticion): JsonResponse
    {
        return $this->refrescar($peticion);
    }

    public function logout(CerrarSesionRequest $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);
        $token = $peticion->attributes->get('token_acceso');
        if (! is_string($token) || $token === '') {
            $encabezado = (string) $peticion->header('Authorization', '');
            $partes = explode(' ', $encabezado);
            $token = isset($partes[1]) ? trim($partes[1]) : '';
        }

        $refreshToken = $peticion->validated()['refresh_token'] ?? null;
        if (! is_string($refreshToken) || $refreshToken === '') {
            $cookie = $peticion->cookie($this->cookies->nombreCookie());
            $refreshToken = is_string($cookie) ? $cookie : null;
        }

        if ($token !== '') {
            $this->autenticacion->cerrarSesion(
                $token,
                $refreshToken,
                $usuario?->userId,
            );
        }

        return response()
            ->json(['message' => 'Logged out successfully.'])
            ->withCookie($this->cookies->olvidarCookie());
    }

    public function logoutAll(Request $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);
        if (! $usuario) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        $respuesta = $this->autenticacion->cerrarTodasLasSesiones($usuario->userId);

        return response()
            ->json($respuesta)
            ->withCookie($this->cookies->olvidarCookie());
    }

    public function obtenerPerfil(Request $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);
        if (! $usuario) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        return response()->json($this->perfil->obtener($usuario->userId));
    }

    public function actualizarPerfil(ActualizarPerfilRequest $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);
        if (! $usuario) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        return response()->json(
            $this->perfil->actualizar($usuario->userId, $peticion->validated()),
        );
    }

    public function cambiarContrasena(CambiarContrasenaRequest $peticion): JsonResponse
    {
        $usuario = UsuarioActual::obtener($peticion);
        if (! $usuario) {
            throw new ExcepcionNoAutorizada('Unauthorized');
        }

        return response()->json(
            $this->contrasenas->cambiarContrasena($usuario->userId, $peticion->validated()),
        );
    }

    public function olvidarContrasena(OlvidarContrasenaRequest $peticion): Response
    {
        $this->contrasenas->solicitarRestablecimiento(
            (string) $peticion->validated()['email'],
        );

        return response('', 200);
    }

    public function restablecerContrasena(RestablecerContrasenaRequest $peticion): Response
    {
        $datos = $peticion->validated();
        $this->contrasenas->restablecerContrasena(
            (string) $datos['token'],
            (string) $datos['password'],
        );

        return response('', 200);
    }

    /**
     * @param  array<string, mixed>  $respuesta
     */
    private function responderConRefresco(
        array $respuesta,
        string $refreshToken,
        int $estado = 200,
    ): JsonResponse {
        if (config('kinesiology.refresh.exponer_en_respuesta')) {
            $respuesta['refresh_token'] = $refreshToken;
        }

        return response()
            ->json($respuesta, $estado)
            ->withCookie($this->cookies->crearCookie($refreshToken));
    }
}
