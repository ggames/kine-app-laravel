<?php

namespace App\Modulos\Usuarios\Dominio\Valores;

/**
 * Roles del sistema y utilidades de normalización.
 * PROFESSIONAL es un alias heredado de STAFF.
 */
final class Roles
{
    public const ADMIN = 'ADMIN';

    public const CLINIC_ADMIN = 'CLINIC_ADMIN';

    public const STAFF = 'STAFF';

    public const PATIENT = 'PATIENT';

    public const PROFESSIONAL = 'PROFESSIONAL';

    public const ASIGNABLES = [self::ADMIN, self::CLINIC_ADMIN, self::STAFF, self::PATIENT];

    /**
     * Unifica el rol legado único con el arreglo de roles.
     *
     * @param  array<int, string>  $roles
     * @return array<int, string>
     */
    public static function normalizar(?string $rol = null, array $roles = []): array
    {
        $valores = [];
        if (is_string($rol) && $rol !== '') {
            $valores[] = $rol;
        }
        foreach ($roles as $item) {
            if (is_string($item) && $item !== '') {
                $valores[] = $item;
            }
        }

        $normalizados = [];
        foreach ($valores as $valor) {
            $mayuscula = strtoupper($valor);
            if ($mayuscula === self::PROFESSIONAL) {
                $mayuscula = self::STAFF;
            }
            $normalizados[$mayuscula] = true;
        }

        return array_keys($normalizados);
    }

    /**
     * @param  array<int, string>  $rolesNormalizados
     */
    public static function rolPrimarioDesdeNormalizados(array $rolesNormalizados): string
    {
        if (in_array(self::ADMIN, $rolesNormalizados, true)) {
            return self::ADMIN;
        }
        if (in_array(self::CLINIC_ADMIN, $rolesNormalizados, true)) {
            return self::CLINIC_ADMIN;
        }
        if (in_array(self::STAFF, $rolesNormalizados, true)) {
            return self::STAFF;
        }

        return $rolesNormalizados[0] ?? self::PATIENT;
    }

    public static function rolPrimario(?string $rol = null, array $roles = []): string
    {
        return self::rolPrimarioDesdeNormalizados(self::normalizar($rol, $roles));
    }

    public static function tieneAlguno(?object $usuario, string ...$roles): bool
    {
        if (! $usuario) {
            return false;
        }

        $rol = property_exists($usuario, 'role') ? $usuario->role : null;
        $rolesUsuario = property_exists($usuario, 'roles') ? (array) $usuario->roles : [];
        $normalizados = self::normalizar($rol, $rolesUsuario);

        foreach ($roles as $esperado) {
            if (in_array(strtoupper($esperado), $normalizados, true)) {
                return true;
            }
        }

        return false;
    }

    public static function esPersonal(?object $usuario): bool
    {
        return self::tieneAlguno($usuario, self::ADMIN, self::CLINIC_ADMIN, self::STAFF);
    }
}
