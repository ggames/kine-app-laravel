<?php

namespace App\Modulos\Metrics\Dominio\Valores;

/** Valor del token de métricas configurado en el entorno. */
final class TokenMetricas
{
    public static function valor(): string
    {
        return config('metrics.token', '');
    }

    public static function estaConfigurado(): bool
    {
        return config('metrics.enabled', false) === true && strlen(config('metrics.token')) > 0;
    }
}