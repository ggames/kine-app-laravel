<?php

namespace App\Modulos\Personas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de aplicación para personas (réplica de PersonsService de NestJS). */
class PersonasService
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

        $query = DB::table('persons')->whereNull('archivedAt');

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER("firstName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER("lastName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER("documentId") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER("email") LIKE ?', [$patron]);
            });
        }

        $total = (clone $query)->count();

        $filas = $query
            ->orderBy('lastName')
            ->orderBy('firstName')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        $ids = $filas->pluck('id')->map(fn ($id): string => (string) $id)->all();

        $pacientes = $ids === []
            ? collect()
            : DB::table('patients')->whereIn('personId', $ids)->get()->keyBy('personId');
        $profesionales = $ids === []
            ? collect()
            : DB::table('professionals')->whereIn('personId', $ids)->get()->keyBy('personId');

        $datos = $filas->map(function (object $fila) use ($pacientes, $profesionales): array {
            $persona = $this->formatearPersona($fila);
            $paciente = $pacientes->get($fila->id);
            $profesional = $profesionales->get($fila->id);

            $persona['patient'] = $paciente ? $this->formatearRelacion($paciente) : null;
            $persona['professional'] = $profesional ? $this->formatearRelacion($profesional) : null;

            return $persona;
        })->all();

        $pageCount = max(1, (int) ceil($total / $limite));

        return [
            'data' => $datos,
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
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos): array
    {
        $documento = (string) $datos['documentId'];
        $existente = DB::table('persons')->where('documentId', $documento)->first();
        if ($existente) {
            throw new ExcepcionConflicto(
                "Person with document ID '{$documento}' already exists",
            );
        }

        $id = (string) Str::uuid();
        $ahora = now();

        DB::table('persons')->insert([
            'id' => $id,
            'firstName' => (string) $datos['firstName'],
            'lastName' => (string) $datos['lastName'],
            'documentId' => $documento,
            'birthDate' => $datos['birthDate'] ?? null,
            'gender' => $datos['gender'] ?? 'NOT_SPECIFIED',
            'phone' => $datos['phone'] ?? null,
            'email' => $datos['email'] ?? null,
            'address' => $datos['address'] ?? null,
            'emergencyContactName' => $datos['emergencyContactName'] ?? null,
            'emergencyContactPhone' => $datos['emergencyContactPhone'] ?? null,
            'archivedAt' => null,
            'archivedByUserId' => null,
            'userId' => null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        $fila = DB::table('persons')->where('id', $id)->first();

        return $fila ? $this->formatearPersona($fila) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id): array
    {
        $fila = DB::table('persons')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Person {$id} not found");
        }

        $persona = $this->formatearPersona($fila);

        $paciente = DB::table('patients')->where('personId', $id)->first();
        $profesional = DB::table('professionals')->where('personId', $id)->first();
        $usuario = $fila->userId
            ? DB::table('users')->where('id', $fila->userId)->first()
            : null;

        $persona['patient'] = $paciente ? $this->formatearRelacion($paciente) : null;
        $persona['professional'] = $profesional ? $this->formatearRelacion($profesional) : null;
        $persona['user'] = $usuario ? $this->formatearUsuario($usuario) : null;

        return $persona;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos): array
    {
        $fila = DB::table('persons')->where('id', $id)->whereNull('archivedAt')->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Person {$id} not found");
        }

        if (array_key_exists('documentId', $datos) && $datos['documentId'] !== $fila->documentId) {
            $existente = DB::table('persons')
                ->where('documentId', (string) $datos['documentId'])
                ->where('id', '!=', $id)
                ->first();
            if ($existente) {
                throw new ExcepcionConflicto(
                    "Person with document ID '{$datos['documentId']}' already exists",
                );
            }
        }

        $cols = [
            'firstName', 'lastName', 'documentId', 'birthDate', 'gender',
            'phone', 'email', 'address', 'emergencyContactName',
            'emergencyContactPhone',
        ];

        $cambios = [];
        foreach ($cols as $col) {
            if (array_key_exists($col, $datos)) {
                $cambios[$col] = $datos[$col];
            }
        }

        if ($cambios !== []) {
            $cambios['updatedAt'] = now();
            DB::table('persons')->where('id', $id)->update($cambios);
        }

        return $this->obtener($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function archivar(string $id, ?string $usuarioId = null): array
    {
        $fila = DB::table('persons')->where('id', $id)->whereNull('archivedAt')->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Person {$id} not found");
        }

        $ahora = now();
        DB::table('persons')->where('id', $id)->update([
            'archivedAt' => $ahora,
            'archivedByUserId' => $usuarioId,
            'updatedAt' => $ahora,
        ]);

        return $this->obtener($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function restaurar(string $id): array
    {
        $fila = DB::table('persons')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Person {$id} not found");
        }

        if ($fila->archivedAt === null) {
            throw new ExcepcionReglaDeNegocio("Person {$id} is not archived");
        }

        DB::table('persons')->where('id', $id)->update([
            'archivedAt' => null,
            'archivedByUserId' => null,
            'updatedAt' => now(),
        ]);

        return $this->obtener($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function eliminar(string $id, ?string $usuarioId = null): array
    {
        return $this->archivar($id, $usuarioId);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPersona(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'firstName' => $fila->firstName,
            'lastName' => $fila->lastName,
            'documentId' => $fila->documentId,
            'birthDate' => $fila->birthDate,
            'gender' => $fila->gender,
            'phone' => $fila->phone,
            'email' => $fila->email,
            'address' => $fila->address,
            'emergencyContactName' => $fila->emergencyContactName,
            'emergencyContactPhone' => $fila->emergencyContactPhone,
            'archivedAt' => $fila->archivedAt,
            'archivedByUserId' => $fila->archivedByUserId,
            'userId' => $fila->userId,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearRelacion(object $fila): array
    {
        $datos = (array) $fila;

        if (array_key_exists('roles', $datos) && is_string($datos['roles'])) {
            $datos['roles'] = $datos['roles'] === ''
                ? []
                : array_map('trim', explode(',', $datos['roles']));
        }

        return $datos;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearUsuario(object $fila): array
    {
        $roles = $fila->roles === null || $fila->roles === ''
            ? []
            : array_map('trim', explode(',', (string) $fila->roles));

        return [
            'id' => (string) $fila->id,
            'email' => $fila->email,
            'role' => $fila->role,
            'roles' => $roles,
            'status' => $fila->status,
            'clinicId' => $fila->clinicId,
            'createdAt' => $fila->createdAt,
        ];
    }
}
