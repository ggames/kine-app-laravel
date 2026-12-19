<?php

namespace App\Compartido\Infraestructura\Persistencia;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Bloqueo distribuido liviano sobre la tabla cron_locks para tareas programadas. */
class BloqueoCron
{
    public function ejecutar(string $nombre, int $ttlSegundos, Closure $operacion): mixed
    {
        $ahora = now();
        $propietario = (string) Str::uuid();
        $hasta = (string) $ahora->copy()->addSeconds($ttlSegundos);

        $adquirido = DB::transaction(function () use ($nombre, $ahora, $propietario, $hasta): bool {
            $existente = DB::table('cron_locks')->where('name', $nombre)->lockForUpdate()->first();

            if (! $existente) {
                DB::table('cron_locks')->insert([
                    'name' => $nombre,
                    'lockedUntil' => $hasta,
                    'lockedBy' => $propietario,
                    'updatedAt' => $ahora,
                ]);

                return true;
            }

            $vigente = strtotime((string) $existente->lockedUntil) > time();
            if ($vigente) {
                return false;
            }

            DB::table('cron_locks')->where('name', $nombre)->update([
                'lockedUntil' => $hasta,
                'lockedBy' => $propietario,
                'updatedAt' => $ahora,
            ]);

            return true;
        });

        if (! $adquirido) {
            return null;
        }

        try {
            return $operacion();
        } finally {
            DB::table('cron_locks')
                ->where('name', $nombre)
                ->where('lockedBy', $propietario)
                ->delete();
        }
    }
}
