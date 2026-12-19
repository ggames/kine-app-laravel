<?php

namespace App\Compartido\Infraestructura\Http;

use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;

/**
 * Resuelve el alcance de clínica de la petición (réplica de clinic-scope.ts).
 *
 * - ADMIN (global): puede operar sobre cualquier clínica, opcionalmente
 *   seleccionada mediante `X-Clinic-Id`.
 * - Otros roles: quedan limitados a su clínica asignada; pedir otra clínica
 *   mediante el encabezado devuelve 403.
 */
final class AlcanceClinica
{
    public static function resolver(?UsuarioAutenticado $usuario, ?string $solicitada): ?string
    {
        $solicitadaId = is_string($solicitada) && trim($solicitada) !== ''
            ? trim($solicitada)
            : null;

        if (! $usuario) {
            return null;
        }

        if (in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true)) {
            return $solicitadaId ?? $usuario->clinicId;
        }

        $propia = $usuario->clinicId;
        if ($solicitadaId !== null && $solicitadaId !== $propia) {
            throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }

        return $propia;
    }
}
