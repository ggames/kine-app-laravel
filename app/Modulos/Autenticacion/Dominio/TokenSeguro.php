<?php

namespace App\Modulos\Autenticacion\Dominio;

/** Utilidades criptográficas de tokens opacos. */
final class TokenSeguro
{
    public static function generarHex(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
