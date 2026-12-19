<?php

namespace App\Modulos\Notificaciones\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Compartido\Infraestructura\Http\AlcanceClinica;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;

/** Servicio de notificaciones (outbox y preferencias) — réplica de MailService + NotificationPreferencesService. */
class NotificacionesService
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function listarMias(UsuarioAutenticado $usuario, array $filtros): array
    {
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 20)));

        $query = DB::table('email_outbox')
            ->whereRaw('LOWER("to") = ?', [mb_strtolower($usuario->email)]);

        return $this->paginarOutbox($query, $pagina, $limite);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerOCrearPreferencias(string $userId): array
    {
        $fila = DB::table('notification_preferences')->where('userId', $userId)->first();
        if (! $fila) {
            $ahora = now();
            DB::table('notification_preferences')->insert([
                'userId' => $userId,
                'emailEnabled' => true,
                'appointmentReminders' => true,
                'appointmentChanges' => true,
                'updatedAt' => $ahora,
            ]);
            $fila = DB::table('notification_preferences')->where('userId', $userId)->first();
        }

        return $this->formatearPreferencias($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizarPreferencias(string $userId, array $datos): array
    {
        $this->obtenerOCrearPreferencias($userId);

        $cambios = [];
        foreach (['emailEnabled', 'appointmentReminders', 'appointmentChanges'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = (bool) $datos[$campo];
            }
        }
        $cambios['updatedAt'] = now();

        DB::table('notification_preferences')->where('userId', $userId)->update($cambios);

        return $this->formatearPreferencias(
            DB::table('notification_preferences')->where('userId', $userId)->first(),
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function listarOutbox(array $filtros, ?string $clinicId): array
    {
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 20)));

        $query = DB::table('email_outbox');

        if ($clinicId !== null && $clinicId !== '') {
            $query->where('clinicId', $clinicId);
        }
        if (! empty($filtros['status'])) {
            $query->where('status', (string) $filtros['status']);
        }
        if (isset($filtros['search']) && trim((string) $filtros['search']) !== '') {
            $patron = '%'.mb_strtolower(trim((string) $filtros['search'])).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER("to") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(template) LIKE ?', [$patron]);
            });
        }

        return $this->paginarOutbox($query, $pagina, $limite);
    }

    /**
     * @return array<string, mixed>
     */
    public function reintentarOutbox(string $id, ?string $clinicId): array
    {
        $fila = DB::table('email_outbox')->where('id', $id)->first();
        if (! $fila || ($clinicId !== null && $clinicId !== '' && (string) $fila->clinicId !== $clinicId)) {
            throw new ExcepcionNoEncontrada("Outbox email {$id} not found");
        }

        if ($fila->status === 'SENT') {
            throw new ExcepcionReglaDeNegocio(
                "Outbox email {$id} was already sent and cannot be retried",
            );
        }

        $ahora = now();
        DB::table('email_outbox')->where('id', $id)->update([
            'status' => 'PENDING',
            'attempts' => 0,
            'nextAttemptAt' => $ahora,
            'lastError' => null,
            'updatedAt' => $ahora,
        ]);

        return $this->formatearOutbox(DB::table('email_outbox')->where('id', $id)->first());
    }

    /**
     * @return array{retried: int}
     */
    public function reintentarFallidos(int $limit, ?string $clinicId): array
    {
        $query = DB::table('email_outbox')
            ->where('status', 'FAILED')
            ->orderBy('createdAt')
            ->limit(max(1, $limit));

        if ($clinicId !== null && $clinicId !== '') {
            $query->where('clinicId', $clinicId);
        }

        $ids = $query->pluck('id')->map(fn ($id): string => (string) $id)->all();
        if ($ids === []) {
            return ['retried' => 0];
        }

        DB::table('email_outbox')->whereIn('id', $ids)->update([
            'status' => 'PENDING',
            'attempts' => 0,
            'nextAttemptAt' => now(),
            'lastError' => null,
            'updatedAt' => now(),
        ]);

        return ['retried' => count($ids)];
    }

    /**
     * @return array<string, mixed>
     */
    private function paginarOutbox($query, int $pagina, int $limite): array
    {
        $total = (clone $query)->count();

        $filas = $query
            ->orderByDesc('createdAt')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        $pageCount = max(1, (int) ceil($total / $limite));

        return [
            'data' => $filas->map(fn (object $fila): array => $this->formatearOutbox($fila))->all(),
            'meta' => [
                'page' => $pagina,
                'limit' => $limite,
                'total' => $total,
                'pageCount' => $pageCount,
                'hasNext' => $pagina < $pageCount,
                'hasPrevious' => $pagina > 1,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearOutbox(object $fila): array
    {
        $payload = $fila->payload;
        if (is_string($payload)) {
            $decodificado = json_decode($payload, true);

            return $this->armarOutbox($fila, is_array($decodificado) ? $decodificado : []);
        }

        return $this->armarOutbox($fila, is_array($payload) ? $payload : []);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function armarOutbox(object $fila, array $payload): array
    {
        return [
            'id' => (string) $fila->id,
            'to' => $fila->to,
            'template' => $fila->template,
            'clinicId' => $fila->clinicId,
            'payload' => $payload,
            'status' => $fila->status,
            'attempts' => (int) $fila->attempts,
            'nextAttemptAt' => $fila->nextAttemptAt,
            'sentAt' => $fila->sentAt,
            'lastError' => $fila->lastError,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPreferencias(object $fila): array
    {
        return [
            'userId' => (string) $fila->userId,
            'emailEnabled' => (bool) $fila->emailEnabled,
            'appointmentReminders' => (bool) $fila->appointmentReminders,
            'appointmentChanges' => (bool) $fila->appointmentChanges,
            'updatedAt' => $fila->updatedAt,
        ];
    }
}
