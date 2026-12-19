<?php

namespace App\Modulos\Usuarios\Dominio\Valores;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;

/**
 * Reglas de alcance por clínica.
 * ADMIN es global; el resto queda limitado a su clínica asignada.
 */
final class AlcanceClinica
{
    public static function resolver(?UsuarioAutenticado $usuario, ?string $solicitada = null): ?string
    {
        $solicitada = is_string($solicitada) && trim($solicitada) !== '' ? trim($solicitada) : null;

        if (! $usuario) {
            return null;
        }

        if (Roles::tieneAlguno($usuario, Roles::ADMIN)) {
            return $solicitada ?? $usuario->clinicId;
        }

        $propia = $usuario->clinicId;
        if ($solicitada !== null && $solicitada !== $propia) {
            throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }

        return $propia;
    }

    public static function asegurarAcceso(?UsuarioAutenticado $usuario, ?string $clinicId): void
    {
        if (Roles::tieneAlguno($usuario, Roles::ADMIN)) {
            return;
        }

        $alcance = self::resolver($usuario);
        if (! $alcance) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }
        if (! $clinicId) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }
        if ($alcance !== $clinicId) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }
    }
}
