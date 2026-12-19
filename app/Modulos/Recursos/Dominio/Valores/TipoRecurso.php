<?php

namespace App\Modulos\Recursos\Dominio\Valores;

/** Valores posibles para el tipo de recurso. */
final class TipoRecurso
{
    public const EQUIPO = 'EQUIPO';
    public const INSTRUMENTO = 'INSTRUMENTO';
    public const MATERIAL = 'MATERIAL';
    public const OTRO = 'OTRO';

    public static function esValida(string $tipo): bool
    {
        return in_array($tipo, [self::EQUIPO, self::INSTRUMENTO, self::MATERIAL, self::OTRO], true);
    }
}