<?php

namespace App\Modulos\Autenticacion\Infraestructura\Persistencia;

use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioIntentosLogin;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adaptador de intentos de login sobre PostgreSQL/SQLite. */
class RepositorioIntentosLoginBaseDatos implements RepositorioIntentosLogin
{
    public function buscarPorHash(string $emailHash): ?array
    {
        $fila = DB::table('login_attempts')->where('emailHash', $emailHash)->first();
        if (! $fila) {
            return null;
        }

        return [
            'id' => $fila->id,
            'emailHash' => $fila->emailHash,
            'failedAttempts' => (int) $fila->failedAttempts,
            'firstFailedAt' => $fila->firstFailedAt
                ? new DateTimeImmutable((string) $fila->firstFailedAt)
                : null,
            'lockedUntil' => $fila->lockedUntil
                ? new DateTimeImmutable((string) $fila->lockedUntil)
                : null,
            'updatedAt' => $fila->updatedAt
                ? new DateTimeImmutable((string) $fila->updatedAt)
                : null,
        ];
    }

    public function insertar(array $datos): void
    {
        DB::table('login_attempts')->insert([
            'id' => (string) ($datos['id'] ?? Str::uuid()),
            'emailHash' => $datos['emailHash'],
            'failedAttempts' => $datos['failedAttempts'],
            'firstFailedAt' => $datos['firstFailedAt'] ?? null,
            'lockedUntil' => $datos['lockedUntil'] ?? null,
            'updatedAt' => $datos['updatedAt'] ?? now(),
        ]);
    }

    public function actualizar(string $emailHash, array $datos): void
    {
        DB::table('login_attempts')
            ->where('emailHash', $emailHash)
            ->update([
                'failedAttempts' => $datos['failedAttempts'],
                'firstFailedAt' => $datos['firstFailedAt'] ?? null,
                'lockedUntil' => $datos['lockedUntil'] ?? null,
                'updatedAt' => $datos['updatedAt'] ?? now(),
            ]);
    }

    public function eliminarPorHash(string $emailHash): void
    {
        DB::table('login_attempts')->where('emailHash', $emailHash)->delete();
    }

    public function eliminarAnterioresA(DateTimeImmutable $fecha): int
    {
        return DB::table('login_attempts')
            ->where('updatedAt', '<', $fecha)
            ->delete();
    }
}
