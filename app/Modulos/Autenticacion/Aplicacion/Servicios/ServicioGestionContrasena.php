<?php

namespace App\Modulos\Autenticacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Compartido\Infraestructura\Correo\ServicioCorreoSaliente;
use App\Compartido\Infraestructura\Seguridad\ServicioContrasena;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioTokensReseteo;
use App\Modulos\Autenticacion\Dominio\PoliticaContrasena;
use App\Modulos\Autenticacion\Dominio\TokenSeguro;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Casos de uso de cambio y restablecimiento de contraseña. */
class ServicioGestionContrasena
{
    public function __construct(
        private readonly RepositorioUsuarios $usuarios,
        private readonly RepositorioTokensReseteo $tokensReseteo,
        private readonly ServicioContrasena $contrasena,
        private readonly ServicioTokensRefresco $tokensRefresco,
        private readonly ServicioCorreoSaliente $correo,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string}
     */
    public function cambiarContrasena(string $usuarioId, array $datos): array
    {
        $usuario = $this->usuarios->buscarPorId($usuarioId);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada('Usuario no encontrado');
        }

        if (! $this->contrasena->verificar(
            (string) $datos['currentPassword'],
            $usuario->passwordHash,
        )) {
            throw new ExcepcionReglaDeNegocio('La contraseña actual es incorrecta');
        }

        if ($this->contrasena->verificar(
            (string) $datos['newPassword'],
            $usuario->passwordHash,
        )) {
            throw new ExcepcionReglaDeNegocio(
                'La nueva contraseña debe ser diferente a la actual',
            );
        }

        PoliticaContrasena::asegurar((string) $datos['newPassword']);
        $usuario->passwordHash = $this->contrasena->hash((string) $datos['newPassword']);
        $usuario->tokenVersion = ($usuario->tokenVersion ?? 0) + 1;
        $this->usuarios->actualizar($usuario);
        $this->tokensRefresco->revocarTodos($usuarioId);

        $this->auditoria->registrar(
            EventoAuditoria::PASSWORD_CHANGED,
            $usuarioId,
            $usuarioId,
        );

        return ['message' => 'Contraseña actualizada exitosamente'];
    }

    public function solicitarRestablecimiento(string $email): void
    {
        $emailNormalizado = strtolower(trim($email));
        $usuario = $this->usuarios->buscarPorEmail($emailNormalizado);

        if (! $usuario || $usuario->status !== EstadoUsuario::ACTIVO) {
            return;
        }

        $token = TokenSeguro::generarHex(32);
        $tokenHash = TokenSeguro::hash($token);
        $ahora = new DateTimeImmutable('now');
        $expira = $ahora->modify('+60 minutes');

        $persona = DB::table('persons')->where('userId', $usuario->id)->first();

        DB::transaction(function () use (
            $usuario,
            $tokenHash,
            $expira,
            $ahora,
            $persona,
            $emailNormalizado,
            $token,
        ): void {
            $this->tokensReseteo->marcarUsadosPorUsuario($usuario->id);
            $this->tokensReseteo->insertar([
                'userId' => $usuario->id,
                'tokenHash' => $tokenHash,
                'expiresAt' => $expira,
                'createdAt' => $ahora,
            ]);
            $this->correo->encolarRestablecimiento(
                $emailNormalizado,
                (string) ($persona->firstName ?? ''),
                $token,
                $usuario->clinicId,
            );
        });

        $this->auditoria->registrar(
            EventoAuditoria::PASSWORD_RESET_REQUEST,
            $usuario->id,
            $usuario->id,
        );
    }

    public function restablecerContrasena(string $token, string $password): void
    {
        PoliticaContrasena::asegurar($password);
        $tokenHash = TokenSeguro::hash($token);
        $passwordHash = $this->contrasena->hash($password);
        $ahora = new DateTimeImmutable('now');

        $usuarioId = DB::transaction(function () use (
            $tokenHash,
            $passwordHash,
            $ahora,
        ): string {
            $propietarioId = $this->tokensReseteo->reclamar($tokenHash, $ahora);
            if (! $propietarioId) {
                throw new ExcepcionReglaDeNegocio('Token inválido o expirado');
            }

            $usuario = $this->usuarios->buscarPorId($propietarioId);
            if (! $usuario) {
                throw new ExcepcionReglaDeNegocio('Token inválido o expirado');
            }

            $usuario->passwordHash = $passwordHash;
            $usuario->tokenVersion = ($usuario->tokenVersion ?? 0) + 1;
            $usuario->activationTokenHash = null;
            $usuario->activationTokenExpiresAt = null;
            $this->usuarios->actualizar($usuario);
            $this->tokensReseteo->marcarUsadosPorUsuario($propietarioId);
            $this->tokensRefresco->revocarTodos($propietarioId);

            return $usuario->id;
        });

        $this->auditoria->registrar(
            EventoAuditoria::PASSWORD_RESET,
            $usuarioId,
            $usuarioId,
        );
    }
}
