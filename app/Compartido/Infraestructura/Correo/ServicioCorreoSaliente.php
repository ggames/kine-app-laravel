<?php

namespace App\Compartido\Infraestructura\Correo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Encola correos en email_outbox (mismo esquema y plantillas que MailService
 * del proyecto original). El procesamiento y envío se implementa en la fase
 * de notificaciones.
 */
class ServicioCorreoSaliente
{
    public function __construct(private readonly CifradorTokens $cifrador)
    {
    }

    public function encolarActivacion(
        string $destinatario,
        string $primerNombre,
        string $token,
        ?string $clinicId = null,
    ): void {
        $urlBase = rtrim((string) config('app.url', 'http://localhost:3000'), '/');
        $url = $urlBase.'/activate-account?token='.urlencode($token);

        $this->insertar(
            $destinatario,
            'activation',
            $clinicId,
            [
                'firstName' => $primerNombre,
                'encryptedActivationUrl' => $this->cifrador->cifrar($url),
            ],
        );
    }

    public function encolarRestablecimiento(
        string $destinatario,
        string $primerNombre,
        string $token,
        ?string $clinicId = null,
    ): void {
        $urlBase = rtrim((string) config('app.url', 'http://localhost:3000'), '/');
        $url = $urlBase.'/reset-password?token='.urlencode($token);

        $this->insertar(
            $destinatario,
            'reset-password',
            $clinicId,
            [
                'firstName' => $primerNombre,
                'encryptedResetUrl' => $this->cifrador->cifrar($url),
            ],
        );
    }

    public function encolarBienvenida(
        string $destinatario,
        string $primerNombre,
        ?string $clinicId = null,
    ): void {
        $this->insertar($destinatario, 'welcome', $clinicId, [
            'firstName' => $primerNombre,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function insertar(
        string $destinatario,
        string $plantilla,
        ?string $clinicId,
        array $payload,
    ): void {
        $ahora = now();

        DB::table('email_outbox')->insert([
            'id' => (string) Str::uuid(),
            'to' => strtolower(trim($destinatario)),
            'template' => $plantilla,
            'clinicId' => $clinicId,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => 'PENDING',
            'attempts' => 0,
            'nextAttemptAt' => $ahora,
            'sentAt' => null,
            'lastError' => null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);
    }
}
