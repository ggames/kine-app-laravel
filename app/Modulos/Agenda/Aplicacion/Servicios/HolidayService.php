<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HolidayService
{
    /**
     * @param  array<string, mixed>  $filtros
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(array $filtros): array
    {
        $page = max(1, (int) ($filtros['page'] ?? 1));
        $limit = max(1, min(100, (int) ($filtros['limit'] ?? 20)));
        $query = DB::table('holidays');

        $clinicId = $filtros['clinicId'] ?? null;
        if (is_string($clinicId) && $clinicId !== '') {
            $query->where('clinicId', $clinicId);
        }

        $search = $filtros['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.mb_strtolower(trim($search)).'%';
            $query->where(function ($q) use ($term): void {
                $q->whereRaw('LOWER(COALESCE(name, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(CAST(date AS TEXT)) LIKE ?', [$term]);
            });
        }

        $total = (clone $query)->count();
        $filas = $query->orderBy('date', 'ASC')->offset(($page - 1) * $limit)->limit($limit)->get();
        $pageCount = max(1, (int) ceil($total / $limit));

        return [
            'data' => $filas->map(fn (object $fila): array => $this->formatear($fila))->all(),
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pageCount' => $pageCount,
                'hasNext' => $page < $pageCount,
                'hasPrevious' => $page > 1,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id): array
    {
        $fila = DB::table('holidays')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada('Holiday not found');
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos): array
    {
        $id = isset($datos['id']) && is_string($datos['id']) && $datos['id'] !== '' ? $datos['id'] : (string) Str::uuid();
        $ahora = now();
        DB::table('holidays')->insert([
            'id' => $id,
            'date' => substr((string) $datos['date'], 0, 10),
            'name' => $datos['name'] ?? null,
            'type' => (string) ($datos['type'] ?? 'TOTAL'),
            'partialStartTime' => $datos['partialStartTime'] ?? null,
            'partialEndTime' => $datos['partialEndTime'] ?? null,
            'clinicId' => $datos['clinicId'] ?? null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        return $this->obtener($id);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos): array
    {
        $this->obtener($id);
        $cambios = [];
        foreach (['date', 'name', 'type', 'partialStartTime', 'partialEndTime', 'clinicId'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $campo === 'date' && is_string($datos[$campo])
                    ? substr($datos[$campo], 0, 10)
                    : $datos[$campo];
            }
        }
        $cambios['updatedAt'] = now();
        DB::table('holidays')->where('id', $id)->update($cambios);

        return $this->obtener($id);
    }

    public function eliminar(string $id): void
    {
        $this->obtener($id);
        DB::table('holidays')->where('id', $id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'date' => substr((string) $fila->date, 0, 10),
            'name' => $fila->name ?? null,
            'type' => (string) $fila->type,
            'partialStartTime' => $fila->partialStartTime,
            'partialEndTime' => $fila->partialEndTime,
            'clinicId' => $fila->clinicId,
            'createdAt' => $fila->createdAt ?? null,
            'updatedAt' => $fila->updatedAt ?? null,
        ];
    }
}
