<?php

namespace App\Modulos\HistoriasClinicas\Dominio\Valores;

/** Estados posibles de una historia clínica. */
final class EstatusHistoria
{
    public const ACTIVA = 'ACTIVA';
    public const ARCHIVADA = 'ARCHIVADA';

    public static function esActiva(string $estatus): bool
    {
        return $estatus === self::ACTIVA;
    }
}