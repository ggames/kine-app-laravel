<?php

namespace App\Modulos\Profesionales\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de profesionales (réplica de ProfessionalsService de NestJS). */
class ProfesionalesService
{
    /**
     * @param  array<string, mixed>  $consulta
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function listarPublico(array $consulta, bool $incluirInactivos = false): array
    {
        $pagina = max(1, (int) ($consulta['page'] ?? 1));
        $limite = max(1, min(100, (int) ($consulta['limit'] ?? 20)));
        $busqueda = isset($consulta['search']) && is_string($consulta['search'])
            ? trim($consulta['search'])
            : '';

        $query = DB::table('professionals')
            ->join('persons', 'persons.id', '=', 'professionals.personId');

        if (! $incluirInactivos) {
            $query->where('professionals.isActive', true);
        }

        if (! empty($consulta['clinicId'])) {
            // Equivalente Laravel de DoctorScheduleTemplate: clínica del usuario
            // vinculado a la persona del profesional.
            $query->join('users', 'users.id', '=', 'persons.userId')
                ->where('users.clinicId', (string) $consulta['clinicId']);
        }

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER(persons."firstName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(persons."lastName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(professionals.specialty) LIKE ?', [$patron]);
            });
        }

        $total = (clone $query)->count();

        $filas = $query
            ->select([
                'professionals.id',
                'professionals.specialty',
                'persons.firstName',
                'persons.lastName',
            ])
            ->orderBy('persons.lastName')
            ->orderBy('persons.firstName')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        $datos = $filas->map(fn (object $fila): array => [
            'id' => (string) $fila->id,
            'firstName' => (string) ($fila->firstName ?? ''),
            'lastName' => (string) ($fila->lastName ?? ''),
            'specialty' => (string) $fila->specialty,
        ])->all();

        return ['data' => $datos, 'meta' => $this->meta($pagina, $limite, $total)];
    }

    /**
     * @param  array<string, mixed>  $consulta
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function listarAdmin(
        array $consulta,
        ?string $clinicIdScope,
        UsuarioAutenticado $usuario,
        bool $incluirInactivos = false,
    ): array {
        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);
        $clinicEfectiva = $esAdmin
            ? ($consulta['clinicId'] ?? $clinicIdScope)
            : $clinicIdScope;

        if (! $esAdmin && ($clinicEfectiva === null || $clinicEfectiva === '')) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $pagina = max(1, (int) ($consulta['page'] ?? 1));
        $limite = max(1, min(100, (int) ($consulta['limit'] ?? 20)));
        $busqueda = isset($consulta['search']) && is_string($consulta['search'])
            ? trim($consulta['search'])
            : '';

        $query = DB::table('professionals')
            ->join('persons', 'persons.id', '=', 'professionals.personId');

        if (! $incluirInactivos) {
            $query->where('professionals.isActive', true);
        }

        if ($clinicEfectiva !== null && $clinicEfectiva !== '') {
            $query->join('users', 'users.id', '=', 'persons.userId')
                ->where('users.clinicId', (string) $clinicEfectiva);
        }

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER(persons."firstName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(persons."lastName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(persons."documentId") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(professionals.specialty) LIKE ?', [$patron]);
            });
        }

        $total = (clone $query)->count();

        $filas = $query
            ->select('professionals.*')
            ->orderBy('persons.lastName')
            ->orderBy('persons.firstName')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        $personas = $this->personasPorIds(
            $filas->pluck('personId')->map(fn ($id): string => (string) $id)->all(),
        );

        $datos = $filas->map(function (object $fila) use ($personas): array {
            $persona = $personas->get($fila->personId);

            return $this->formatearProfesional($fila, $persona ? (object) $persona : null);
        })->all();

        return ['data' => $datos, 'meta' => $this->meta($pagina, $limite, $total)];
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerPublico(string $id): array
    {
        $fila = DB::table('professionals')
            ->join('persons', 'persons.id', '=', 'professionals.personId')
            ->where('professionals.id', $id)
            ->select([
                'professionals.id',
                'professionals.specialty',
                'persons.firstName',
                'persons.lastName',
            ])
            ->first();

        if (! $fila) {
            throw new ExcepcionNoEncontrada("Professional {$id} not found");
        }

        return [
            'id' => (string) $fila->id,
            'firstName' => (string) ($fila->firstName ?? ''),
            'lastName' => (string) ($fila->lastName ?? ''),
            'specialty' => (string) $fila->specialty,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerAdmin(string $id, ?string $clinicIdScope, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('professionals')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada('Professional not found');
        }

        $persona = DB::table('persons')->where('id', $fila->personId)->first();
        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);

        if (! $esAdmin) {
            $clinicDePersona = $persona ? $this->clinicaDePersona($persona) : null;
            if (
                $clinicIdScope === null || $clinicIdScope === ''
                || $clinicDePersona === null || $clinicDePersona !== $clinicIdScope
            ) {
                throw new ExcepcionNoEncontrada('Professional not found');
            }
        }

        return $this->formatearProfesional($fila, $persona, true);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, ?string $clinicId, UsuarioAutenticado $usuario): array
    {
        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);
        if (! $esAdmin && ($clinicId === null || $clinicId === '')) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $id = DB::transaction(function () use ($datos, $clinicId, $esAdmin): string {
            $persona = null;

            if (! empty($datos['personId'])) {
                $persona = DB::table('persons')->where('id', (string) $datos['personId'])->first();
                if (! $persona) {
                    throw new ExcepcionNoEncontrada(
                        "Person with id '{$datos['personId']}' not found",
                    );
                }
            }

            if (! $persona && ! empty($datos['documentId'])) {
                $persona = DB::table('persons')
                    ->where('documentId', (string) $datos['documentId'])
                    ->first();
            }

            if ($persona) {
                if (! $esAdmin && $this->clinicaDePersona($persona) !== $clinicId) {
                    throw new ExcepcionNoEncontrada('Resource not found');
                }
            } else {
                if (! $esAdmin) {
                    throw new ExcepcionNoEncontrada('Resource not found');
                }
                if (empty($datos['documentId'])) {
                    throw new ExcepcionReglaDeNegocio(
                        'documentId is required when creating a new professional without an existing Person record',
                    );
                }

                if (! empty($datos['email'])) {
                    $emailExistente = DB::table('persons')
                        ->where('email', (string) $datos['email'])
                        ->first();
                    if ($emailExistente) {
                        throw new ExcepcionConflicto(
                            "Person with email '{$datos['email']}' already exists",
                        );
                    }
                }

                $personaId = (string) Str::uuid();
                DB::table('persons')->insert([
                    'id' => $personaId,
                    'firstName' => (string) $datos['firstName'],
                    'lastName' => (string) $datos['lastName'],
                    'documentId' => (string) $datos['documentId'],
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
                    'createdAt' => now(),
                    'updatedAt' => now(),
                ]);
                $persona = DB::table('persons')->where('id', $personaId)->first();
            }

            $existente = DB::table('professionals')->where('personId', $persona->id)->first();
            if ($existente) {
                throw new ExcepcionConflicto('Professional already exists for this person');
            }

            $matricula = $this->normalizarMatricula($datos['licenseNumber'] ?? null);
            if ($matricula !== null) {
                $matriculaExistente = DB::table('professionals')
                    ->where('licenseNumber', $matricula)
                    ->first();
                if ($matriculaExistente) {
                    throw new ExcepcionConflicto("License number '{$matricula}' already exists");
                }
            }

            $profesionalId = (string) Str::uuid();
            DB::table('professionals')->insert([
                'id' => $profesionalId,
                'personId' => $persona->id,
                'specialty' => (string) $datos['specialty'],
                'licenseNumber' => $matricula,
                'isActive' => true,
                'deactivatedAt' => null,
                'createdAt' => now(),
                'updatedAt' => now(),
            ]);

            return $profesionalId;
        });

        $fila = DB::table('professionals')->where('id', $id)->first();
        $persona = DB::table('persons')->where('id', $fila->personId)->first();

        return $this->formatearProfesional($fila, $persona, true);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(
        string $id,
        array $datos,
        ?string $clinicIdScope,
        UsuarioAutenticado $usuario,
    ): array {
        $this->obtenerAdmin($id, $clinicIdScope, $usuario);

        DB::transaction(function () use ($id, $datos): void {
            $profesional = DB::table('professionals')->where('id', $id)->first();
            $persona = DB::table('persons')->where('id', $profesional->personId)->first();

            $actualizacionPersona = [];
            foreach (['firstName', 'lastName', 'documentId', 'email', 'phone', 'birthDate', 'gender', 'address', 'emergencyContactName', 'emergencyContactPhone'] as $campo) {
                if (array_key_exists($campo, $datos)) {
                    $actualizacionPersona[$campo] = $datos[$campo];
                }
            }

            if (array_key_exists('documentId', $actualizacionPersona)) {
                $documento = (string) $actualizacionPersona['documentId'];
                if ($documento !== (string) $persona->documentId) {
                    $existente = DB::table('persons')
                        ->where('documentId', $documento)
                        ->where('id', '!=', $persona->id)
                        ->first();
                    if ($existente) {
                        throw new ExcepcionConflicto(
                            "Person with document ID '{$documento}' already exists",
                        );
                    }
                }
            }

            if (array_key_exists('email', $actualizacionPersona) && $actualizacionPersona['email'] !== null) {
                $existente = DB::table('persons')
                    ->where('email', (string) $actualizacionPersona['email'])
                    ->where('id', '!=', $persona->id)
                    ->first();
                if ($existente) {
                    throw new ExcepcionConflicto(
                        "Person with email '{$actualizacionPersona['email']}' already exists",
                    );
                }
            }

            if ($actualizacionPersona !== []) {
                $actualizacionPersona['updatedAt'] = now();
                DB::table('persons')->where('id', $persona->id)->update($actualizacionPersona);
            }

            $actualizacionProfesional = [];
            foreach (['specialty', 'licenseNumber', 'isActive'] as $campo) {
                if (array_key_exists($campo, $datos)) {
                    $actualizacionProfesional[$campo] = $datos[$campo];
                }
            }

            if (array_key_exists('licenseNumber', $actualizacionProfesional)) {
                $actualizacionProfesional['licenseNumber'] = $this->normalizarMatricula(
                    $actualizacionProfesional['licenseNumber'],
                );
                $matricula = $actualizacionProfesional['licenseNumber'];
                if ($matricula !== null) {
                    $existente = DB::table('professionals')
                        ->where('licenseNumber', $matricula)
                        ->where('id', '!=', $id)
                        ->first();
                    if ($existente) {
                        throw new ExcepcionConflicto("License number '{$matricula}' already exists");
                    }
                }
            }

            if (array_key_exists('isActive', $datos)) {
                $activo = (bool) $datos['isActive'];
                $actualizacionProfesional['isActive'] = $activo;
                if ($activo === false && $profesional->deactivatedAt === null) {
                    $actualizacionProfesional['deactivatedAt'] = now();
                }
                if ($activo === true) {
                    $actualizacionProfesional['deactivatedAt'] = null;
                }
            }

            if ($actualizacionProfesional !== []) {
                $actualizacionProfesional['updatedAt'] = now();
                DB::table('professionals')->where('id', $id)->update($actualizacionProfesional);
            }
        });

        $fila = DB::table('professionals')->where('id', $id)->first();
        $persona = DB::table('persons')->where('id', $fila->personId)->first();

        return $this->formatearProfesional($fila, $persona, false);
    }

    /**
     * @return array<string, mixed>
     */
    public function desactivar(string $id, ?string $clinicIdScope, UsuarioAutenticado $usuario): array
    {
        return $this->actualizar($id, ['isActive' => false], $clinicIdScope, $usuario);
    }

