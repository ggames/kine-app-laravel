<?php

namespace App\Modulos\Agenda\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servicio de aplicación de clínicas (réplica de agenda/clinic/ClinicService).
 */
class ServicioClinicas
{
    /**
     * @param  array<string, mixed>  $consulta
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function findAll(array $consulta, ?string $clinicIdScope, ?UsuarioAutenticado $usuario): array
    {
        $pagina = max(1, (int) ($consulta['page'] ?? 1));
        $limite = max(1, min(100, (int) ($consulta['limit'] ?? 20)));
        $busqueda = isset($consulta['search']) && is_string($consulta['search']) ? trim($consulta['search']) : '';

        $query = DB::table('clinics');

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->whereRaw('LOWER("name") LIKE ?', [$patron]);
        }

        $esAdmin = $this->esAdmin($usuario);
        if (! $esAdmin) {
            if ($clinicIdScope === null || $clinicIdScope === '') {
                throw new ExcepcionNoEncontrada('Resource not found');
            }
            $query->where('id', $clinicIdScope);
        } elseif ($clinicIdScope !== null && $clinicIdScope !== '') {
            $query->where('id', $clinicIdScope);
        }

        $total = (clone $query)->count();

        $filas = $query
            ->orderBy('name')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        $pageCount = max(1, (int) ceil($total / $limite));

        return [
            'data' => $filas->map(fn (object $fila): array => $this->formatear($fila))->all(),
            'meta' => [
                'page' => $pagina,
                'limit' => $limite,
                'total' => $total,
                'pageCount' => $pageCount,
                'hasNext' => $pagina < $pageCount,
                'hasPrevious' => $pagina > 1,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function findOne(string $id, ?string $clinicIdScope, ?UsuarioAutenticado $usuario): array
    {
        $esAdmin = $this->esAdmin($usuario);
        if (! $esAdmin) {
            if ($clinicIdScope === null || $clinicIdScope === '' || $id !== $clinicIdScope) {
                throw new ExcepcionNoEncontrada('Clinic not found');
            }
        }

        return $this->buscarPorId($id);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function create(array $datos): array
    {
        $id = isset($datos['id']) && is_string($datos['id']) && $datos['id'] !== ''
            ? $datos['id']
            : (string) Str::uuid();

        DB::table('clinics')->insert([
            'id' => $id,
            'name' => (string) $datos['name'],
            'address' => $datos['address'] ?? null,
            'phone' => $datos['phone'] ?? null,
            'email' => $datos['email'] ?? null,
        ]);

        return $this->buscarPorId($id);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function update(string $id, array $datos): array
    {
        $cambios = [];
        foreach (['name', 'address', 'phone', 'email'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }

        if ($cambios !== []) {
            DB::table('clinics')->where('id', $id)->update($cambios);
        }

        return $this->buscarPorId($id);
    }

    public function remove(string $id): void
    {
        $existe = DB::table('clinics')->where('id', $id)->exists();
        if (! $existe) {
            throw new ExcepcionNoEncontrada('Clinic not found');
        }

        DB::table('clinics')->where('id', $id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function buscarPorId(string $id): array
    {
        $fila = DB::table('clinics')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada('Clinic not found');
        }

        return $this->formatear($fila);
    }

    private function formatear(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'name' => (string) $fila->name,
            'address' => $fila->address ?? null,
            'phone' => $fila->phone ?? null,
            'email' => $fila->email ?? null,
        ];
    }

    private function esAdmin(?UsuarioAutenticado $usuario): bool
    {
        return $usuario !== null
            && in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true);
    }
}
