<?php

namespace App\Modulos\Autenticacion\Infraestructura\Persistencia;

use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioListaNegraTokens;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Adaptador de lista negra de access tokens sobre token_blacklist. */
class RepositorioListaNegraTokensBaseDatos implements RepositorioListaNegraTokens
{
    public function existe(string $tokenHash): bool
    {
        return DB::table('token_blacklist')->where('token', $tokenHash)->exists();
    }

    public function agregar(string $tokenHash, DateTimeImmutable $expiraEn): void
    {
        DB::table('token_blacklist')->updateOrInsert(
            ['token' => $tokenHash],
            ['expiresAt' => $expiraEn],
        );
    }

    public function eliminarExpirados(DateTimeImmutable $ahora): int
    {
        return DB::table('token_blacklist')
            ->where('expiresAt', '<', $ahora)
            ->delete();
    }
}
