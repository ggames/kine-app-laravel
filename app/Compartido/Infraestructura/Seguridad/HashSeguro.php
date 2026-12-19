<?php

namespace App\Compartido\Infraestructura\Seguridad;

/** Utilidades de hash compatibles con el proyecto NestJS. */
final class HashSeguro
{
    public static function sha256(string $valor): string
    {
        return hash('sha256', $valor);
    }

    public static function hmacSha256(string $valor, string $secreto): string
    {
        return hash_hmac('sha256', $valor, $secreto);
    }

    public static function normalizarCorreo(?string $correo): string
    {
        return strtolower(trim((string) $correo));
    }
}
