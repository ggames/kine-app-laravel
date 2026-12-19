<?php

namespace App\Modulos\Autenticacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use App\Compartido\Infraestructura\Seguridad\HashSeguro;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioIntentosLogin;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/** Bloqueo progresivo de intentos fallidos de inicio de sesión. */
class ServicioIntentosLogin
{
    public function __construct(
        private readonly RepositorioIntentosLogin $repositorio,
    ) {
    }

    public function asegurarNoBloqueado(string $email): void
    {
        $intento = $this->repositorio->buscarPorHash($this->hashEmail($email));

        if (
            $intento
            && $intento['lockedUntil'] instanceof DateTimeImmutable
            && $intento['lockedUntil']->getTimestamp() > time()
        ) {
            throw new ExcepcionNoAutorizada('Credenciales inválidas');
        }
    }

    public function registrarFallo(string $email): void
    {
        $emailHash = $this->hashEmail($email);
        $maximos = $this->numeroConfig('LOGIN_MAX_ATTEMPTS', 10);
        $ventanaMin = $this->numeroConfig('LOGIN_WINDOW_MINUTES', 15);
        $bloqueoMin = $this->numeroConfig('LOGIN_LOCK_MINUTES', 15);

        $ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $limiteVentana = $ahora->modify("-{$ventanaMin} minutes");

        DB::transaction(function () use (
            $emailHash,
            $maximos,
            $bloqueoMin,
            $ahora,
            $limiteVentana,
        ): void {
            $intento = $this->repositorio->buscarPorHash($emailHash);

            if (! $intento) {
                $intentos = 1;
                $bloqueo = $intentos >= $maximos
                    ? $ahora->modify("+{$bloqueoMin} minutes")
                    : null;

                $this->repositorio->insertar([
                    'emailHash' => $emailHash,
                    'failedAttempts' => $intentos,
                    'firstFailedAt' => $ahora,
                    'lockedUntil' => $bloqueo,
                    'updatedAt' => $ahora,
                ]);

                return;
            }

            $primero = $intento['firstFailedAt'];
            $fueraDeVentana = ! $primero instanceof DateTimeImmutable
                || $primero->getTimestamp() < $limiteVentana->getTimestamp();

            if ($fueraDeVentana) {
                $intentos = 1;
                $primerFallo = $ahora;
            } else {
                $intentos = ((int) $intento['failedAttempts']) + 1;
                $primerFallo = $primero;
            }

            $bloqueo = $intento['lockedUntil'];
            if ($intentos >= $maximos) {
                $bloqueo = $ahora->modify("+{$bloqueoMin} minutes");
            }

            $this->repositorio->actualizar($emailHash, [
                'failedAttempts' => $intentos,
                'firstFailedAt' => $primerFallo,
                'lockedUntil' => $bloqueo,
                'updatedAt' => $ahora,
            ]);
        });
    }

    public function limpiarFallos(string $email): void
    {
        $this->repositorio->eliminarPorHash($this->hashEmail($email));
    }

    public function limpiarAntiguos(): int
    {
        $corte = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-30 days');

        return $this->repositorio->eliminarAnterioresA($corte);
    }

    public function hashEmail(string $email): string
    {
        $secreto = (string) config(
            'kinesiology.login_attempts.secret',
            config('kinesiology.jwt.secret', ''),
        );

        return HashSeguro::hmacSha256(
            HashSeguro::normalizarCorreo($email),
            $secreto,
        );
    }

    public function hashEmailAuditoria(string $email): string
    {
        $secreto = (string) config(
            'kinesiology.audit.secret',
            config('kinesiology.jwt.secret', ''),
        );

        return HashSeguro::hmacSha256(
            HashSeguro::normalizarCorreo($email),
            $secreto,
        );
    }

    private function numeroConfig(string $clave, int $respaldo): int
    {
        $valor = config('kinesiology.login_attempts.'.$this->mapearClave($clave));
        if (is_numeric($valor) && (int) $valor > 0) {
            return (int) $valor;
        }

        return $respaldo;
    }

    private function mapearClave(string $clave): string
    {
        return match ($clave) {
            'LOGIN_MAX_ATTEMPTS' => 'max',
            'LOGIN_WINDOW_MINUTES' => 'window_minutes',
            'LOGIN_LOCK_MINUTES' => 'lock_minutes',
            default => strtolower($clave),
        };
    }
}
