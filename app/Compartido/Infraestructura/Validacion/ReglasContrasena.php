<?php

namespace App\Compartido\Infraestructura\Validacion;

use Closure;

/** Reglas de validación reutilizables de contraseña. */
final class ReglasContrasena
{
    /**
     * @return array<int, mixed>
     */
    public static function fuertes(): array
    {
        return [
            'required',
            'string',
            'min:12',
            'max:72',
            'regex:/[a-z]/',
            'regex:/[A-Z]/',
            'regex:/[0-9]/',
            self::maximoBytesBcrypt(),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    public static function basicas(int $minimo = 8): array
    {
        return [
            'required',
            'string',
            "min:{$minimo}",
            'max:72',
            self::maximoBytesBcrypt(),
        ];
    }

    public static function maximoBytesBcrypt(): Closure
    {
        return static function (string $atributo, mixed $valor, Closure $fallar): void {
            if (is_string($valor) && strlen($valor) > 72) {
                $fallar('La contraseña no puede superar los 72 bytes');
            }
        };
    }
}
