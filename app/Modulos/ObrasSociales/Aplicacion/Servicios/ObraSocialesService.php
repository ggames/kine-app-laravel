<?php

namespace App\Modulos\ObrasSociales\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de obras sociales (réplica de HealthInsurancesService de NestJS). */
class ObraSocialesService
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

        $query = DB::table('health_insurances');

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$patron]);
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
        $fila = DB::table('health_insurances')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("HealthInsurance #{$id} not found");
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
        DB::table('health_insurances')->insert([
            'id' => $id,
            'name' => (string) $datos['name'],
            'coverageDetails' => $datos['coverageDetails'] ?? null,
            'createdAt' => now(),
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
        foreach (['name', 'coverageDetails'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }

        if ($cambios !== []) {
            DB::table('health_insurances')->where('id', $id)->update($cambios);
        }

        return $this->obtener($id);
    }

    public function eliminar(string $id): void
    {
        $this->obtener($id);

        $enUso = DB::table('patients')
            ->where('healthInsuranceId', $id)
            ->orWhere('obraSocialId', $id)
            ->orWhere('prepagaId', $id)
            ->exists();

        if ($enUso) {
            throw new ExcepcionConflicto(
                'Health insurance is in use and cannot be deleted',
            );
        }

        try {
            DB::table('health_insurances')->where('id', $id)->delete();
        } catch (\Throwable) {
            throw new ExcepcionConflicto(
                'Health insurance is in use and cannot be deleted',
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
            'coverageDetails' => $fila->coverageDetails,
            'createdAt' => $fila->createdAt,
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
