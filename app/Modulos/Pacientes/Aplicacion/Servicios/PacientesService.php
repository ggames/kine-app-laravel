<?php

namespace App\Modulos\Pacientes\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PacientesService
{
    public function __construct(private readonly ServicioAuditoria $auditoria)
    {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, bool $esAdmin, ?string $clinicIdScope, ?string $actorUserId): array
    {
        $targetClinicId = $clinicIdScope ?? ($esAdmin ? ($datos['clinicId'] ?? null) : null);
        if (! $esAdmin && ! $targetClinicId) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $resultado = DB::transaction(function () use ($datos, $targetClinicId): array {
            $persona = $this->resolverPersonaParaCrear($datos);

            $id = (string) Str::uuid();
            $ahora = now();
            DB::table('patients')->insert([
                'id' => $id,
                'personId' => $persona->id,
                'obraSocialId' => $this->vacioANull($datos['obraSocialId'] ?? null),
                'prepagaId' => $this->vacioANull($datos['prepagaId'] ?? null),
                'healthInsuranceId' => $this->vacioANull($datos['healthInsuranceId'] ?? null),
                'clinicId' => $this->vacioANull($targetClinicId),
                'nroAfiliado' => $this->vacioANull($datos['nroAfiliado'] ?? null),
                'archivedAt' => null,
                'archivedByUserId' => null,
                'createdAt' => $ahora,
                'updatedAt' => $ahora,
            ]);

            return $this->obtenerFilaPaciente($id);
        });

        $this->auditoria->registrar(
            EventoAuditoria::PATIENT_REGISTERED,
            $actorUserId,
            null,
            $resultado['clinicId'] ?? null,
            [
                'patientId' => $resultado['id'],
                'personId' => $resultado['personId'],
                'clinicId' => $resultado['clinicId'],
            ],
        );

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $consulta
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(array $consulta, bool $esAdmin, ?string $clinicIdScope): array
    {
        if (! $esAdmin && ! $clinicIdScope) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $page = max(1, (int) ($consulta['page'] ?? 1));
        $limit = max(1, min(100, (int) ($consulta['limit'] ?? 20)));
        $search = isset($consulta['search']) && is_string($consulta['search']) ? trim($consulta['search']) : '';

        $query = DB::table('patients as patient')
            ->leftJoin('persons as person', 'person.id', '=', 'patient.personId')
            ->leftJoin('medical_histories as medicalHistory', 'medicalHistory.patientId', '=', 'patient.id')
            ->whereNull('patient.archivedAt');

        if (is_string($clinicIdScope) && $clinicIdScope !== '') {
            $query->where('patient.clinicId', $clinicIdScope);
        }

        if ($search !== '') {
            $patron = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($patron): void {
                $q->whereRaw('LOWER(person."firstName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(person."lastName") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(person."documentId") LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(person."email") LIKE ?', [$patron]);
            });
        }

        $total = (clone $query)->count();
        $filas = $query
            ->orderBy('person.lastName')
            ->orderBy('person.firstName')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get([
                'patient.*',
                'person.id as person_id_rel',
                'person.firstName as person_firstName',
                'person.lastName as person_lastName',
                'person.documentId as person_documentId',
                'person.birthDate as person_birthDate',
                'person.gender as person_gender',
                'person.phone as person_phone',
                'person.email as person_email',
                'person.address as person_address',
                'person.emergencyContactName as person_emergencyContactName',
                'person.emergencyContactPhone as person_emergencyContactPhone',
                'person.archivedAt as person_archivedAt',
                'person.archivedByUserId as person_archivedByUserId',
                'person.userId as person_userId',
                'person.createdAt as person_createdAt',
                'person.updatedAt as person_updatedAt',
                'medicalHistory.id as mh_id',
                'medicalHistory.patientId as mh_patientId',
                'medicalHistory.createdAt as mh_createdAt',
                'medicalHistory.updatedAt as mh_updatedAt',
            ]);

        $data = $filas->map(fn (object $fila): array => $this->formatearPacienteListado($fila))->all();
        $pageCount = max(1, (int) ceil($total / $limit));

        return [
            'data' => $data,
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
    public function obtener(string $id, bool $esAdmin, ?string $clinicIdScope): array
    {
        $fila = $this->buscarConRelaciones($id, true);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }
        $this->assertAccesoClinica($fila, $esAdmin, $clinicIdScope, $id);

        return $this->formatearPacienteDetalle($fila);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerMio(string $userId): array
    {
        $persona = DB::table('persons')->where('userId', $userId)->first();
        if (! $persona) {
            throw new ExcepcionNoEncontrada('Perfil de paciente no encontrado');
        }

        $fila = DB::table('patients')->where('personId', $persona->id)->whereNull('archivedAt')->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada('Perfil de paciente no encontrado');
        }

        return $this->obtener((string) $fila->id, true, null);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerArchivado(string $id, bool $esAdmin, ?string $clinicIdScope): array
    {
        $fila = $this->buscarConRelaciones($id, false);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }
        $this->assertAccesoClinica($fila, $esAdmin, $clinicIdScope, $id);

        return $this->formatearPacienteDetalle($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos, bool $esAdmin, ?string $clinicIdScope): array
    {
        $paciente = $this->obtenerFilaActiva($id, $esAdmin, $clinicIdScope);

        DB::transaction(function () use ($paciente, $datos): void {
            $cambiosPersona = [];
            foreach (['firstName', 'lastName', 'birthDate', 'gender', 'phone', 'email', 'address', 'emergencyContactName', 'emergencyContactPhone'] as $campo) {
                if (array_key_exists($campo, $datos)) {
                    $cambiosPersona[$campo] = $this->vacioANull($datos[$campo]);
                }
            }

            if (array_key_exists('documentId', $datos)) {
                $existente = DB::table('persons')->where('documentId', (string) $datos['documentId'])->first();
                if ($existente && (string) $existente->id !== (string) $paciente->personId) {
                    throw new ExcepcionConflicto("Person with document ID '{$datos['documentId']}' already exists");
                }
                $cambiosPersona['documentId'] = $datos['documentId'];
            }

            if ($cambiosPersona !== []) {
                $cambiosPersona['updatedAt'] = now();
                DB::table('persons')->where('id', $paciente->personId)->update($cambiosPersona);
            }

            $cambiosPaciente = [];
            foreach (['healthInsuranceId', 'obraSocialId', 'prepagaId', 'nroAfiliado'] as $campo) {
                if (array_key_exists($campo, $datos)) {
                    $cambiosPaciente[$campo] = $this->vacioANull($datos[$campo]);
                }
            }
            if ($cambiosPaciente !== []) {
                $cambiosPaciente['updatedAt'] = now();
                DB::table('patients')->where('id', $paciente->id)->whereNull('archivedAt')->update($cambiosPaciente);
            }
        });

        return $this->obtener($id, $esAdmin, $clinicIdScope);
    }

    /**
     * @return array<string, mixed>
     */
    public function archivar(string $id, bool $esAdmin, ?string $clinicIdScope, ?string $actorUserId): array
    {
        $paciente = $this->obtenerFilaActiva($id, $esAdmin, $clinicIdScope);
        $ahora = now();

        DB::transaction(function () use ($paciente, $ahora, $actorUserId): void {
            DB::table('patients')->where('id', $paciente->id)->whereNull('archivedAt')->update([
                'archivedAt' => $ahora,
                'archivedByUserId' => $actorUserId,
                'updatedAt' => $ahora,
            ]);
            DB::table('persons')->where('id', $paciente->personId)->update([
                'archivedAt' => $ahora,
                'archivedByUserId' => $actorUserId,
                'updatedAt' => $ahora,
            ]);
        });

        return $this->obtenerArchivado($id, $esAdmin, $clinicIdScope);
    }

    /**
     * @return array<string, mixed>
     */
    public function restaurar(string $id, bool $esAdmin, ?string $clinicIdScope): array
    {
        $fila = $this->buscarConRelaciones($id, false);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }
        $this->assertAccesoClinica($fila, $esAdmin, $clinicIdScope, $id);
        if ($fila->archivedAt === null) {
            throw new ExcepcionReglaDeNegocio("Patient {$id} is not archived");
        }

        DB::transaction(function () use ($fila): void {
            DB::table('patients')->where('id', $fila->id)->update([
                'archivedAt' => null,
                'archivedByUserId' => null,
                'updatedAt' => now(),
            ]);
            DB::table('persons')->where('id', $fila->personId)->update([
                'archivedAt' => null,
                'archivedByUserId' => null,
                'updatedAt' => now(),
            ]);
        });

        return $this->obtener($id, $esAdmin, $clinicIdScope);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverPersonaParaCrear(array $datos): object
    {
        $persona = null;
        if (isset($datos['personId']) && is_string($datos['personId']) && $datos['personId'] !== '') {
            $persona = DB::table('persons')->where('id', $datos['personId'])->first();
        }
        if (! $persona && isset($datos['documentId'])) {
            $persona = DB::table('persons')->where('documentId', (string) $datos['documentId'])->first();
        }
        if ($persona) {
            $existente = DB::table('patients')->where('personId', $persona->id)->first();
            if ($existente) {
                throw new ExcepcionConflicto('Ya existe un paciente para esta persona.');
            }

            return $persona;
        }

        $id = (string) Str::uuid();
        $ahora = now();
        DB::table('persons')->insert([
            'id' => $id,
            'firstName' => (string) $datos['firstName'],
            'lastName' => (string) $datos['lastName'],
            'documentId' => (string) $datos['documentId'],
            'birthDate' => $this->vacioANull($datos['birthDate'] ?? null),
            'gender' => $this->vacioANull($datos['gender'] ?? null) ?? 'NOT_SPECIFIED',
            'phone' => $this->vacioANull($datos['phone'] ?? null),
            'email' => $this->vacioANull($datos['email'] ?? null),
            'address' => $this->vacioANull($datos['address'] ?? null),
            'emergencyContactName' => $this->vacioANull($datos['emergencyContactName'] ?? null),
            'emergencyContactPhone' => $this->vacioANull($datos['emergencyContactPhone'] ?? null),
            'archivedAt' => null,
            'archivedByUserId' => null,
            'userId' => null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        $creada = DB::table('persons')->where('id', $id)->first();
        if (! $creada) {
            throw new ExcepcionReglaDeNegocio('No se pudo crear la persona del paciente.');
        }

        return $creada;
    }

    private function obtenerFilaActiva(string $id, bool $esAdmin, ?string $clinicIdScope): object
    {
        $fila = DB::table('patients')->where('id', $id)->whereNull('archivedAt')->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }
        $this->assertAccesoClinica($fila, $esAdmin, $clinicIdScope, $id);

        return $fila;
    }

    private function buscarConRelaciones(string $id, bool $soloActivos): ?object
    {
        $q = DB::table('patients as patient')
            ->leftJoin('persons as person', 'person.id', '=', 'patient.personId')
            ->leftJoin('medical_histories as medicalHistory', 'medicalHistory.patientId', '=', 'patient.id')
            ->where('patient.id', $id);
        if ($soloActivos) {
            $q->whereNull('patient.archivedAt');
        }

        return $q->get([
            'patient.*',
            'person.id as person_id_rel',
            'person.firstName as person_firstName',
            'person.lastName as person_lastName',
            'person.documentId as person_documentId',
            'person.birthDate as person_birthDate',
            'person.gender as person_gender',
            'person.phone as person_phone',
            'person.email as person_email',
            'person.address as person_address',
            'person.emergencyContactName as person_emergencyContactName',
            'person.emergencyContactPhone as person_emergencyContactPhone',
            'person.archivedAt as person_archivedAt',
            'person.archivedByUserId as person_archivedByUserId',
            'person.userId as person_userId',
            'person.createdAt as person_createdAt',
            'person.updatedAt as person_updatedAt',
            'medicalHistory.id as mh_id',
            'medicalHistory.patientId as mh_patientId',
            'medicalHistory.createdAt as mh_createdAt',
            'medicalHistory.updatedAt as mh_updatedAt',
        ])->first();
    }

    private function assertAccesoClinica(object $fila, bool $esAdmin, ?string $clinicIdScope, string $id): void
    {
        if ($esAdmin) {
            return;
        }
        if (! $clinicIdScope || (string) ($fila->clinicId ?? '') !== $clinicIdScope) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenerFilaPaciente(string $id): array
    {
        $fila = $this->buscarConRelaciones($id, false);
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Patient {$id} not found");
        }

        return $this->formatearPacienteDetalle($fila);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPersona(object $fila): array
    {
        return [
            'id' => (string) $fila->person_id_rel,
            'firstName' => $fila->person_firstName,
            'lastName' => $fila->person_lastName,
            'documentId' => $fila->person_documentId,
            'birthDate' => $fila->person_birthDate,
            'gender' => $fila->person_gender,
            'phone' => $fila->person_phone,
            'email' => $fila->person_email,
            'address' => $fila->person_address,
            'emergencyContactName' => $fila->person_emergencyContactName,
            'emergencyContactPhone' => $fila->person_emergencyContactPhone,
            'archivedAt' => $fila->person_archivedAt,
            'archivedByUserId' => $fila->person_archivedByUserId,
            'userId' => $fila->person_userId,
            'createdAt' => $fila->person_createdAt,
            'updatedAt' => $fila->person_updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatearMedicalHistory(object $fila): ?array
    {
        if (! isset($fila->mh_id) || $fila->mh_id === null) {
            return null;
        }

        return [
            'id' => (string) $fila->mh_id,
            'patientId' => (string) $fila->mh_patientId,
            'createdAt' => $fila->mh_createdAt,
            'updatedAt' => $fila->mh_updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPacienteListado(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'personId' => (string) $fila->personId,
            'person' => $this->formatearPersona($fila),
            'medicalHistory' => $this->formatearMedicalHistory($fila),
            'archivedAt' => $fila->archivedAt,
            'archivedByUserId' => $fila->archivedByUserId,
            'obraSocialId' => $fila->obraSocialId,
            'prepagaId' => $fila->prepagaId,
            'healthInsuranceId' => $fila->healthInsuranceId,
            'clinicId' => $fila->clinicId,
            'nroAfiliado' => $fila->nroAfiliado,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPacienteDetalle(object $fila): array
    {
        return $this->formatearPacienteListado($fila);
    }

    private function vacioANull(mixed $valor): mixed
    {
        return is_string($valor) && trim($valor) === '' ? null : $valor;
    }
}
