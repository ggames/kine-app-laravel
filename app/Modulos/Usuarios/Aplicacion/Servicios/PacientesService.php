<?php

namespace App\Modulos\Usuarios\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de aplicación de pacientes (réplica de PatientsService). */
class PacientesService
{
    /**
     * @param  array<string, mixed>  $consulta
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(array $consulta, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        if (! $this->esAdmin($usuario) && ($clinicIdScope === null || $clinicIdScope === '')) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $pagina = max(1, (int) ($consulta['page'] ?? 1));
        $limite = max(1, min(100, (int) ($consulta['limit'] ?? 20)));
        $busqueda = isset($consulta['search']) && is_string($consulta['search'])
            ? trim($consulta['search'])
            : '';

        $query = DB::table('patients')
            ->leftJoin('persons', 'persons.id', '=', 'patients.personId')
            ->whereNull('patients.archivedAt');

        if ($clinicIdScope !== null && $clinicIdScope !== '') {
            $query->where('patients.clinicId', $clinicIdScope);
        }

        if ($busqueda !== '') {
            $patron = '%'.mb_strtolower($busqueda).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER(persons."firstName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(persons."lastName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(persons."documentId") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(persons."email") LIKE ?', [$patron]);
            });
        }

        $total = (clone $query)->count();

        $filas = $query
            ->select($this->columnasPaciente())
            ->orderBy('persons.lastName')
            ->orderBy('persons.firstName')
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
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $esAdmin = $this->esAdmin($usuario);
        $clinicTarget = $clinicIdScope !== null && $clinicIdScope !== ''
            ? $clinicIdScope
            : ($esAdmin ? ($datos['clinicId'] ?? null) : null);

        if (! $esAdmin && ($clinicTarget === null || $clinicTarget === '')) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $pacienteId = DB::transaction(function () use ($datos, $clinicTarget): string {
            $persona = null;

            if (! empty($datos['personId'])) {
                $persona = DB::table('persons')->where('id', (string) $datos['personId'])->first();
            }
            if (! $persona && ! empty($datos['documentId'])) {
                $persona = DB::table('persons')->where('documentId', (string) $datos['documentId'])->first();
            }

            if (! $persona) {
                $personaId = (string) Str::uuid();
                DB::table('persons')->insert([
                    'id' => $personaId,
                    'firstName' => (string) ($datos['firstName'] ?? ''),
                    'lastName' => (string) ($datos['lastName'] ?? ''),
                    'documentId' => (string) ($datos['documentId'] ?? ''),
                    'birthDate' => $datos['birthDate'] ?? null,
                    'gender' => (string) ($datos['gender'] ?? 'NOT_SPECIFIED'),
                    'phone' => $datos['phone'] ?? null,
                    'email' => $datos['email'] ?? null,
                    'address' => $datos['address'] ?? null,
                    'emergencyContactName' => $datos['emergencyContactName'] ?? null,
                    'emergencyContactPhone' => $datos['emergencyContactPhone'] ?? null,
                    'createdAt' => now(),
                    'updatedAt' => now(),
                ]);
                $persona = DB::table('persons')->where('id', $personaId)->first();
            }

            $pacienteId = (string) Str::uuid();
            DB::table('patients')->insert([
                'id' => $pacienteId,
                'personId' => (string) $persona->id,
                'healthInsuranceId' => $datos['healthInsuranceId'] ?? null,
                'obraSocialId' => $datos['obraSocialId'] ?? null,
                'prepagaId' => $datos['prepagaId'] ?? null,
                'clinicId' => $clinicTarget !== '' ? $clinicTarget : null,
                'nroAfiliado' => $datos['nroAfiliado'] ?? null,
                'createdAt' => now(),
                'updatedAt' => now(),
            ]);

            return $pacienteId;
        });

        return $this->obtener($pacienteId, $usuario, $clinicTarget);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $fila = $this->filaPaciente($id, true);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }

        $paciente = $this->formatear($fila);
        $this->asegurarAccesoClinica($paciente, $clinicIdScope, $usuario, $id);

        return $paciente;
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerArchivado(string $id, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $fila = $this->filaPaciente($id, false);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }

        $paciente = $this->formatear($fila);
        $this->asegurarAccesoClinica($paciente, $clinicIdScope, $usuario, $id);

        return $paciente;
    }

    /**
     * @return array<string, mixed>
     */
    public function buscarPorUsuario(string $userId): array
    {
        $persona = DB::table('persons')->where('userId', $userId)->first();
        if (! $persona) {
            throw new ExcepcionNoEncontrada('Perfil de paciente no encontrado');
        }

        $fila = DB::table('patients')
            ->leftJoin('persons', 'persons.id', '=', 'patients.personId')
            ->where('patients.personId', $persona->id)
            ->whereNull('patients.archivedAt')
            ->select($this->columnasPaciente())
            ->first();

        if (! $fila) {
            throw new ExcepcionNoEncontrada('Perfil de paciente no encontrado');
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $paciente = $this->obtener($id, $usuario, $clinicIdScope);
        $personId = (string) $paciente['personId'];

        $personaCambios = [];
        foreach ([
            'firstName', 'lastName', 'birthDate', 'gender', 'phone', 'email',
            'address', 'emergencyContactName', 'emergencyContactPhone',
        ] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $personaCambios[$campo] = $datos[$campo];
            }
        }

        if (array_key_exists('documentId', $datos)) {
            $existente = DB::table('persons')->where('documentId', (string) $datos['documentId'])->first();
            if ($existente && (string) $existente->id !== $personId) {
                throw new ExcepcionConflicto(
                    "Person with document ID '{$datos['documentId']}' already exists",
                );
            }
            $personaCambios['documentId'] = $datos['documentId'];
        }

        if ($personaCambios !== []) {
            $personaCambios['updatedAt'] = now();
            DB::table('persons')->where('id', $personId)->update($personaCambios);
        }

        $pacienteCambios = [];
        foreach (['healthInsuranceId', 'obraSocialId', 'prepagaId', 'nroAfiliado'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $pacienteCambios[$campo] = $datos[$campo];
            }
        }

        if ($pacienteCambios !== []) {
            $pacienteCambios['updatedAt'] = now();
            DB::table('patients')->where('id', $id)->whereNull('archivedAt')->update($pacienteCambios);
        }

        return $this->obtener($id, $usuario, $clinicIdScope);
    }

