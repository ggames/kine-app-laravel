<?php

namespace App\Compartido\Infraestructura\Idempotencia;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Idempotencia de solicitudes basada en la tabla idempotency_keys
 * (réplica de core/idempotency/IdempotencyService de NestJS).
 */
class ServicioIdempotencia
{
    private const TTL_SEGUNDOS = 86400;

    public function ejecutar(
        ?string $clave,
        string $userId,
        string $scope,
        mixed $payload,
        int $estadoExito,
        callable $accion,
    ): mixed {
        if ($clave === null || trim($clave) === '') {
            return $accion();
        }

        if (strlen($clave) > 128) {
            throw new ExcepcionReglaDeNegocio('Idempotency-Key excede 128 caracteres');
        }

        $hashSolicitud = hash('sha256', (string) json_encode($payload ?? []));
        $ahora = now();
        $expira = $ahora->copy()->addSeconds(self::TTL_SEGUNDOS);

        for ($intento = 0; $intento < 2; $intento++) {
            $id = (string) Str::uuid();

            $insertados = DB::table('idempotency_keys')->insertOrIgnore([
                'id' => $id,
                'userId' => $userId,
                'key' => $clave,
                'scope' => $scope,
                'requestHash' => $hashSolicitud,
                'statusCode' => 0,
                'response' => null,
                'createdAt' => $ahora->format('Y-m-d H:i:s'),
                'expiresAt' => $expira->format('Y-m-d H:i:s'),
            ]);

            if ($insertados > 0) {
                try {
                    $resultado = $accion();
                    DB::table('idempotency_keys')->where('id', $id)->update([
                        'statusCode' => $estadoExito,
                        'response' => json_encode($resultado),
                    ]);

                    return $resultado;
                } catch (\Throwable $excepcion) {
                    DB::table('idempotency_keys')->where('id', $id)->delete();
                    throw $excepcion;
                }
            }

            $existente = DB::table('idempotency_keys')
                ->where('userId', $userId)
                ->where('key', $clave)
                ->where('scope', $scope)
                ->first();

            if (! $existente) {
                continue;
            }

            $expiraExistente = strtotime((string) $existente->expiresAt);
            if ($expiraExistente !== false && $expiraExistente <= time()) {
                DB::table('idempotency_keys')->where('id', $existente->id)->delete();
                continue;
            }

            if ((string) $existente->requestHash !== $hashSolicitud) {
                throw new ExcepcionConflicto(
                    'Idempotency-Key ya utilizada con un payload diferente',
                );
            }

            $respuesta = $existente->response;
            if ((int) $existente->statusCode === 0 || $respuesta === null) {
                throw new ExcepcionConflicto(
                    'Solicitud con esta Idempotency-Key en curso; reintente en unos segundos',
                );
            }

            if (is_string($respuesta)) {
                $decodificada = json_decode($respuesta, true);

                return is_array($decodificada) ? $decodificada : $respuesta;
            }

            return $respuesta;
        }

        throw new ExcepcionConflicto('No se pudo procesar la Idempotency-Key');
    }
}
