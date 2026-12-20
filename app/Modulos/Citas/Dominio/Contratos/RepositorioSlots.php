<?php

namespace App\Modulos\Citas\Dominio\Contratos;

/** Contrato de persistencia para slots de agenda. */
interface RepositorioSlots
{
    public function buscarPorId(string $id): ?object;

    public function bloquearPorId(string $id): ?object;

    /**
     * @param array<int, string> $ids
     * @return iterable<int, object>
     */
    public function bloquearPorIdsOrdenados(array $ids): iterable;

    /** @param array<string, mixed> $cambios */
    public function actualizar(string $id, array $cambios): void;

    /** @return array<int, object> */
    public function listarPorFecha(string $fecha): array;
}
