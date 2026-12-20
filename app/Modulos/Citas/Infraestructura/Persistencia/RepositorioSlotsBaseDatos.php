<?php

namespace App\Modulos\Citas\Infraestructura\Persistencia;

use App\Modulos\Citas\Dominio\Contratos\RepositorioSlots;
use Illuminate\Support\Facades\DB;

/** Implementación de persistencia de slots con Query Builder. */
class RepositorioSlotsBaseDatos implements RepositorioSlots
{
    public function buscarPorId(string $id): ?object
    {
        $fila = DB::table('time_slots')->where('id', $id)->first();

        return $fila ?: null;
    }

    public function bloquearPorId(string $id): ?object
    {
        $fila = DB::table('time_slots')->where('id', $id)->lockForUpdate()->first();

        return $fila ?: null;
    }

    public function bloquearPorIdsOrdenados(array $ids): iterable
    {
        $ordenados = array_values($ids);
        sort($ordenados, SORT_STRING);

        return DB::table('time_slots')
            ->whereIn('id', $ordenados)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->all();
    }

    public function actualizar(string $id, array $cambios): void
    {
        DB::table('time_slots')->where('id', $id)->update($cambios);
    }

    public function listarPorFecha(string $fecha): array
    {
        return DB::table('time_slots')->where('date', $fecha)->get()->all();
    }
}
