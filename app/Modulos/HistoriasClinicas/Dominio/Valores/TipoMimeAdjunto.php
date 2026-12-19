<?php

namespace App\Modulos\HistoriasClinicas\Dominio\Valores;

/** Reglas de tipos MIME y tamaño para los adjuntos clínicos. */
final class TipoMimeAdjunto
{
    public const MAX_BYTES = 10 * 1024 * 1024; // 10 MB

    public const PERMITIDOS = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/tiff',
        'application/dicom',
    ];

    public static function esPermitido(string $mime): bool
    {
        return in_array(strtolower(trim($mime)), self::PERMITIDOS, true);
    }

    public static function listaPermitidos(): string
    {
        return implode(', ', self::PERMITIDOS);
    }
}
