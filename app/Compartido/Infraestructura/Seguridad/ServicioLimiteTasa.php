<?php

namespace App\Compartido\Infraestructura\Seguridad;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Contador de límite de tasa. Con RATE_LIMIT_STORE=postgres utiliza la tabla
 * rate_limit_buckets de forma atómica; con memory usa el almacén de caché de
 * Laravel (array en tests, base de datos/archivo en local).
 */
class ServicioLimiteTasa
{
    /**
     * @return array{permitido: bool, reintentar: int}
     */
    public function consumir(string $clave, int $ttlMs, int $limite): array
    {
        if (config('kinesiology.rate_limit.store') === 'postgres') {
            return $this->consumirEnBaseDeDatos($clave, $ttlMs, $limite);
        }

        $segundos = max(1, (int) ceil($ttlMs / 1000));

        if (RateLimiter::tooManyAttempts($clave, $limite)) {
            return [
                'permitido' => false,
                'reintentar' => max(1, RateLimiter::availableIn($clave)),
            ];
        }

        RateLimiter::hit($clave, $segundos);

        return ['permitido' => true, 'reintentar' => 0];
    }

    /**
     * @return array{permitido: bool, reintentar: int}
     */
    private function consumirEnBaseDeDatos(string $clave, int $ttlMs, int $limite): array
    {
        $ahora = now();
        $reinicio = $ahora->copy()->addMilliseconds($ttlMs);

        $fila = DB::selectOne(
            'INSERT INTO "rate_limit_buckets" ("key", "count", "resetAt", "updatedAt")
             VALUES (?, 1, ?, ?)
             ON CONFLICT ("key") DO UPDATE SET
               "count" = CASE
                 WHEN "rate_limit_buckets"."resetAt" <= ? THEN 1
                 ELSE "rate_limit_buckets"."count" + 1
               END,
               "resetAt" = CASE
                 WHEN "rate_limit_buckets"."resetAt" <= ? THEN ?
                 ELSE "rate_limit_buckets"."resetAt"
               END,
               "updatedAt" = ?
             RETURNING "count", "resetAt"',
            [
                $clave,
                $reinicio,
                $ahora,
                $ahora,
                $ahora,
                $reinicio,
                $ahora,
            ],
        );

        $conteo = (int) ($fila->count ?? 1);
        $momentoReinicio = strtotime((string) ($fila->resetAt ?? $reinicio));
        $reintentar = max(1, (int) ceil(($momentoReinicio - now()->getTimestamp())));

        return [
            'permitido' => $conteo <= $limite,
            'reintentar' => $conteo <= $limite ? 0 : $reintentar,
        ];
    }
}
