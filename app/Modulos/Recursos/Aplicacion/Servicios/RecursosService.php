<?php

namespace App\Modulos\Recursos\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de recursos (réplica de ResourcesService de NestJS). */
class RecursosService
{
    /**
     * @param  array<string, mixed>  $consulta
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function listar(array $consulta): array
    {
        $pagina = max(1, (int) ($consulta['page'] ?? 1));
        $limite = max(1, min(100, (int) ($consulta['limit'] ?? 20)));
        $busqueda = isset($consulta['search']) && is_string($consulta['search'])
            ? trim($consulta['search'])
            : '';

        $query = DB::table('resources');

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER("type") LIKE ?', [$patron]);
            });
        }

        $total = (clone $query)->count();

        $filas = $query
            ->orderBy('name')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        return [
            'data' => $filas->map(fn (object $fila): array => $this->formatear($fila))->all(),
            'meta' => $this->meta($pagina, $limite, $total),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id): array
    {
        $fila = DB::table('resources')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Resource #{$id} not found");
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos): array
    {
        $id = (string) Str::uuid();
        DB::table('resources')->insert([
            'id' => $id,
            'name' => (string) $datos['name'],
            'type' => (string) $datos['type'],
            'isAvailable' => array_key_exists('isAvailable', $datos)
                ? (bool) $datos['isAvailable']
                : true,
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
        foreach (['name', 'type', 'isAvailable'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $campo === 'isAvailable'
                    ? (bool) $datos[$campo]
                    : $datos[$campo];
            }
        }

        if ($cambios !== []) {
            DB::table('resources')->where('id', $id)->update($cambios);
        }

        return $this->obtener($id);
    }

    public function eliminar(string $id): void
    {
        $this->obtener($id);

        $enUso = DB::table('appointments')
            ->where('resourceId', $id)
            ->exists();

        if ($enUso) {
            throw new ExcepcionConflicto(
                'Resource is in use and cannot be deleted',
            );
        }

        try {
            DB::table('resources')->where('id', $id)->delete();
        } catch (\Throwable) {
            throw new ExcepcionConflicto(
                'Resource is in use and cannot be deleted',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'name' => $fila->name,
            'type' => $fila->type,
            'isAvailable' => (bool) $fila->isAvailable,
        ];
    }

    /**
     * @return array{page: int, limit: int, total: int, pageCount: int, hasNext: bool, hasPrevious: bool}
     */
    private function meta(int $pagina, int $limite, int $total): array
    {
        $pageCount = max(1, (int) ceil($total / $limite));

        return [
            'page' => $pagina,
            'limit' => $limite,
            'total' => $total,
            'pageCount' => $pageCount,
            'hasNext' => $pagina < $pageCount,
            'hasPrevious' => $pagina > 1,
        ];
    }
}
