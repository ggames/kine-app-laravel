<?php

namespace App\Modulos\Auditoria\Infraestructura\Consola;

use App\Compartido\Infraestructura\Persistencia\BloqueoCron;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Retención diaria de datos operativos (auditoría, intentos, outbox, idempotencia, rate limit). */
class ComandoRetencionAuditoria extends Command
{
    protected $signature = 'auditoria:retencion';

    protected $description = 'Purga datos operativos vencidos según las políticas de retención configuradas';

    public function handle(BloqueoCron $bloqueo): int
    {
        $resultado = $bloqueo->ejecutar('retention.purge', 30 * 60, function (): array {
            $auditDays = $this->dias('AUDIT_RETENTION_DAYS', 365);
            $loginDays = $this->dias('LOGIN_ATTEMPT_RETENTION_DAYS', 30);
            $outboxDays = $this->dias('OUTBOX_RETENTION_DAYS', 90);

            $corteAudit = now()->subDays($auditDays);
            $corteLogin = now()->subDays($loginDays);
            $corteOutbox = now()->subDays($outboxDays);

            $audit = DB::table('audit_logs')->where('createdAt', '<', $corteAudit)->delete();
            $login = DB::table('login_attempts')->where('updatedAt', '<', $corteLogin)->delete();
            $outbox = DB::table('email_outbox')
                ->where('status', 'SENT')
                ->whereNotNull('sentAt')
                ->where('sentAt', '<', $corteOutbox)
                ->delete();
            $idempotencia = DB::table('idempotency_keys')
                ->where('expiresAt', '<', now())
                ->delete();
            $rateLimit = DB::table('rate_limit_buckets')
                ->where('resetAt', '<', now()->subHour())
                ->delete();
            $locks = DB::table('cron_locks')
                ->where('lockedUntil', '<', now()->subDay())
                ->delete();

            return compact('audit', 'login', 'outbox', 'idempotencia', 'rateLimit', 'locks');
        });

        if ($resultado === null) {
            $this->warn('Retención omitida: otra instancia mantiene el bloqueo.');

            return self::SUCCESS;
        }

        $this->info(
            'Retención: audit='.$resultado['audit']
            .', loginAttempts='.$resultado['login']
            .', outbox='.$resultado['outbox']
            .', idempotency='.$resultado['idempotencia']
            .', rateLimit='.$resultado['rateLimit'],
        );

        return self::SUCCESS;
    }

    private function dias(string $clave, int $respaldo): int
    {
        $valor = config('kinesiology.audit.'.$this->mapearClave($clave));
        if (is_numeric($valor) && (int) $valor >= 0) {
            return (int) $valor;
        }

        return $respaldo;
    }

    private function mapearClave(string $clave): string
    {
        return match ($clave) {
            'AUDIT_RETENTION_DAYS' => 'retention_days',
            'LOGIN_ATTEMPT_RETENTION_DAYS' => 'login_attempt_retention_days',
            'OUTBOX_RETENTION_DAYS' => 'outbox_retention_days',
            default => strtolower($clave),
        };
    }
}
