<?php

namespace App\Modulos\Citas\Dominio\Contratos;

use App\Modulos\Citas\Dominio\Entidades\Cita;

/** Contrato de persistencia para citas. */
interface RepositorioCitas
{
    public function buscarPorId(string $id): ?object;

    public function buscarPorIdConSlot(string $id): ?object;

    public function bloquearPorId(string $id): ?object;

    /** @param array<string, mixed> $fila */
    public function insertar(array $fila): void;

    /** @param array<string, mixed> $cambios */
    public function actualizar(string $id, array $cambios): void;

    /**
     * @param array<string, mixed> $filtros
     * @return array{items: array<int, object>, total: int}
     */
    public function listar(array $filtros, int $pagina, int $limite): array;

    /** @return array<int, object> */
    public function listarPorPaciente(string $patientId): array;

    public function contarActivasEnSlot(string $slotId): int;

    public function tieneCitaActivaEnFecha(string $patientId, string $fecha, ?string $excluirCitaId = null): bool;
}