    /**
     * @return array<string, mixed>
     */
    public function reactivar(string $id, ?string $clinicIdScope, UsuarioAutenticado $usuario): array
    {
        return $this->actualizar($id, ['isActive' => true], $clinicIdScope, $usuario);
    }

    private function clinicaDePersona(object $persona): ?string
    {
        if (empty($persona->userId)) {
            return null;
        }

        $clinicId = DB::table('users')->where('id', $persona->userId)->value('clinicId');

        return $clinicId !== null && $clinicId !== '' ? (string) $clinicId : null;
    }

    /**
     * @param  array<int, string>  $ids
     * @return \Illuminate\Support\Collection<string, object>
     */
    private function personasPorIds(array $ids): \Illuminate\Support\Collection
    {
        if ($ids === []) {
            return collect();
        }

        return DB::table('persons')
            ->whereIn('id', $ids)
            ->get()
            ->mapWithKeys(fn (object $fila): array => [(string) $fila->id => $fila]);
    }

    private function normalizarMatricula(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearProfesional(object $fila, ?object $persona, bool $incluirUsuario = false): array
    {
        return [
            'id' => (string) $fila->id,
            'personId' => (string) $fila->personId,
            'specialty' => (string) $fila->specialty,
            'licenseNumber' => $fila->licenseNumber,
            'isActive' => (bool) $fila->isActive,
            'deactivatedAt' => $fila->deactivatedAt,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
            'person' => $persona ? $this->formatearPersona($persona, $incluirUsuario) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPersona(object $persona, bool $incluirUsuario = false): array
    {
        $datos = [
            'id' => (string) $persona->id,
            'firstName' => $persona->firstName,
            'lastName' => $persona->lastName,
            'documentId' => $persona->documentId,
            'birthDate' => $persona->birthDate,
            'gender' => $persona->gender,
            'phone' => $persona->phone,
            'email' => $persona->email,
            'address' => $persona->address,
            'emergencyContactName' => $persona->emergencyContactName,
            'emergencyContactPhone' => $persona->emergencyContactPhone,
            'archivedAt' => $persona->archivedAt,
            'archivedByUserId' => $persona->archivedByUserId,
            'userId' => $persona->userId,
            'createdAt' => $persona->createdAt,
            'updatedAt' => $persona->updatedAt,
        ];

        if ($incluirUsuario && ! empty($persona->userId)) {
            $usuario = DB::table('users')->where('id', $persona->userId)->first();
            if ($usuario) {
                $roles = $usuario->roles === null || $usuario->roles === ''
                    ? []
                    : array_map('trim', explode(',', (string) $usuario->roles));
                $datos['user'] = [
                    'id' => (string) $usuario->id,
                    'email' => $usuario->email,
                    'role' => $usuario->role,
                    'roles' => $roles,
                    'status' => $usuario->status,
                    'clinicId' => $usuario->clinicId,
                    'createdAt' => $usuario->createdAt,
                ];
            }
        }

        return $datos;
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
