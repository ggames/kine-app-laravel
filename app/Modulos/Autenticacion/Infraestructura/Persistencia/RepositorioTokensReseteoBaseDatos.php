<?php

namespace App\Modulos\Autenticacion\Infraestructura\Persistencia;

use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioTokensReseteo;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adaptador de tokens de restablecimiento de contraseña. */
class RepositorioTokensReseteoBaseDatos implements RepositorioTokensReseteo
{
    public function insertar(array $datos): void
    {
        DB::table('password_reset_tokens')->insert([
            'id' => (string) ($datos['id'] ?? Str::uuid()),
            'userId' => $datos['userId'],
            'tokenHash' => $datos['tokenHash'],
            'expiresAt' => $datos['expiresAt'],
            'used' => false,
            'createdAt' => $datos['createdAt'] ?? now(),
        ]);
    }

    public function marcarUsadosPorUsuario(string $userId): void
    {
        DB::table('password_reset_tokens')
            ->where('userId', $userId)
            ->where('used', false)
            ->update(['used' => true]);
    }

    public function reclamar(string $tokenHash, DateTimeImmutable $ahora): ?string
    {
        $fila = DB::table('password_reset_tokens')
            ->where('tokenHash', $tokenHash)
            ->where('used', false)
            ->where('expiresAt', '>', $ahora)
            ->first();

        if (! $fila) {
            return null;
        }

        $afectadas = DB::table('password_reset_tokens')
            ->where('id', $fila->id)
            ->where('used', false)
            ->update(['used' => true]);

        if ($afectadas === 0) {
            return null;
        }

        return (string) $fila->userId;
    }
}
