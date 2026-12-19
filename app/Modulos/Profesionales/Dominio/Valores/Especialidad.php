<?php

namespace App\Modulos\Profesionales\Dominio\Valores;

/** Valores posibles para la especialidad de un profesional. */
final class Especialidad
{
    public const KINESIOTERAPIA = 'KINESIOTERAPIA';
    public const FISIOTERAPIA = 'FISIOTERAPIA';
    public const QUIROPRÁCTICA = 'QUIROPRÁCTICA';
    public const PODOLOGÍA = 'PODOLOGÍA';
    public const OTRO = 'OTRO';

    public static function esValida(string $especialidad): bool
    {
        $validas = [
            self::KINESIOTERAPIA,
            self::FISIOTERAPIA,
            self::QUIROPRÁCTICA,
            self::PODOLOGÍA,
            self::OTRO,
        ];

        return in_array($especialidad, $validas, true);
    }
}