<?php

namespace App\Compartido\Infraestructura\Persistencia;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Convierte fechas al formato ISO 8601 con milisegundos usado por NestJS. */
final class FormatoFecha
{
    public static function iso(DateTimeInterface|string|null $fecha): ?string
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }

        return Carbon::parse($fecha)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function ahoraIso(): string
    {
        return now()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
