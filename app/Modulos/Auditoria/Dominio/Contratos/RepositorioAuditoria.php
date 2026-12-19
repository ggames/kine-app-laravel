<?php

namespace App\Modulos\Auditoria\Dominio\Contratos;

/** Puerto de salida para la persistencia y consulta de la auditoría. */
interface RepositorioAuditoria
{
    /**
     * @param  array<string, mixed>  $registro
     */
    public function insertar(array $registro): void;

    public function obtenerClinicaDeUsuario(string $userId): ?string;

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, int $pagina, int $limite): array;

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<int, array<string, mixed>>
     */
    public function exportar(array $filtros, int $limite): array;
}
