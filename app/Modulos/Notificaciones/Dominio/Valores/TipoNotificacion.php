<?php

namespace App\Modulos\Notificaciones\Dominio\Valores;

/** Tipos de notificación posibles. */
final class TipoNotificacion
{
    public const EMAIL = 'EMAIL';
    public const SMS = 'SMS';
    public const PUSH = 'PUSH';
    public const WHATSAPP = 'WHATSAPP';

    public static function esValida(string $tipo): bool
    {
        return in_array($tipo, [self::EMAIL, self::SMS, self::PUSH, self::WHATSAPP], true);
    }
}