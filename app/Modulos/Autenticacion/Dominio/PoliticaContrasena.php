<?php

namespace App\Modulos\Autenticacion\Dominio;

use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;

/** Política de contraseñas: mínimo 12 caracteres, mayúscula, minúscula y número; máximo 72 bytes. */
final class PoliticaContrasena
{
    public static function asegurar(string $contrasena): void
    {
        $largo = mb_strlen($contrasena);
        $minimo = (int) config('kinesiology.password.min_length', 12);

        if (
            $largo < $minimo
            || ! preg_match('/[a-z]/', $contrasena)
            || ! preg_match('/[A-Z]/', $contrasena)
            || ! preg_match('/[0-9]/', $contrasena)
        ) {
            throw new ExcepcionReglaDeNegocio(
                'La contraseña debe tener al menos 12 caracteres e incluir mayúscula, minúscula y número',
            );
        }

        self::asegurarLimiteBcrypt($contrasena);
    }

    public static function asegurarLimiteBcrypt(string $contrasena): void
    {
        $maximo = (int) config('kinesiology.password.bcrypt_max_bytes', 72);
        if (strlen($contrasena) > $maximo) {
            throw new ExcepcionReglaDeNegocio(
                "La contraseña no puede superar los {$maximo} bytes",
            );
        }
    }
}
