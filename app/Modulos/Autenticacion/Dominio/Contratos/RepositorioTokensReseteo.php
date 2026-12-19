<?php

namespace App\Modulos\Autenticacion\Dominio\Contratos;

use DateTimeImmutable;

/** Puerto de persistencia de tokens de restablecimiento de contraseña. */
interface RepositorioTokensReseteo
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function insertar(array $datos): void;

    public function marcarUsadosPorUsuario(string $userId): void;

    /**
     * Reclama atómicamente un token vigente y devuelve el userId asociado.
     */
    public function reclamar(string $tokenHash, DateTimeImmutable $ahora): ?string;
}
