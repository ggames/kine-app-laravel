<?php

namespace App\Modulos\Tratamientos\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\HistoriasClinicas\Aplicacion\Servicios\AutorizacionRegistroClinico;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de tratamientos (réplica de TreatmentsService de NestJS). */
class TratamientosService
{
    public function __construct(
        private readonly AutorizacionRegistroClinico $autorizacion,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $consulta
     * @return array<string, mixed>|array<int, array<string, mixed>>
     */
    public function listar(array $consulta, UsuarioAutenticado $usuario, ?string $clinicIdScope): array
    {
        $paginado = array_key_exists('page', $consulta) || array_key_exists('limit', $consulta);
        $pagina = max(1, (int) ($consulta['page'] ?? 1));
        $limite = max(1, min(100, (int) ($consulta['limit'] ?? 20)));

        $query = DB::table('treatments');
        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);

        if ($esAdmin) {
            if ($clinicIdScope !== null && $clinicIdScope !== '') {
                $query->where('clinicId', $clinicIdScope);
            }
        } else {
            $profesionalId = $this->autorizacion->obtenerProfesionalIdDeUsuario($usuario->userId);
            if ($profesionalId !== null) {
                $query->where('prescribingProfessionalId', $profesionalId);
                if ($clinicIdScope !== null && $clinicIdScope !== '') {
                    $query->where('clinicId', $clinicIdScope);
                }
            } elseif ($this->autorizacion->esPersonal($usuario)) {
                if ($clinicIdScope === null || $clinicIdScope === '') {
                    return $this->respuestaVacia($paginado, $pagina, $limite);
                }
                $query->where('clinicId', $clinicIdScope);
            } else {
                $pacienteId = $this->autorizacion->obtenerPacienteIdDeUsuario($usuario->userId);
                if ($pacienteId === null) {
                    return $this->respuestaVacia($paginado, $pagina, $limite);
                }
                $query->where('patientId', $pacienteId);
                if ($clinicIdScope !== null && $clinicIdScope !== '') {
                    $query->where('clinicId', $clinicIdScope);
                }
            }
        }

        $total = (clone $query)->count();

        $query->orderByDesc('createdAt');
        if ($paginado) {
            $query->offset(($pagina - 1) * $limite)->limit($limite);
        }

        $filas = $query->get();
        $datos = $this->formatearVarios($filas->all());

        if (! $paginado) {
            return $datos;
        }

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
    public function crear(array $datos, UsuarioAutenticado $usuario): array
    {
        $patientId = (string) $datos['patientId'];
        $this->autorizacion->asegurarEscritura($usuario, $patientId);

        $profesionalPropio = $this->autorizacion->obtenerProfesionalIdDeUsuario($usuario->userId);
        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);
        if (
            $profesionalPropio !== null
            && (string) $datos['professionalId'] !== $profesionalPropio
            && ! $esAdmin
        ) {
            throw new ExcepcionReglaDeNegocio(
                'No se puede crear un tratamiento a nombre de otro profesional',
            );
        }

        $clinicId = ! empty($datos['clinicId'])
            ? (string) $datos['clinicId']
            : ($this->autorizacion->clinicaDePaciente($patientId)
                ?? $this->autorizacion->clinicaPorDefecto());

        $startDate = array_key_exists('startDate', $datos) && ! empty($datos['startDate'])
            ? Carbon::parse((string) $datos['startDate'])->format('Y-m-d')
            : now()->format('Y-m-d');

        $id = (string) Str::uuid();
        $ahora = now();

        DB::table('treatments')->insert([
            'id' => $id,
            'description' => (string) $datos['description'],
            'totalSessions' => (int) $datos['totalSessions'],
            'patientId' => $patientId,
            'prescribingProfessionalId' => (string) $datos['professionalId'],
            'clinicId' => $clinicId,
            'status' => 'ACTIVE',
            'startDate' => $startDate,
            'endDate' => null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        $this->auditoria->registrar(
            EventoAuditoria::TREATMENT_CREATED,
            $usuario->userId,
            null,
            $clinicId,
            [
                'treatmentId' => $id,
                'patientId' => $patientId,
                'totalSessions' => (int) $datos['totalSessions'],
            ],
        );

        return $this->cargarDetalle($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('treatments')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Tratamiento {$id} no encontrado");
        }

        $patientId = $fila->patientId !== null ? (string) $fila->patientId : '';
        $this->autorizacion->asegurarAccesoPaciente($usuario, $patientId);

        return $this->formatear($fila);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function sesiones(string $id, UsuarioAutenticado $usuario): array
    {
        $this->obtener($id, $usuario);

        return DB::table('treatment_sessions')
            ->where('treatmentId', $id)
            ->orderBy('sessionNumber')
            ->get()
            ->map(fn (object $fila): array => [
                'id' => (string) $fila->id,
                'treatmentId' => (string) $fila->treatmentId,
                'appointmentId' => (string) $fila->appointmentId,
                'sessionNumber' => (int) $fila->sessionNumber,
                'status' => (string) $fila->status,
                'notes' => $fila->notes,
                'completedAt' => $fila->completedAt,
                'createdAt' => $fila->createdAt,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function cargarDetalle(string $id): array
    {
        $fila = DB::table('treatments')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Tratamiento {$id} no encontrado");
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<int, object>  $filas
     * @return array<int, array<string, mixed>>
     */
    private function formatearVarios(array $filas): array
    {
        if ($filas === []) {
            return [];
        }

        $patientIds = array_values(array_unique(array_filter(array_map(
            fn (object $f): string => (string) $f->patientId,
            $filas,
        ))));
        $professionalIds = array_values(array_unique(array_filter(array_map(
            fn (object $f): string => (string) $f->prescribingProfessionalId,
            $filas,
        ))));

        $pacientes = $this->cargarPacientes($patientIds);
        $profesionales = $this->cargarProfesionales($professionalIds);

        return array_map(
            fn (object $fila): array => $this->formatearConRelaciones($fila, $pacientes, $profesionales),
            $filas,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        $pacientes = $this->cargarPacientes([(string) $fila->patientId]);
        $profesionales = $this->cargarProfesionales([(string) $fila->prescribingProfessionalId]);

        return $this->formatearConRelaciones($fila, $pacientes, $profesionales);
    }

    /**
     * @param  array<string, array<string, mixed>>  $pacientes
     * @param  array<string, array<string, mixed>>  $profesionales
     * @return array<string, mixed>
     */
    private function formatearConRelaciones(object $fila, array $pacientes, array $profesionales): array
    {
        return [
            'id' => (string) $fila->id,
            'patientId' => $fila->patientId,
            'prescribingProfessionalId' => $fila->prescribingProfessionalId,
            'clinicId' => $fila->clinicId,
            'description' => $fila->description,
            'totalSessions' => (int) $fila->totalSessions,
            'status' => $fila->status,
            'startDate' => $fila->startDate,
            'endDate' => $fila->endDate,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
            'patient' => $pacientes[(string) $fila->patientId] ?? null,
            'prescribingProfessional' => $profesionales[(string) $fila->prescribingProfessionalId] ?? null,
        ];
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function cargarPacientes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $filas = DB::table('patients')
            ->whereIn('patients.id', $ids)
            ->get();

        $personas = $this->cargarPersonas(
            $filas->pluck('personId')->filter()->map(fn ($id): string => (string) $id)->all(),
        );

        $resultado = [];
        foreach ($filas as $fila) {
            $datos = (array) $fila;
            $datos['person'] = $personas[(string) $fila->personId] ?? null;
            $resultado[(string) $fila->id] = $datos;
        }

        return $resultado;
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function cargarProfesionales(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $filas = DB::table('professionals')->whereIn('id', $ids)->get();
        $personas = $this->cargarPersonas(
            $filas->pluck('personId')->filter()->map(fn ($id): string => (string) $id)->all(),
        );

        $resultado = [];
        foreach ($filas as $fila) {
            $datos = (array) $fila;
            $datos['isActive'] = (bool) $fila->isActive;
            $datos['person'] = $personas[(string) $fila->personId] ?? null;
            $resultado[(string) $fila->id] = $datos;
        }

        return $resultado;
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function cargarPersonas(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $resultado = [];
        foreach (DB::table('persons')->whereIn('id', $ids)->get() as $fila) {
            $resultado[(string) $fila->id] = [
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

        return $resultado;
    }

    /**
     * @return array<string, mixed>|array<int, array<string, mixed>>
     */
    private function respuestaVacia(bool $paginado, int $pagina, int $limite): array
    {
        if (! $paginado) {
            return [];
        }

        return [
            'data' => [],
            'meta' => [
                'page' => $pagina,
                'limit' => $limite,
                'total' => 0,
                'pageCount' => 1,
                'hasNext' => false,
                'hasPrevious' => $pagina > 1,
            ],
        ];
    }
}
