<?php

namespace App\Modulos\Usuarios\Infraestructura\Persistencia;

use App\Compartido\Infraestructura\Persistencia\FormatoFecha;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Entidades\Usuario;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use Illuminate\Support\Facades\DB;

/** Adaptador de persistencia de usuarios sobre PostgreSQL/SQLite. */
class RepositorioUsuariosBaseDatos implements RepositorioUsuarios
{
    public function buscarPorId(string $id): ?Usuario
    {
        $fila = DB::table('users')->where('id', $id)->first();

        return $fila ? $this->mapearUsuario($fila) : null;
    }

    public function buscarPorEmail(string $email): ?Usuario
    {
        $fila = DB::table('users')->where('email', $email)->first();

        return $fila ? $this->mapearUsuario($fila) : null;
    }

    public function buscarPorHashActivacion(string $hash): ?Usuario
    {
        $fila = DB::table('users')->where('activationTokenHash', $hash)->first();

        return $fila ? $this->mapearUsuario($fila) : null;
    }

    public function insertar(Usuario $usuario): void
    {
        DB::table('users')->insert([
            'id' => $usuario->id,
            'email' => $usuario->email,
            'passwordHash' => $usuario->passwordHash,
            'role' => $usuario->role,
            'roles' => $this->serializarRoles($usuario->roles),
            'status' => $usuario->status->value,
            'activationTokenHash' => $usuario->activationTokenHash,
            'activationTokenExpiresAt' => $usuario->activationTokenExpiresAt,
            'tokenVersion' => $usuario->tokenVersion,
            'clinicId' => $usuario->clinicId,
            'createdAt' => $usuario->createdAt ?? now(),
        ]);
    }

    public function actualizar(Usuario $usuario): void
    {
        DB::table('users')->where('id', $usuario->id)->update([
            'email' => $usuario->email,
            'passwordHash' => $usuario->passwordHash,
            'role' => $usuario->role,
            'roles' => $this->serializarRoles($usuario->roles),
            'status' => $usuario->status->value,
            'activationTokenHash' => $usuario->activationTokenHash,
            'activationTokenExpiresAt' => $usuario->activationTokenExpiresAt,
            'tokenVersion' => $usuario->tokenVersion,
            'clinicId' => $usuario->clinicId,
        ]);
    }

    public function listarAdmin(
        int $pagina,
        int $limite,
        ?string $estado,
        ?string $rol,
        ?string $busqueda,
    ): array {
        $consulta = $this->consultaAdmin();

        if ($estado) {
            $consulta->where('users.status', $estado);
        }
        if ($rol) {
            $consulta->where(function ($q) use ($rol): void {
                $q->where('users.role', $rol)
                    ->orWhere('users.roles', 'like', '%'.$rol.'%');
            });
        }
        if ($busqueda) {
            $patron = '%'.$busqueda.'%';
            $consulta->where(function ($q) use ($patron): void {
                $q->where('users.email', 'like', $patron)
                    ->orWhere('persons.firstName', 'like', $patron)
                    ->orWhere('persons.lastName', 'like', $patron)
                    ->orWhere('persons.documentId', 'like', $patron);
            });
        }

        $total = (clone $consulta)->count();

        $filas = $consulta
            ->orderByDesc('users.createdAt')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        return [
            'data' => $filas->map(fn (object $fila): array => $this->mapearAdmin($fila))->all(),
            'total' => $total,
        ];
    }

    public function buscarAdminPorId(string $id): ?array
    {
        $fila = $this->consultaAdmin()->where('users.id', $id)->first();

        return $fila ? $this->mapearAdmin($fila) : null;
    }

    public function revocarTokensRefresco(string $userId): int
    {
        return DB::table('refresh_tokens')
            ->where('userId', $userId)
            ->whereNull('revokedAt')
            ->update(['revokedAt' => now()]);
    }

    private function consultaAdmin()
    {
        return DB::table('users')
            ->leftJoin('persons', 'persons.userId', '=', 'users.id')
            ->select([
                'users.id',
                'users.email',
                'users.role',
                'users.roles',
                'users.status',
                'users.tokenVersion',
                'users.createdAt',
                'users.clinicId',
                'persons.id as personaId',
                'persons.firstName as personaNombre',
                'persons.lastName as personaApellido',
                'persons.documentId as personaDocumento',
                'persons.email as personaEmail',
            ]);
    }

    private function mapearUsuario(object $fila): Usuario
    {
        return new Usuario(
            id: $fila->id,
            email: $fila->email,
            passwordHash: $fila->passwordHash ?? '',
            role: $fila->role,
            roles: $this->deserializarRoles($fila->roles),
            status: EstadoUsuario::tryFrom($fila->status) ?? EstadoUsuario::ACTIVO,
            activationTokenHash: $fila->activationTokenHash,
            activationTokenExpiresAt: $fila->activationTokenExpiresAt
                ? new \DateTimeImmutable((string) $fila->activationTokenExpiresAt)
                : null,
            tokenVersion: (int) ($fila->tokenVersion ?? 0),
            clinicId: $fila->clinicId,
            createdAt: $fila->createdAt ? new \DateTimeImmutable((string) $fila->createdAt) : null,
        );
    }

    private function mapearAdmin(object $fila): array
    {
        $resultado = [
            'id' => $fila->id,
            'email' => $fila->email,
            'role' => $fila->role,
            'roles' => $this->deserializarRoles($fila->roles),
            'status' => $fila->status,
            'tokenVersion' => (int) ($fila->tokenVersion ?? 0),
            'createdAt' => FormatoFecha::iso($fila->createdAt),
            'clinicId' => $fila->clinicId,
        ];

        if ($fila->personaId !== null) {
            $resultado['person'] = [
                'id' => $fila->personaId,
                'firstName' => $fila->personaNombre,
                'lastName' => $fila->personaApellido,
                'documentId' => $fila->personaDocumento,
                'email' => $fila->personaEmail,
            ];
        }

        return $resultado;
    }

    /**
     * TypeORM simple-array: arreglo serializado como texto separado por comas.
     *
     * @param  array<int, string>  $roles
     */
    private function serializarRoles(array $roles): ?string
    {
        return $roles === [] ? null : implode(',', $roles);
    }

    /**
     * @return array<int, string>
     */
    private function deserializarRoles(?string $roles): array
    {
        if ($roles === null || trim($roles) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $roles))));
    }
}
