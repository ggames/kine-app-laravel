<?php

namespace App\Compartido\Infraestructura\Correo;

final class PlantillasCorreo
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{subject:string,html:string,text:string}
     */
    public static function render(string $template, array $payload, string $appName = 'Kinesiology'): array
    {
        $firstName = htmlspecialchars((string) ($payload['firstName'] ?? ''), ENT_QUOTES, 'UTF-8');
        $greeting = $firstName !== '' ? "Hola {$firstName}," : 'Hola,';

        return match ($template) {
            'activation' => [
                'subject' => "Activa tu cuenta en {$appName}",
                'html' => self::wrap($appName, $greeting, 'Activa tu cuenta', 'Para activar tu cuenta, hacé clic en el siguiente botón.', (string) ($payload['activationUrl'] ?? '#'), 'Activar cuenta'),
                'text' => "{$greeting}\n\nActiva tu cuenta en {$appName}: ".(string) ($payload['activationUrl'] ?? ''),
            ],
            'reset-password' => [
                'subject' => "Restablecé tu contraseña en {$appName}",
                'html' => self::wrap($appName, $greeting, 'Restablecer contraseña', 'Recibimos una solicitud para restablecer tu contraseña.', (string) ($payload['resetUrl'] ?? '#'), 'Restablecer contraseña'),
                'text' => "{$greeting}\n\nRestablecé tu contraseña: ".(string) ($payload['resetUrl'] ?? ''),
            ],
            'welcome' => [
                'subject' => "Bienvenido/a a {$appName}",
                'html' => self::wrap($appName, $greeting, '¡Bienvenido/a!', 'Tu cuenta ya está lista para usarse.', null, null),
                'text' => "{$greeting}\n\nTu cuenta en {$appName} ya está lista para usarse.",
            ],
            'appointment_confirmed' => self::appointment('Turno confirmado', $greeting, $payload, $appName),
            'appointment_cancelled' => self::appointment('Turno cancelado', $greeting, $payload, $appName),
            'appointment_rescheduled' => self::appointment('Turno reprogramado', $greeting, $payload, $appName),
            'appointment_reminder' => self::appointment('Recordatorio de turno', $greeting, $payload, $appName),
            default => [
                'subject' => "Notificación de {$appName}",
                'html' => self::wrap($appName, $greeting, 'Notificación', 'Tenés una nueva notificación.', null, null),
                'text' => "{$greeting}\n\nTenés una nueva notificación de {$appName}.",
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{subject:string,html:string,text:string}
     */
    private static function appointment(string $title, string $greeting, array $payload, string $appName): array
    {
        $date = htmlspecialchars((string) ($payload['date'] ?? ''), ENT_QUOTES, 'UTF-8');
        $time = htmlspecialchars((string) ($payload['time'] ?? ''), ENT_QUOTES, 'UTF-8');
        $professional = htmlspecialchars((string) ($payload['professionalName'] ?? ''), ENT_QUOTES, 'UTF-8');
        $reason = htmlspecialchars((string) ($payload['reason'] ?? ''), ENT_QUOTES, 'UTF-8');
        $detail = "<p><strong>Fecha:</strong> {$date}</p><p><strong>Hora:</strong> {$time}</p><p><strong>Profesional:</strong> {$professional}</p>";
        if ($reason !== '') {
            $detail .= "<p><strong>Motivo:</strong> {$reason}</p>";
        }
        $text = "{$greeting}\n\n{$title}\nFecha: {$date}\nHora: {$time}\nProfesional: {$professional}";
        if ($reason !== '') {
            $text .= "\nMotivo: {$reason}";
        }

        return [
            'subject' => "{$title} - {$appName}",
            'html' => self::wrap($appName, $greeting, $title, $detail, null, null),
            'text' => $text,
        ];
    }

    private static function wrap(string $appName, string $greeting, string $title, string $body, ?string $actionUrl, ?string $actionLabel): string
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeApp = htmlspecialchars($appName, ENT_QUOTES, 'UTF-8');
        $button = '';
        if (is_string($actionUrl) && $actionUrl !== '' && is_string($actionLabel) && $actionLabel !== '') {
            $safeUrl = htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8');
            $safeLabel = htmlspecialchars($actionLabel, ENT_QUOTES, 'UTF-8');
            $button = "<p style=\"margin:24px 0\"><a href=\"{$safeUrl}\" style=\"background:#2563eb;color:#fff;padding:12px 18px;border-radius:6px;text-decoration:none;display:inline-block\">{$safeLabel}</a></p>";
        }

        return "<!doctype html><html><body style=\"font-family:Arial,sans-serif;line-height:1.5;color:#111\"><div style=\"max-width:640px;margin:0 auto;padding:24px\"><h2>{$safeTitle}</h2><p>{$greeting}</p><div>{$body}</div>{$button}<hr style=\"margin:24px 0;border:none;border-top:1px solid #e5e7eb\"><p style=\"font-size:12px;color:#666\">{$safeApp}</p></div></body></html>";
    }
}
