<?php

namespace App\Modulos\HistoriasClinicas\Infraestructura\Persistencia;

use App\Modulos\HistoriasClinicas\Dominio\Entidades\AdjuntoClinico;
use Illuminate\Support\Facades\DB;

/** Repositorio de adjuntos clínicos sobre la tabla `clinical_attachments`. */
class RepositorioAdjuntosBaseDatos
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function insertar(array $datos): void
    {
        DB::table('clinical_attachments')->insert($datos);
    }

    public function buscarPorId(string $id): ?AdjuntoClinico
    {
        $fila = DB::table('clinical_attachments')->where('id', $id)->first();

        return $fila ? AdjuntoClinico::desdeFila($fila) : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarPorPaciente(string $patientId): array
    {
        return DB::table('clinical_attachments')
            ->where('patientId', $patientId)
            ->whereNull('deletedAt')
            ->orderByDesc('createdAt')
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $fila): array => AdjuntoClinico::desdeFila($fila)->aArreglo())
            ->all();
    }

    public function archivar(string $id, string $fecha): void
    {
        DB::table('clinical_attachments')
            ->where('id', $id)
            ->update(['deletedAt' => $fecha]);
    }

    public function restaurar(string $id): void
    {
        DB::table('clinical_attachments')
            ->where('id', $id)
            ->update(['deletedAt' => null]);
    }
}
