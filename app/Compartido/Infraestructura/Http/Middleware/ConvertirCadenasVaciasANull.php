<?php

namespace App\Compartido\Infraestructura\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Convierte strings vacíos a null para evitar errores de tipo en DB (UUID/date/int),
 * pero preserva campos de contraseña tal cual llegan (compatibilidad con NestJS).
 */
class ConvertirCadenasVaciasANull extends TransformsRequest
{
    /**
     * @var array<int, string>
     */
    protected array $except = [
        'password',
        'currentPassword',
        'newPassword',
        'confirmPassword',
        'password_confirmation',
        'passwordConfirmation',
    ];

    protected function transform($key, $value): mixed
    {
        if ($this->esCampoExcluido((string) $key)) {
            return $value;
        }

        return $value === '' ? null : $value;
    }

    private function esCampoExcluido(string $key): bool
    {
        if (in_array($key, $this->except, true)) {
            return true;
        }

        return str_contains(mb_strtolower($key), 'password');
    }
}
