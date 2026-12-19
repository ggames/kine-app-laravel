<?php

namespace App\Modulos\Autenticacion\Infraestructura\Persistencia;

use App\Compartido\Infraestructura\Persistencia\FormatoFecha;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioTokensRefresco;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adaptador de refresh tokens sobre PostgreSQL/SQLite. */
class RepositorioTokensRefrescoBaseDatos implements RepositorioTokensRefresco
{
    public function transaccion(Closure $operacion): mixed
    {
        return DB::transaction($operacion);
    }

    public function buscarPorHashBloqueado(string $hash): ?array
    {
        $fila = DB::table('refresh_tokens')
            ->where('tokenHash', $hash)
            ->lockForUpdate()
            ->first();

        return $fila ? $this->mapearFila($fila) : null;
    }

    public function buscarPorHash(string $hash): ?array
    {
        $fila = DB::table('refresh_tokens')->where('tokenHash', $hash)->first();

        return $fila ? $this->mapearFila($fila) : null;
    }

    public function insertar(array $datos): string
    {
        $id = (string) ($datos['id'] ?? Str::uuid());

        DB::table('refresh_tokens')->insert([
            'id' => $id,
            'userId' => $datos['userId'],
            'tokenHash' => $datos['tokenHash'],
            'familyId' => $datos['familyId'],
            'expiresAt' => $datos['expiresAt'],
            'revokedAt' => null,
            'replacedByTokenId' => null,
            'userAgent' => isset($datos['userAgent'])
                ? mb_substr((string) $datos['userAgent'], 0, 512)
                : null,
            'ip' => isset($datos['ip'])
                ? mb_substr((string) $datos['ip'], 0, 64)
                : null,
            'createdAt' => $datos['createdAt'] ?? now(),
        ]);

        return $id;
    }

    public function marcarRevocado(string $id, string $reemplazadoPorId): void
    {
        DB::table('refresh_tokens')
            ->where('id', $id)
            ->update([
                'revokedAt' => now(),
                'replacedByTokenId' => $reemplazadoPorId,
            ]);
    }

    public function revocarPorHash(string $hash): void
    {
        DB::table('refresh_tokens')
            ->where('tokenHash', $hash)
            ->whereNull('revokedAt')
            ->update(['revokedAt' => now()]);
    }

    public function revocarTodosPorUsuario(string $userId): int
    {
        return DB::table('refresh_tokens')
            ->where('userId', $userId)
            ->whereNull('revokedAt')
            ->update(['revokedAt' => now()]);
    }

    public function revocarFamilia(string $familyId): int
    {
        return DB::table('refresh_tokens')
            ->where('familyId', $familyId)
            ->whereNull('revokedAt')
            ->update(['revokedAt' => now()]);
    }

    public function eliminarExpirados(DateTimeImmutable $ahora): int
    {
        return DB::table('refresh_tokens')
            ->where('expiresAt', '<', $ahora)
            ->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapearFila(object $fila): array
    {
        return [
            'id' => $fila->id,
            'userId' => $fila->userId,
            'tokenHash' => $fila->tokenHash,
            'familyId' => $fila->familyId,
            'expiresAt' => new DateTimeImmutable((string) $fila->expiresAt),
            'revokedAt' => $fila->revokedAt
                ? new DateTimeImmutable((string) $fila->revokedAt)
                : null,
            'replacedByTokenId' => $fila->replacedByTokenId,
            'userAgent' => $fila->userAgent,
            'ip' => $fila->ip,
            'createdAt' => $fila->createdAt
                ? new DateTimeImmutable((string) $fila->createdAt)
                : null,
        ];
    }
}
