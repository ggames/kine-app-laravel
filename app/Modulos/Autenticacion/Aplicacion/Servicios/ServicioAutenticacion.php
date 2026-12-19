<?php

namespace App\Modulos\Autenticacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Infraestructura\Seguridad\HashSeguro;
use App\Compartido\Infraestructura\Seguridad\ServicioContrasena;
use App\Compartido\Infraestructura\Seguridad\ServicioJwt;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioListaNegraTokens;
use App\Modulos\Autenticacion\Dominio\TokenSeguro;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use DateTimeImmutable;

/** Casos de uso de inicio/cierre de sesión y renovación de access tokens. */
class ServicioAutenticacion
{
    public function __construct(
        private readonly RepositorioUsuarios $usuarios,
        private readonly ServicioContrasena $contrasena,
        private readonly ServicioJwt $jwt,
        private readonly ServicioTokensRefresco $tokensRefresco,
        private readonly ServicioIntentosLogin $intentos,
        private readonly RepositorioListaNegraTokens $listaNegra,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{respuesta: array<string, mixed>, refresh_token: string}
     */
    public function iniciarSesion(array $datos): array
    {
        $email = HashSeguro::normalizarCorreo((string) $datos['email']);

        try {
            $this->intentos->asegurarNoBloqueado($email);
        } catch (ExcepcionNoAutorizada $error) {
            $this->auditoria->registrar(
                EventoAuditoria::LOGIN_BLOCKED,
                null,
                null,
                null,
                ['emailHash' => $this->intentos->hashEmailAuditoria($email)],
            );
            throw $error;
        }

        $usuario = $this->usuarios->buscarPorEmail($email);

        if (! $usuario || $usuario->status !== EstadoUsuario::ACTIVO) {
            $this->contrasena->verificarContraFicticio((string) $datos['password']);
            $this->registrarFalloLogin($email);
            throw new ExcepcionNoAutorizada('Credenciales inválidas');
        }

        if (! $this->contrasena->verificar((string) $datos['password'], $usuario->passwordHash)) {
            $this->registrarFalloLogin($email);
            throw new ExcepcionNoAutorizada('Credenciales inválidas');
        }

        $this->intentos->limpiarFallos($email);

        $roles = $usuario->rolesNormalizados();
        $rol = $usuario->rolPrimario();
        $accessToken = $this->jwt->emitirParaUsuario(
            $usuario->id,
            $usuario->email,
            $usuario->clinicId,
            $rol,
            $roles,
            $usuario->tokenVersion,
        );
        $refreshToken = $this->tokensRefresco->emitir($usuario->id);

        $this->auditoria->registrar(
            EventoAuditoria::LOGIN_SUCCESS,
            $usuario->id,
            null,
        );

        return [
            'respuesta' => [
                'access_token' => $accessToken,
                'user' => [
                    'id' => $usuario->id,
                    'email' => $usuario->email,
                    'role' => $rol,
                    'roles' => $roles,
                    'status' => $usuario->status->value,
                ],
            ],
            'refresh_token' => $refreshToken,
        ];
    }

    /**
     * @return array{respuesta: array<string, mixed>, refresh_token: string}
     */
    public function refrescar(string $refreshToken): array
    {
        $rotado = $this->tokensRefresco->rotar($refreshToken);
        $usuario = $rotado['usuario'];

        $accessToken = $this->jwt->emitirParaUsuario(
            $usuario->id,
            $usuario->email,
            $usuario->clinicId,
            $usuario->rolPrimario(),
            $usuario->rolesNormalizados(),
            $usuario->tokenVersion,
        );

        return [
            'respuesta' => ['access_token' => $accessToken],
            'refresh_token' => $rotado['token'],
        ];
    }

    public function cerrarSesion(
        string $tokenAcceso,
        ?string $refreshToken = null,
        ?string $usuarioId = null,
    ): void {
        $carga = $this->jwt->cargaSinValidar($tokenAcceso);
        if ($carga && isset($carga['exp']) && is_numeric($carga['exp'])) {
            $expira = (new DateTimeImmutable())->setTimestamp((int) $carga['exp']);
            $this->listaNegra->agregar(TokenSeguro::hash($tokenAcceso), $expira);
        }

        if ($refreshToken) {
            $this->tokensRefresco->revocar($refreshToken);
        }

        $actor = $usuarioId ?? (isset($carga['sub']) ? (string) $carga['sub'] : null);
        $this->auditoria->registrar(EventoAuditoria::LOGOUT, $actor, null);
    }

    /**
     * @return array{message: string}
     */
    public function cerrarTodasLasSesiones(string $usuarioId): array
    {
        $usuario = $this->usuarios->buscarPorId($usuarioId);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada('Usuario no encontrado');
        }

        $usuario->tokenVersion = ($usuario->tokenVersion ?? 0) + 1;
        $this->usuarios->actualizar($usuario);
        $this->tokensRefresco->revocarTodos($usuarioId);

        $this->auditoria->registrar(
            EventoAuditoria::LOGOUT_ALL,
            $usuarioId,
            $usuarioId,
        );

        return ['message' => 'Todas las sesiones fueron cerradas.'];
    }

    public function tokenRevocado(string $tokenAcceso): bool
    {
        return $this->listaNegra->existe(TokenSeguro::hash($tokenAcceso));
    }

    private function registrarFalloLogin(string $email): void
    {
        $this->intentos->registrarFallo($email);
        $this->auditoria->registrar(
            EventoAuditoria::LOGIN_FAILED,
            null,
            null,
            null,
            ['emailHash' => $this->intentos->hashEmailAuditoria($email)],
        );
    }
}
