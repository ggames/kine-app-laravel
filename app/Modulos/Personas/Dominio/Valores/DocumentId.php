<?php

namespace App\Modulos\Personas\Dominio\Valores;

/** Validador de número de documento (DNI/CUIT/etc.). */
final class DocumentId
{
    public static function validar(string $documento): bool
    {
        // 8 o 9 dígitos, o formato DNI argentino (8 dígitos)
        $largo = strlen(trim($documento));
        if ($largo < 8 || $largo > 20) {
            return false;
        }

        // Debe contener solo números y posibles letras
        return preg_match('/^[0-9]+$/', $documento);
    }
}