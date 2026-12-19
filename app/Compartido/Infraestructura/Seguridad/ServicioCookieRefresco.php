<?php

namespace App\Compartido\Infraestructura\Seguridad;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * Construye la cookie HttpOnly del refresh token.
 * Secure se activa en producción o cuando REFRESH_COOKIE_SECURE lo indica;
 * SameSite se configura con REFRESH_COOKIE_SAME_SITE (por defecto lax).
 */
class ServicioCookieRefresco
{
    public function crearCookie(string $token): Cookie
    {
        $config = config('kinesiology.refresh.cookie');
        $ttlMinutos = max(1, (int) config('kinesiology.refresh.ttl_days', 30)) * 24 * 60;

        return new Cookie(
            (string) $config['nombre'],
            $token,
            time() + ($ttlMinutos * 60),
            (string) ($config['ruta'] ?? '/auth'),
            $config['dominio'] ?: null,
            $this->esSegura(),
            true,
            false,
            $this->mismaSitio(),
        );
    }

    public function olvidarCookie(): Cookie
    {
        $config = config('kinesiology.refresh.cookie');

        return new Cookie(
            (string) $config['nombre'],
            '',
            time() - 2628000,
            (string) ($config['ruta'] ?? '/auth'),
            $config['dominio'] ?: null,
            $this->esSegura(),
            true,
            false,
            $this->mismaSitio(),
        );
    }

    public function nombreCookie(): string
    {
        return (string) config('kinesiology.refresh.cookie.nombre', 'refresh_token');
    }

    public function esSegura(): bool
    {
        $config = config('kinesiology.refresh.cookie.segura');
        if ($config === null || $config === '') {
            return app()->environment('production');
        }

        return filter_var($config, FILTER_VALIDATE_BOOLEAN);
    }

    private function mismaSitio(): string
    {
        $valor = strtolower((string) config('kinesiology.refresh.cookie.same_site', 'lax'));

        return in_array($valor, ['lax', 'strict', 'none'], true) ? $valor : 'lax';
    }
}
