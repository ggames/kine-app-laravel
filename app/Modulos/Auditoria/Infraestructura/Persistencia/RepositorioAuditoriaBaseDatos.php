<?php

namespace App\Modulos\Auditoria\Infraestructura\Persistencia;

use App\Compartido\Infraestructura\Persistencia\FormatoFecha;
use App\Modulos\Auditoria\Dominio\Contratos\RepositorioAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adaptador de persistencia de auditoría sobre PostgreSQL/SQLite. */
class RepositorioAuditoriaBaseDatos implements RepositorioAuditoria
{
    public function insertar(array $registro): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'eventType' => $registro['eventType'],
            'actorUserId' => $registro['actorUserId'] ?? null,
            'targetUserId' => $registro['targetUserId'] ?? null,
            'clinicId' => $registro['clinicId'] ?? null,
            'ip' => $registro['ip'] ?? null,
            'userAgent' => $registro['userAgent'] ?? null,
            'requestId' => $registro['requestId'] ?? null,
            'metadata' => json_encode(
                $registro['metadata'] ?? [],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ),
            'createdAt' => now(),
        ]);
    }

    public function obtenerClinicaDeUsuario(string $userId): ?string
    {
        $fila = DB::table('users')->where('id', $userId)->first(['clinicId']);

        return $fila?->clinicId;
    }

    public function listar(array $filtros, int $pagina, int $limite): array
    {
        $consulta = $this->consultaFiltrada($filtros);
        $total = (clone $consulta)->count();

        $filas = $consulta
            ->orderByDesc('audit_logs.createdAt')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        $datos = $this->mapearFilas($filas);

        return ['data' => $datos, 'total' => $total];
    }

    public function exportar(array $filtros, int $limite): array
    {
        $filas = $this->consultaFiltrada($filtros)
            ->orderByDesc('audit_logs.createdAt')
            ->limit($limite)
            ->get();

        return $this->mapearFilas($filas);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function consultaFiltrada(array $filtros)
    {
        $consulta = DB::table('audit_logs');

        if (! empty($filtros['clinicId'])) {
            $consulta->where('audit_logs.clinicId', $filtros['clinicId']);
        }
        if (! empty($filtros['eventType'])) {
            $consulta->where('audit_logs.eventType', $filtros['eventType']);
        }
        if (! empty($filtros['actorUserId'])) {
            $consulta->where('audit_logs.actorUserId', $filtros['actorUserId']);
        }
        if (! empty($filtros['targetUserId'])) {
            $consulta->where('audit_logs.targetUserId', $filtros['targetUserId']);
        }
        if (! empty($filtros['from'])) {
            $consulta->where('audit_logs.createdAt', '>=', $filtros['from']);
        }
        if (! empty($filtros['to'])) {
            $consulta->where('audit_logs.createdAt', '<=', $filtros['to']);
        }
        if (! empty($filtros['search'])) {
            $consulta->where('audit_logs.eventType', 'like', '%'.$filtros['search'].'%');
        }

        return $consulta;
    }

    /**
     * @param  iterable<int, object>  $filas
     * @return array<int, array<string, mixed>>
     */
    private function mapearFilas(iterable $filas): array
    {
        $filas = collect($filas);
        $actorIds = $filas
            ->pluck('actorUserId')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $actores = [];
        if ($actorIds !== []) {
            $usuarios = DB::table('users')
                ->leftJoin('persons', 'persons.userId', '=', 'users.id')
                ->whereIn('users.id', $actorIds)
                ->get(['users.id', 'users.email', 'users.role', 'persons.firstName', 'persons.lastName']);

            foreach ($usuarios as $usuario) {
                $nombreCompleto = trim(($usuario->firstName ?? '').' '.($usuario->lastName ?? ''));
                $actores[$usuario->id] = [
                    'id' => $usuario->id,
                    'email' => $usuario->email,
                    'role' => $usuario->role,
                    'nombreCompleto' => $nombreCompleto !== '' ? $nombreCompleto : $usuario->email,
                ];
            }
        }

        return $filas->map(function (object $fila) use ($actores): array {
            $metadata = is_string($fila->metadata)
                ? (json_decode($fila->metadata, true) ?: [])
                : ($fila->metadata ?? []);

            return [
                'id' => $fila->id,
                'eventType' => $fila->eventType,
                'actorUserId' => $fila->actorUserId,
                'targetUserId' => $fila->targetUserId,
                'clinicId' => $fila->clinicId,
                'ip' => $fila->ip,
                'userAgent' => $fila->userAgent,
                'requestId' => $fila->requestId,
                'metadata' => $metadata,
                'createdAt' => FormatoFecha::iso($fila->createdAt),
                'actorUser' => $fila->actorUserId ? ($actores[$fila->actorUserId] ?? null) : null,
            ];
        })->all();
    }
}
