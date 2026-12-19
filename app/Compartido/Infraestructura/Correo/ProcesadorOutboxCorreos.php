<?php

namespace App\Compartido\Infraestructura\Correo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Procesa email_outbox (claim + envío + reintentos), compatible con OutboxProcessor de NestJS. */
class ProcesadorOutboxCorreos
{
    public function __construct(private readonly CifradorTokens $cifrador)
    {
    }

    /**
     * @return array{claimed:int,sent:int,failed:int,skipped:int}
     */
    public function procesar(int $limit = 10): array
    {
        if (! (bool) config('kinesiology.mail.enabled', false)) {
            return ['claimed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        }

        $this->recuperarStale();
        $lote = $this->reclamarLote(max(1, $limit));
        $resultado = ['claimed' => count($lote), 'sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($lote as $correo) {
            $enviado = $this->enviar($correo);
            $resultado[$enviado ? 'sent' : 'failed']++;
        }

        return $resultado;
    }

    private function recuperarStale(): void
    {
        $limite = now()->subMinutes(10)->format('Y-m-d H:i:s');
        DB::table('email_outbox')
            ->where('status', 'SENDING')
            ->where('updatedAt', '<', $limite)
            ->update(['status' => 'PENDING', 'updatedAt' => now()]);
    }

    /**
     * @return array<int, object>
     */
    private function reclamarLote(int $limit): array
    {
        $driver = DB::connection()->getDriverName();
        $ahora = now()->format('Y-m-d H:i:s');

        if ($driver === 'pgsql') {
            $filas = DB::select(
                'UPDATE "email_outbox"
                 SET "status" = ?, "updatedAt" = now()
                 WHERE "id" IN (
                   SELECT "id" FROM "email_outbox"
                   WHERE "status" = ? AND "nextAttemptAt" <= now()
                   ORDER BY "nextAttemptAt" ASC
                   LIMIT ?
                   FOR UPDATE SKIP LOCKED
                 )
                 RETURNING "id", "to", "template", "payload", "attempts", "clinicId"',
                ['SENDING', 'PENDING', $limit],
            );

            return array_values($filas);
        }

        // SQLite / otros: claim transaccional simple (suficiente para tests y entorno local).
        return DB::transaction(function () use ($limit, $ahora): array {
            $filas = DB::table('email_outbox')
                ->where('status', 'PENDING')
                ->where('nextAttemptAt', '<=', $ahora)
                ->orderBy('nextAttemptAt')
                ->limit($limit)
                ->get();

            $ids = $filas->pluck('id')->map(fn ($id): string => (string) $id)->all();
            if ($ids !== []) {
                DB::table('email_outbox')->whereIn('id', $ids)->update([
                    'status' => 'SENDING',
                    'updatedAt' => now(),
                ]);
            }

            return $filas->all();
        });
    }

    private function enviar(object $correo): bool
    {
        try {
            $payload = $this->decodificarPayload($correo->payload ?? null);
            $this->asegurarPreferencias((string) $correo->to, (string) $correo->template);
            $mensaje = $this->renderizarMensaje((string) $correo->template, $payload);

            $from = (string) config('kinesiology.mail.from', config('mail.from.address', 'no-reply@kinesiology.local'));
            $fromName = (string) config('kinesiology.mail.from_name', config('mail.from.name', 'Kinesiology'));

            Mail::html($mensaje['html'], function ($mail) use ($correo, $mensaje, $from, $fromName): void {
                $mail->to((string) $correo->to)
                    ->subject($mensaje['subject'])
                    ->from($from, $fromName)
                    ->text($mensaje['text']);
            });

            $this->marcarEnviado((string) $correo->id);

            return true;
        } catch (\Throwable $e) {
            $this->marcarFallido($correo, $e);

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{subject:string,html:string,text:string}
     */
    private function renderizarMensaje(string $template, array $payload): array
    {
        if ($template === 'activation') {
            $encrypted = $payload['encryptedActivationUrl'] ?? null;
            if (! is_string($encrypted) || $encrypted === '') {
                throw new \RuntimeException('Payload de activación inválido');
            }
            $payload['activationUrl'] = $this->cifrador->descifrar($encrypted);
        }

        if ($template === 'reset-password') {
            $encrypted = $payload['encryptedResetUrl'] ?? null;
            if (! is_string($encrypted) || $encrypted === '') {
                throw new \RuntimeException('Payload de restablecimiento inválido');
            }
            $payload['resetUrl'] = $this->cifrador->descifrar($encrypted);
        }

        $appName = (string) config('app.name', 'Kinesiology');

        return PlantillasCorreo::render($template, $payload, $appName);
    }

    private function asegurarPreferencias(string $email, string $template): void
    {
        // Activación y reset son críticos para acceso; no se bloquean por preferencias.
        if (in_array($template, ['activation', 'reset-password'], true)) {
            return;
        }

        $usuario = DB::table('users')->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first();
        if (! $usuario) {
            return;
        }

        $pref = DB::table('notification_preferences')->where('userId', $usuario->id)->first();
        if (! $pref) {
            return;
        }

        if (! (bool) $pref->emailEnabled) {
            throw new \RuntimeException('Skipped by notification preferences (email disabled)');
        }

        if ($template === 'appointment_reminder' && ! (bool) $pref->appointmentReminders) {
            throw new \RuntimeException('Skipped by notification preferences (appointment reminders disabled)');
        }

        if (in_array($template, ['appointment_confirmed', 'appointment_cancelled', 'appointment_rescheduled'], true)
            && ! (bool) $pref->appointmentChanges) {
            throw new \RuntimeException('Skipped by notification preferences (appointment changes disabled)');
        }
    }

    private function marcarEnviado(string $id): void
    {
        DB::table('email_outbox')->where('id', $id)->update([
            'status' => 'SENT',
            'sentAt' => now(),
            'lastError' => null,
            'payload' => '{}',
            'updatedAt' => now(),
        ]);
    }

    private function marcarFallido(object $correo, \Throwable $error): void
    {
        $attempts = ((int) ($correo->attempts ?? 0)) + 1;
        $maxAttempts = max(1, (int) config('kinesiology.mail.max_attempts', 5));
        $lastError = mb_substr($error->getMessage(), 0, 1000);
        $skippedByPreference = str_starts_with($lastError, 'Skipped by notification preferences');
        $failed = $skippedByPreference || $attempts >= $maxAttempts;
        $delayMinutes = min((int) (2 ** $attempts), 60);

        $driver = DB::connection()->getDriverName();
        $nextAttemptAt = $driver === 'pgsql'
            ? now()->addMinutes($delayMinutes)
            : now()->addMinutes($delayMinutes);

        DB::table('email_outbox')->where('id', $correo->id)->update([
            'status' => $failed ? 'FAILED' : 'PENDING',
            'attempts' => $attempts,
            'nextAttemptAt' => $nextAttemptAt,
            'lastError' => $lastError,
            'updatedAt' => now(),
        ]);

        Log::error('No se pudo enviar email de outbox', [
            'outboxId' => $correo->id ?? null,
            'template' => $correo->template ?? null,
            'attempts' => $attempts,
            'maxAttempts' => $maxAttempts,
            'error' => $lastError,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodificarPayload(mixed $payload): array
    {
        if (is_array($payload)) {
            return $payload;
        }
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
