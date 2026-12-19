<?php

namespace App\Modulos\Autenticacion\Dominio\Contratos;

use DateTimeImmutable;

/** Puerto de persistencia de intentos fallidos de inicio de sesión. */
interface RepositorioIntentosLogin
{
    /**
     * @return array<string, mixed>|null
     */
    public function buscarPorHash(string $emailHash): ?array;

    /**
     * @param  array<string, mixed>  $datos
     */
    public function insertar(array $datos): void;

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(string $emailHash, array $datos): void;

    public function eliminarPorHash(string $emailHash): void;

    public function eliminarAnterioresA(DateTimeImmutable $fecha): int;
}