    /**
     * @return array<string, mixed>
     */
    public function archivar(string $id, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $paciente = $this->obtener($id, $usuario, $clinicIdScope);

        DB::transaction(function () use ($id, $paciente, $usuario): void {
            $ahora = now();
            DB::table('patients')
                ->where('id', $id)
                ->whereNull('archivedAt')
                ->update([
                    'archivedAt' => $ahora,
                    'archivedByUserId' => $usuario->userId,
                    'updatedAt' => $ahora,
                ]);
            DB::table('persons')
                ->where('id', (string) $paciente['personId'])
                ->update([
                    'archivedAt' => $ahora,
                    'archivedByUserId' => $usuario->userId,
                    'updatedAt' => $ahora,
                ]);
        });

        return $this->obtenerArchivado($id, $usuario, $clinicIdScope);
    }

    /**
     * @return array<string, mixed>
     */
    public function restaurar(string $id, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $paciente = $this->obtenerArchivado($id, $usuario, $clinicIdScope);

        if ($paciente['archivedAt'] === null) {
            throw new ExcepcionReglaDeNegocio("Patient {$id} is not archived");
        }

        DB::transaction(function () use ($id, $paciente): void {
            $ahora = now();
            DB::table('patients')
                ->where('id', $id)
                ->update([
                    'archivedAt' => null,
                    'archivedByUserId' => null,
                    'updatedAt' => $ahora,
                ]);
            DB::table('persons')
                ->where('id', (string) $paciente['personId'])
                ->update([
                    'archivedAt' => null,
                    'archivedByUserId' => null,
                    'updatedAt' => $ahora,
                ]);
        });

        return $this->obtener($id, $usuario, $clinicIdScope);
    }

    /**
     * @param  array<string, mixed>  $paciente
     */
    private function asegurarAccesoClinica(
        array $paciente,
        ?string $clinicIdScope,
        UsuarioAutenticado $usuario,
        string $id,
    ): void {
        if ($this->esAdmin($usuario)) {
            return;
        }

        if ($clinicIdScope === null || $clinicIdScope === '' || $paciente['clinicId'] !== $clinicIdScope) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }
    }

    private function filaPaciente(string $id, bool $soloActivo): ?object
    {
        $query = DB::table('patients')
            ->leftJoin('persons', 'persons.id', '=', 'patients.personId')
            ->where('patients.id', $id)
            ->select($this->columnasPaciente());

        if ($soloActivo) {
            $query->whereNull('patients.archivedAt');
        }

        return $query->first();
    }

    /**
     * @return array<int, string>
     */
    private function columnasPaciente(): array
    {
        return [
            'patients.*',
            'persons.firstName',
            'persons.lastName',
            'persons.documentId',
            'persons.birthDate',
            'persons.gender',
            'persons.phone',
            'persons.email',
            'persons.address',
            'persons.emergencyContactName',
            'persons.emergencyContactPhone',
            'persons.archivedAt as personArchivedAt',
            'persons.archivedByUserId as personArchivedByUserId',
            'persons.userId as personUserId',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        $personId = (string) $fila->personId;

        return [
            'id' => (string) $fila->id,
            'personId' => $personId,
            'healthInsuranceId' => $fila->healthInsuranceId ?? null,
            'obraSocialId' => $fila->obraSocialId ?? null,
            'prepagaId' => $fila->prepagaId ?? null,
            'clinicId' => $fila->clinicId ?? null,
            'nroAfiliado' => $fila->nroAfiliado ?? null,
            'archivedAt' => $fila->archivedAt ?? null,
            'archivedByUserId' => $fila->archivedByUserId ?? null,
            'createdAt' => $fila->createdAt ?? null,
            'updatedAt' => $fila->updatedAt ?? null,
            'person' => [
                'id' => $personId,
                'firstName' => $fila->firstName ?? null,
                'lastName' => $fila->lastName ?? null,
                'documentId' => $fila->documentId ?? null,
                'birthDate' => $fila->birthDate ?? null,
                'gender' => $fila->gender ?? null,
                'phone' => $fila->phone ?? null,
                'email' => $fila->email ?? null,
                'address' => $fila->address ?? null,
                'emergencyContactName' => $fila->emergencyContactName ?? null,
                'emergencyContactPhone' => $fila->emergencyContactPhone ?? null,
                'archivedAt' => $fila->personArchivedAt ?? null,
                'archivedByUserId' => $fila->personArchivedByUserId ?? null,
                'userId' => $fila->personUserId ?? null,
            ],
        ];
    }

    private function esAdmin(UsuarioAutenticado $usuario): bool
    {
        return in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true);
    }
}
