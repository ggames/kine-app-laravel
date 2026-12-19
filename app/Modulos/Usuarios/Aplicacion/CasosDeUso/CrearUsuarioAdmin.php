<?php

namespace App\Modulos\Usuarios\Aplicacion\CasosDeUso;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Infraestructura\Seguridad\HashSeguro;
use App\Compartido\Infraestructura\Seguridad\ServicioContrasena;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Entidades\Usuario;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Illuminate\Support\Str;

/** Alta administrativa de usuarios con roles y clínica opcional. */
class CrearUsuarioAdmin
{
    public function __construct(
        private readonly RepositorioUsuarios $repositorio,
        private readonly ServicioContrasena $contrasena,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(array $datos, ?string $actorUserId = null): array
    {
        $correoNormalizado = HashSeguro::normalizarCorreo($datos['email']);
        if ($this->repositorio->buscarPorEmail($correoNormalizado)) {
            throw new ExcepcionConflicto("Email '{$datos['email']}' already registered");
        }

        $rolesSolicitados = $datos['roles'] ?? null;
        $roles = is_array($rolesSolicitados) && count($rolesSolicitados) > 0
            ? Roles::normalizar(null, $rolesSolicitados)
            : Roles::normalizar($datos['role'] ?? 'STAFF');

        $ahora = new \DateTimeImmutable();
        $usuario = new Usuario(
            id: (string) Str::uuid(),
            email: $correoNormalizado,
            passwordHash: $this->contrasena->hash((string) $datos['password']),
            role: Roles::rolPrimarioDesdeNormalizados($roles),
            roles: $roles,
            status: EstadoUsuario::ACTIVO,
            tokenVersion: 0,
            clinicId: $datos['clinicId'] ?? null,
            createdAt: $ahora,
        );

        $this->repositorio->insertar($usuario);

        $this->auditoria->registrar(
            EventoAuditoria::USER_UPDATED,
            $actorUserId,
            $usuario->id,
            null,
            ['created' => true, 'roles' => $roles],
        );

        return $this->obtener($usuario->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function obtener(string $id): array
    {
        $usuario = $this->repositorio->buscarAdminPorId($id);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada("User {$id} not found");
        }

        return $usuario;
    }
}
