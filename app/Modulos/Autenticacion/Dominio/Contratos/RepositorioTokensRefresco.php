<?php

namespace App\Modulos\Autenticacion\Dominio\Contratos;

use Closure;
use DateTimeImmutable;

/** Puerto de persistencia de refresh tokens. */
interface RepositorioTokensRefresco
{
    public function transaccion(Closure $operacion): mixed;

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorHashBloqueado(string $hash): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorHash(string $hash): ?array;

    /**
     * @param  array<string, mixed>  $datos
     */
    public function insertar(array $datos): string;

    public function marcarRevocado(string $id, string $reemplazadoPorId): void;

    public function revocarPorHash(string $hash): void;

    public function revocarTodosPorUsuario(string $userId): int;

    public function revocarFamilia(string $familyId): int;

    public function eliminarExpirados(DateTimeImmutable $ahora): int;
}
