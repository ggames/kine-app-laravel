<?php

namespace App\Modulos\Usuarios\Aplicacion\CasosDeUso;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;

/** Revoca todas las sesiones activas de un usuario (refresh + access tokens). */
class RevocarSesionesUsuario
{
    public function __construct(
        private readonly RepositorioUsuarios $repositorio,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @return array{revoked: int}
     */
    public function ejecutar(string $id, ?string $actorUserId = null): array
    {
        $usuario = $this->repositorio->buscarPorId($id);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada("User {$id} not found");
        }

        $usuario->tokenVersion = ($usuario->tokenVersion ?? 0) + 1;
        $this->repositorio->actualizar($usuario);
        $revocados = $this->repositorio->revocarTokensRefresco($id);

        $this->auditoria->registrar(
            EventoAuditoria::USER_SESSIONS_REVOKED,
            $actorUserId,
            $id,
            null,
            ['revoked' => $revocados],
        );

        return ['revoked' => $revocados];
    }
}
