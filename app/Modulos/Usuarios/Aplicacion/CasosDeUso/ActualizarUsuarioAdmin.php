<?php

namespace App\Modulos\Usuarios\Aplicacion\CasosDeUso;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Infraestructura\Seguridad\HashSeguro;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;

/**
 * Actualiza email, roles, clínica o estado de un usuario.
 * Pasar a un estado distinto de ACTIVE incrementa tokenVersion y revoca
 * todos los refresh tokens del usuario.
 */
class ActualizarUsuarioAdmin
{
    public function __construct(
        private readonly RepositorioUsuarios $repositorio,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $id, array $datos, ?string $actorUserId = null): array
    {
        $usuario = $this->repositorio->buscarPorId($id);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada("User {$id} not found");
        }

        $cambiado = false;

        if (! empty($datos['email'])) {
            $correoNormalizado = HashSeguro::normalizarCorreo($datos['email']);
            if ($correoNormalizado !== $usuario->email) {
                $existente = $this->repositorio->buscarPorEmail($correoNormalizado);
                if ($existente && $existente->id !== $id) {
                    throw new ExcepcionConflicto("Email '{$datos['email']}' already registered");
                }
                $usuario->email = $correoNormalizado;
                $cambiado = true;
            }
        }

        if (array_key_exists('roles', $datos) && is_array($datos['roles'])) {
            $roles = Roles::normalizar(null, $datos['roles']);
            $usuario->roles = $roles;
            $usuario->role = Roles::rolPrimarioDesdeNormalizados($roles);
            $cambiado = true;
        } elseif (! empty($datos['role'])) {
            $roles = Roles::normalizar($datos['role']);
            $usuario->roles = $roles;
            $usuario->role = Roles::rolPrimarioDesdeNormalizados($roles);
            $cambiado = true;
        }

        if (array_key_exists('clinicId', $datos) && $datos['clinicId'] !== $usuario->clinicId) {
            $usuario->clinicId = $datos['clinicId'];
            $cambiado = true;
        }

        if (! empty($datos['status']) && $datos['status'] !== $usuario->status->value) {
            $nuevoEstado = EstadoUsuario::tryFrom($datos['status']);
            if ($nuevoEstado) {
                $usuario->status = $nuevoEstado;
                $cambiado = true;
                if ($nuevoEstado !== EstadoUsuario::ACTIVO) {
                    $usuario->tokenVersion = ($usuario->tokenVersion ?? 0) + 1;
                    $this->repositorio->revocarTokensRefresco($id);
                }
            }
        }

        if ($cambiado) {
            $this->repositorio->actualizar($usuario);

            $this->auditoria->registrar(
                EventoAuditoria::USER_UPDATED,
                $actorUserId,
                $id,
                null,
                [
                    'fields' => array_keys($datos),
                    'status' => $usuario->status->value,
                    'roles' => $usuario->roles,
                ],
            );
        }

        $actualizado = $this->repositorio->buscarAdminPorId($id);
        if (! $actualizado) {
            throw new ExcepcionNoEncontrada("User {$id} not found");
        }

        return $actualizado;
    }
}
