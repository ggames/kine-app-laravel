<?php

namespace App\Modulos\Auditoria\Aplicacion;

use App\Compartido\Infraestructura\Http\ContextoPeticion;
use App\Modulos\Auditoria\Dominio\Contratos\RepositorioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Servicio de aplicación de auditoría: registra eventos y consulta/exporta. */
class ServicioAuditoria
{
    public function __construct(
        private readonly RepositorioAuditoria $repositorio,
        private readonly ContextoPeticion $contexto,
    ) {
    }

    /**
     * Registra un evento sin interrumpir el flujo principal si falla.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function registrar(
        EventoAuditoria|string $evento,
        ?string $actorUserId = null,
        ?string $targetUserId = null,
        ?string $clinicId = null,
        array $metadata = [],
    ): void {
        try {
            $tipo = $evento instanceof EventoAuditoria ? $evento->value : $evento;
            $clinica = $clinicId ?? $this->resolverClinica($actorUserId, $targetUserId);

            $this->repositorio->insertar([
                'eventType' => $tipo,
                'actorUserId' => $actorUserId,
                'targetUserId' => $targetUserId,
                'clinicId' => $clinica,
                'ip' => $this->contexto->ip(),
                'userAgent' => $this->contexto->userAgent(),
                'requestId' => $this->contexto->requestId(),
                'metadata' => $metadata,
            ]);
        } catch (Throwable $error) {
            Log::error('No se pudo registrar evento de auditoría: '.$error->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(array $filtros, ?string $clinicId): array
    {
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 20)));
        $filtros['clinicId'] = $clinicId;

        $resultado = $this->repositorio->listar($filtros, $pagina, $limite);
        $total = $resultado['total'];
        $cantidadPaginas = max(1, (int) ceil($total / $limite));

        return [
            'data' => $resultado['data'],
            'meta' => [
                'page' => $pagina,
                'limit' => $limite,
                'total' => $total,
                'pageCount' => $cantidadPaginas,
                'hasNext' => $pagina < $cantidadPaginas,
                'hasPrevious' => $pagina > 1,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function exportarCsv(array $filtros, ?string $actorUserId, ?string $clinicId): string
    {
        $filtros['clinicId'] = $clinicId;
        $filas = $this->repositorio->exportar($filtros, 10000);

        $encabezado = [
            'id',
            'eventType',
            'actorUserId',
            'actorUserName',
            'actorUserEmail',
            'targetUserId',
            'ip',
            'requestId',
            'metadata',
            'createdAt',
        ];

        $lineas = [implode(',', $encabezado)];
        foreach ($filas as $fila) {
            $actor = $fila['actorUser'] ?? null;
            $nombreActor = $actor && ($actor['nombreCompleto'] ?? '') !== ($actor['email'] ?? '')
                ? (string) $actor['nombreCompleto']
                : '';

            $columnas = [
                (string) $fila['id'],
                (string) $fila['eventType'],
                (string) ($fila['actorUserId'] ?? ''),
                $nombreActor,
                (string) ($actor['email'] ?? ''),
                (string) ($fila['targetUserId'] ?? ''),
                (string) ($fila['ip'] ?? ''),
                (string) ($fila['requestId'] ?? ''),
                json_encode($fila['metadata'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                (string) ($fila['createdAt'] ?? ''),
            ];

            $lineas[] = implode(',', array_map([$this, 'escaparCsv'], $columnas));
        }

        $filtrosRegistro = array_filter(
            $filtros,
            static fn ($valor): bool => $valor !== null && $valor !== '' && ! is_array($valor),
        );

        $this->registrar(
            EventoAuditoria::AUDIT_EXPORTED,
            $actorUserId,
            null,
            $clinicId,
            ['filters' => $filtrosRegistro, 'rowCount' => count($filas)],
        );

        return implode("\n", $lineas);
    }

    private function resolverClinica(?string $actorUserId, ?string $targetUserId): ?string
    {
        $userId = $actorUserId ?? $targetUserId;
        if (! $userId) {
            return null;
        }

        try {
            return $this->repositorio->obtenerClinicaDeUsuario($userId);
        } catch (Throwable) {
            return null;
        }
    }

    private function escaparCsv(string $valor): string
    {
        $seguro = $valor;
        if (preg_match('/^[=+\-@]/', $seguro) === 1) {
            $seguro = "'".$seguro;
        }

        return '"'.str_replace('"', '""', $seguro).'"';
    }
}
