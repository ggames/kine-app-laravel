<?php

namespace App\Modulos\Autenticacion\Dominio\Contratos;

use DateTimeImmutable;

/** Puerto de persistencia de access tokens revocados (blacklist). */
interface RepositorioListaNegraTokens
{
    public function existe(string $tokenHash): bool;

    public function agregar(string $tokenHash, DateTimeImmutable $expiraEn): void;

    public function eliminarExpirados(DateTimeImmutable $ahora): int;
}
