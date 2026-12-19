<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Almacenamiento;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Compartido\Dominio\Excepciones\ExcepcionServicioNoDisponible;

/**
 * Almacenamiento local de adjuntos clínicos.
 *
 * Réplica del LocalStorageProvider de NestJS: las claves son relativas al
 * directorio base y se rechaza cualquier ruta que intente salir de él.
 */
class AlmacenAdjuntosLocal
{
    private readonly string $baseDir;

    public function __construct(?string $baseDir = null)
    {
        $configurado = $baseDir ?? (string) config(
            'kinesiology.attachments.upload_dir',
            storage_path('app/private/clinical-attachments'),
        );

        $this->baseDir = rtrim($configurado, DIRECTORY_SEPARATOR);
    }

    /**
     * Guarda el contenido y devuelve la ruta absoluta del archivo.
     */
    public function guardar(string $clave, string $contenido): string
    {
        $ruta = $this->resolverRuta($clave);
        $directorio = dirname($ruta);

        if (! is_dir($directorio) && ! @mkdir($directorio, 0775, true) && ! is_dir($directorio)) {
            throw new ExcepcionServicioNoDisponible('No se pudo crear el directorio de almacenamiento');
        }

        if (@file_put_contents($ruta, $contenido) === false) {
            throw new ExcepcionServicioNoDisponible('No se pudo guardar el adjunto');
        }

        return $ruta;
    }

    public function leer(string $claveORuta): string
    {
        $ruta = $this->resolverRuta($claveORuta);

        if (! is_file($ruta)) {
            throw new ExcepcionNoEncontrada('Archivo no encontrado: '.$claveORuta);
        }

        $contenido = @file_get_contents($ruta);
        if ($contenido === false) {
            throw new ExcepcionNoEncontrada('Archivo no encontrado: '.$claveORuta);
        }

        return $contenido;
    }

    public function existe(string $claveORuta): bool
    {
        return is_file($this->resolverRuta($claveORuta));
    }

    public function eliminar(string $claveORuta): void
    {
        $ruta = $this->resolverRuta($claveORuta);
        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }

    private function resolverRuta(string $clave): string
    {
        $clave = trim($clave);
        if ($clave === '') {
            throw new ExcepcionReglaDeNegocio('Ruta de almacenamiento inválida');
        }

        $base = rtrim($this->normalizarRuta($this->baseDir), '/');

        if (str_starts_with($clave, '/')) {
            $absoluta = $this->normalizarRuta($clave);
            if (! str_starts_with($absoluta, $base.'/')) {
                throw new ExcepcionReglaDeNegocio('Ruta de almacenamiento inválida');
            }

            return $absoluta;
        }

        $relativa = $this->normalizarRuta($clave);
        if ($relativa === '' || $relativa === '..' || str_starts_with($relativa, '../')) {
            throw new ExcepcionReglaDeNegocio('Ruta de almacenamiento inválida');
        }

        return $base.'/'.$relativa;
    }

    /** Normaliza separadores y resuelve `.` / `..` sin tocar el disco. */
    private function normalizarRuta(string $ruta): string
    {
        $esAbsoluta = str_starts_with($ruta, '/');
        $partes = [];

        foreach (explode('/', str_replace('\\', '/', $ruta)) as $segmento) {
            if ($segmento === '' || $segmento === '.') {
                continue;
            }
            if ($segmento === '..') {
                if ($partes !== []) {
                    array_pop($partes);
                }
                continue;
            }
            $partes[] = $segmento;
        }

        return ($esAbsoluta ? '/' : '').implode('/', $partes);
    }
}
