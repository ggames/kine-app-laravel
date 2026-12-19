<?php

namespace App\Modulos\Citas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Citas\Dominio\Entidades\Cita;
use App\Modulos\Citas\Dominio\Excepciones\ExcepcionCapacidadTurnoExcedida;
use App\Modulos\Citas\Dominio\Excepciones\ExcepcionCitaDiariaDuplicada;
use App\Modulos\Citas\Dominio\Valores\EstadoCita;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servicio de aplicación de citas (réplica de AppointmentsService +
 * casos de uso de appointments en NestJS).
 */
class CitasService
{
    public function __construct(
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, UsuarioAutenticado $usuario): array
    {
        $contexto = $this->prepararContextoCreacion($datos, $usuario);
        $patientId = $contexto['patientId'];
        $clinicId = $contexto['clinicId'];
        $timeSlotId = (string) ($datos['timeSlotId'] ?? '');
        $professionalIdSolicitado = isset($datos['professionalId']) ? (string) $datos['professionalId'] : null;
        $treatmentId = isset($datos['treatmentId']) && $datos['treatmentId'] !== '' ? (string) $datos['treatmentId'] : null;
        $notes = isset($datos['notes']) ? (string) $datos['notes'] : null;

        $id = DB::transaction(function () use (
            $clinicId,
            $patientId,
            $timeSlotId,
            $professionalIdSolicitado,
            $treatmentId,
            $notes,
            $usuario,
        ): string {
            if ($clinicId === '') {
                throw new ExcepcionReglaDeNegocio('clinicId is required');
            }

            $slot = DB::table('time_slots')->where('id', $timeSlotId)->lockForUpdate()->first();
            if (! $slot) {
                throw new ExcepcionNoEncontrada("El turno con ID {$timeSlotId} no existe");
            }

            $slotProfessionalId = isset($slot->professional_id) ? (string) $slot->professional_id : '';
            if ($slotProfessionalId === '') {
                throw new ExcepcionReglaDeNegocio('No se pudo determinar el profesional para el turno');
            }

            if ($professionalIdSolicitado !== null && $professionalIdSolicitado !== $slotProfessionalId) {
                throw new ExcepcionReglaDeNegocio('El profesional indicado no coincide con el profesional del turno');
            }

            $professionalId = $slotProfessionalId;
            $this->asegurarConsistenciaClinica($patientId, $professionalId, (string) $slot->id, $clinicId, $treatmentId);

            $inicio = $this->inicioSlot($slot);
            if ($inicio !== null && $inicio->getTimestamp() < time() && ! $this->esStaff($usuario)) {
                throw new ExcepcionReglaDeNegocio(
                    'No se pueden reservar turnos en fechas u horas pasadas. Seleccione un horario futuro.',
                );
            }

            $fecha = (string) ($slot->date ?? '');
            if ($fecha !== '' && $this->tieneCitaActivaEnFecha($patientId, $fecha)) {
                throw new ExcepcionCitaDiariaDuplicada($fecha);
            }

            if (in_array((string) $slot->status, ['BLOCKED', 'EXPIRED'], true)) {
                throw new ExcepcionCapacidadTurnoExcedida('El turno solicitado se encuentra bloqueado o expirado');
            }

            $capacidad = max(1, (int) ($slot->capacity ?? 1));
            $activas = $this->contarActivasEnSlot((string) $slot->id);
            if ($activas >= $capacidad) {
                throw new ExcepcionCapacidadTurnoExcedida(
                    "El turno solicitado alcanzó su capacidad máxima ({$capacidad})",
                );
            }

            $this->validarCapacidadCompartida($slot, $capacidad);

            $cita = Cita::crearNueva(
                id: (string) Str::uuid(),
                patientId: $patientId,
                professionalId: $professionalId,
                timeSlotId: (string) $slot->id,
                clinicId: $clinicId,
                treatmentId: $treatmentId,
                notes: $notes,
            );

            $this->insertarCita($cita);
            $this->recalcularSlot((string) $slot->id);

            return $cita->id;
        });

        return $this->obtener($id, $usuario);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function listar(array $filtros, UsuarioAutenticado $usuario, ?string $clinicIdScope = null): array
    {
        $pagina = max(1, (int) ($filtros['page'] ?? 1));
        $limite = max(1, min(100, (int) ($filtros['limit'] ?? 20)));
        $esAdmin = $this->esAdmin($usuario);
        $roles = $usuario->rolesNormalizados();

        if ($clinicIdScope !== null && $clinicIdScope !== '' && ! $esAdmin && $clinicIdScope !== $usuario->clinicId) {
            throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }

        $clinicId = $clinicIdScope !== null && $clinicIdScope !== '' ? $clinicIdScope : null;
        if (! $esAdmin && $clinicId === null) {
            $clinicId = $usuario->clinicId;
        }
        if (! $esAdmin && $clinicId === null) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        $query = DB::table('appointments')
            ->leftJoin('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId');

        if ($clinicId !== null) {
            $query->where('appointments.clinicId', $clinicId);
        }

        $puedeVerTodosProfesionales = $esAdmin || in_array(Roles::CLINIC_ADMIN, $roles, true);
        $professionalId = isset($filtros['professionalId']) ? (string) $filtros['professionalId'] : null;

        if (! $puedeVerTodosProfesionales) {
            $propio = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
            if ($propio !== null) {
                if ($professionalId !== null && $professionalId !== $propio) {
                    throw new ExcepcionNoEncontrada('Resource not found');
                }
                $professionalId = $propio;
            }
        }

        if ($professionalId !== null && $professionalId !== '') {
            $query->where('appointments.professionalId', $professionalId);
        }
        if (! empty($filtros['patientId'])) {
            $query->where('appointments.patientId', (string) $filtros['patientId']);
        }
        if (! empty($filtros['status'])) {
            $query->where('appointments.status', (string) $filtros['status']);
        }
        if (! empty($filtros['dateFrom'])) {
            $query->where('time_slots.date', '>=', (string) $filtros['dateFrom']);
        }
        if (! empty($filtros['dateTo'])) {
            $query->where('time_slots.date', '<=', (string) $filtros['dateTo']);
        }

        $total = (clone $query)->count();

        $filas = $query
            ->select(
                'appointments.*',
                'time_slots.date as slotDate',
                'time_slots.start_time as slotStartTime',
                'time_slots.end_time as slotEndTime',
            )
            ->orderByDesc('time_slots.date')
            ->orderByDesc('time_slots.start_time')
            ->offset(($pagina - 1) * $limite)
            ->limit($limite)
            ->get();

        return [
            'data' => $filas->map(fn (object $fila): array => $this->formatearFila($fila))->all(),
            'total' => $total,
            'page' => $pagina,
            'limit' => $limite,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('appointments')
            ->leftJoin('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId')
            ->where('appointments.id', $id)
            ->select(
                'appointments.*',
                'time_slots.date as slotDate',
                'time_slots.start_time as slotStartTime',
                'time_slots.end_time as slotEndTime',
            )
            ->first();

        if (! $fila) {
            throw new ExcepcionNoEncontrada("Cita {$id} no encontrada");
        }

        $this->asegurarPuedeVer($usuario, $fila);

        return $this->formatearFila($fila);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function misCitas(string $userId): array
    {
        if (trim($userId) === '') {
            throw new ExcepcionReglaDeNegocio('ID de usuario no proporcionado');
        }

        return DB::table('appointments')
            ->leftJoin('patients', 'patients.id', '=', 'appointments.patientId')
            ->leftJoin('persons as paciente_persona', 'paciente_persona.id', '=', 'patients.personId')
            ->leftJoin('professionals', 'professionals.id', '=', 'appointments.professionalId')
            ->leftJoin('persons as profesional_persona', 'profesional_persona.id', '=', 'professionals.personId')
            ->leftJoin('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId')
            ->where(function ($q) use ($userId): void {
                $q->where('paciente_persona.userId', $userId)
                    ->orWhere('profesional_persona.userId', $userId);
            })
            ->select(
                'appointments.*',
                'time_slots.date as slotDate',
                'time_slots.start_time as slotStartTime',
                'time_slots.end_time as slotEndTime',
            )
            ->orderByDesc('appointments.createdAt')
            ->get()
            ->map(fn (object $fila): array => $this->formatearFila($fila))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function confirmar(string $id, UsuarioAutenticado $usuario): array
    {
        DB::transaction(function () use ($id, $usuario): void {
            $fila = $this->bloquearCita($id);
            $this->asegurarStaffConAcceso($usuario, $fila);

            if ($fila->status === EstadoCita::CONFIRMED) {
                return;
            }

            $cita = Cita::reconstituir($fila);
            $cita->confirmar();
            $this->actualizarCita($cita);
        });

        return $this->obtener($id, $usuario);
    }

    /**
     * @return array<string, mixed>
     */
    public function completar(string $id, ?string $notas, UsuarioAutenticado $usuario): array
    {
        $resultado = DB::transaction(function () use ($id, $notas, $usuario): ?array {
            $fila = $this->bloquearCita($id);
            $this->asegurarPuedeCompletar($usuario, $fila);

            if ($fila->status === EstadoCita::COMPLETED) {
                return null;
            }

            $cita = Cita::reconstituir($fila);
            $profesionalPropio = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
            $cita->completar($profesionalPropio ?? $cita->professionalId, $notas);
            $this->actualizarCita($cita);

            return ['sesion' => $this->registrarSesionTratamiento($cita)];
        });

        if ($resultado !== null) {
            $this->auditoria->registrar(
                EventoAuditoria::APPOINTMENT_COMPLETED,
                $usuario->userId,
                null,
                null,
                ['appointmentId' => $id],
            );

            $sesion = $resultado['sesion'] ?? null;
            if (is_array($sesion)) {
                $this->auditoria->registrar(
                    EventoAuditoria::TREATMENT_SESSION_COMPLETED,
                    $usuario->userId,
                    null,
                    null,
                    [
                        'appointmentId' => $id,
                        'treatmentId' => $sesion['treatmentId'],
                        'sessionNumber' => $sesion['sessionNumber'],
                    ],
                );
                if ($sesion['treatmentCompleted'] === true) {
                    $this->auditoria->registrar(
                        EventoAuditoria::TREATMENT_COMPLETED,
                        $usuario->userId,
                        null,
                        null,
                        [
                            'appointmentId' => $id,
                            'treatmentId' => $sesion['treatmentId'],
                        ],
                    );
                }
            }
        }

        return $this->obtener($id, $usuario);
    }

    /**
     * @return array<string, mixed>
     */
    public function marcarAusencia(string $id, UsuarioAutenticado $usuario): array
    {
        DB::transaction(function () use ($id, $usuario): void {
            $fila = $this->bloquearCita($id);
            $this->asegurarStaffConAcceso($usuario, $fila);

            if ($fila->status === EstadoCita::NO_SHOW) {
                return;
            }

            $cita = Cita::reconstituir($fila);
            $cita->marcarAusente();
            $this->actualizarCita($cita);

            if ($cita->timeSlotId !== '') {
                $this->recalcularSlot($cita->timeSlotId);
            }
        });

        return $this->obtener($id, $usuario);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelar(string $id, ?string $motivo, UsuarioAutenticado $usuario): array
    {
        DB::transaction(function () use ($id, $motivo, $usuario): void {
            $fila = $this->bloquearCita($id);
            $this->asegurarPuedeVer($usuario, $fila);

            if ($fila->status === EstadoCita::CANCELLED) {
                return;
            }

            $slot = $fila->timeSlotId !== null
                ? DB::table('time_slots')->where('id', $fila->timeSlotId)->first()
                : null;
            $inicio = $slot ? $this->inicioSlot($slot) : null;

            $cita = Cita::reconstituir($fila);
            $cita->cancelar(
                motivo: $motivo,
                usuarioId: $usuario->userId,
                ventanaHoras: $this->ventanaCancelacionHoras(),
                inicioSlot: $inicio,
                esStaff: $this->esStaff($usuario),
            );
            $this->actualizarCita($cita);

            if ($slot) {
                $this->recalcularSlot((string) $slot->id);
            }
        });

        return $this->obtener($id, $usuario);
    }

    /**
     * @return array<string, mixed>
     */
    public function reprogramar(
        string $id,
        string $nuevoTimeSlotId,
        ?string $motivo,
        UsuarioAutenticado $usuario,
    ): array {
        DB::transaction(function () use ($id, $nuevoTimeSlotId, $usuario): void {
            $fila = $this->bloquearCita($id);
            $this->asegurarPuedeVer($usuario, $fila);

            $slotActualId = (string) ($fila->timeSlotId ?? '');
            if ($slotActualId === '') {
                throw new ExcepcionReglaDeNegocio('El turno no tiene slot asignado');
            }
            if ($slotActualId === $nuevoTimeSlotId) {
                return;
            }

            $slotActual = DB::table('time_slots')->where('id', $slotActualId)->lockForUpdate()->first();
            $nuevoSlot = DB::table('time_slots')->where('id', $nuevoTimeSlotId)->lockForUpdate()->first();

            if (! $slotActual) {
                throw new ExcepcionNoEncontrada("El turno con ID {$slotActualId} no existe");
            }
            if (! $nuevoSlot) {
                throw new ExcepcionNoEncontrada("El turno con ID {$nuevoTimeSlotId} no existe");
            }

            $inicioActual = $this->inicioSlot($slotActual);
            $inicioNuevo = $this->inicioSlot($nuevoSlot);
            if ($inicioNuevo !== null && $inicioNuevo->getTimestamp() < time() && ! $this->esStaff($usuario)) {
                throw new ExcepcionReglaDeNegocio('No se puede reprogramar a una fecha u hora pasada');
            }

            if (in_array((string) $nuevoSlot->status, ['BLOCKED', 'EXPIRED'], true)) {
                throw new ExcepcionCapacidadTurnoExcedida('El turno solicitado se encuentra bloqueado o expirado');
            }

            $capacidadNueva = max(1, (int) ($nuevoSlot->capacity ?? 1));
            $activasNuevas = $this->contarActivasEnSlot((string) $nuevoSlot->id);
            if ($activasNuevas >= $capacidadNueva) {
                throw new ExcepcionCapacidadTurnoExcedida(
                    "El turno solicitado alcanzó su capacidad máxima ({$capacidadNueva})",
                );
            }

            $this->validarCapacidadCompartida($nuevoSlot, $capacidadNueva);

            $fechaNueva = (string) ($nuevoSlot->date ?? '');
            if ($fechaNueva !== '' && $this->tieneCitaActivaEnFecha((string) $fila->patientId, $fechaNueva, (string) $fila->id)) {
                throw new ExcepcionCitaDiariaDuplicada($fechaNueva);
            }

            $cita = Cita::reconstituir($fila);
            $cita->reprogramar(
                nuevoTimeSlotId: $nuevoTimeSlotId,
                usuarioId: $usuario->userId,
                ventanaHoras: $this->ventanaCancelacionHoras(),
                inicioSlotActual: $inicioActual,
                esStaff: $this->esStaff($usuario),
            );
            $this->actualizarCita($cita);

            $this->recalcularSlot((string) $slotActual->id);
            $this->recalcularSlot((string) $nuevoSlot->id);
        });

        return $this->obtener($id, $usuario);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{patientId: string, clinicId: string}
     */
    private function prepararContextoCreacion(array $datos, UsuarioAutenticado $usuario): array
    {
        $patientId = isset($datos['patientId']) ? (string) $datos['patientId'] : null;

        if (! $this->esStaff($usuario)) {
            $propio = $this->obtenerPacienteIdDeUsuario($usuario->userId);
            if ($propio === null) {
                throw new ExcepcionReglaDeNegocio('No se encontró un perfil de paciente para el usuario autenticado');
            }
            $patientId = $propio;
        } elseif ($patientId === null || $patientId === '') {
            $propio = $this->obtenerPacienteIdDeUsuario($usuario->userId);
            if ($propio === null) {
                throw new ExcepcionReglaDeNegocio('No se pudo determinar el perfil de paciente para el turno');
            }
            $patientId = $propio;
        }

        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }

        $clinicId = isset($datos['clinicId']) && $datos['clinicId'] !== ''
            ? (string) $datos['clinicId']
            : ($paciente->clinicId ?? $usuario->clinicId);

        if ($clinicId === null || $clinicId === '') {
            $clinicId = DB::table('clinics')->orderBy('name')->value('id');
            if (! is_string($clinicId) || $clinicId === '') {
                $clinicId = (string) Str::uuid();
                DB::table('clinics')->insert(['id' => $clinicId, 'name' => 'Clínica Principal']);
            }
        }

        if (! $this->esAdmin($usuario) && $usuario->clinicId !== null && $clinicId !== $usuario->clinicId) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }

        return ['patientId' => (string) $patientId, 'clinicId' => (string) $clinicId];
    }

    private function asegurarConsistenciaClinica(
        string $patientId,
        string $professionalId,
        string $timeSlotId,
        string $clinicId,
        ?string $treatmentId,
    ): void {
        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }
        if (($paciente->clinicId ?? null) !== $clinicId) {
            throw new ExcepcionReglaDeNegocio('El paciente no pertenece a la clínica del turno');
        }

        $profesional = DB::table('professionals')->where('id', $professionalId)->first();
        if (! $profesional) {
            throw new ExcepcionNoEncontrada("Profesional {$professionalId} no encontrado");
        }

        $slot = DB::table('time_slots')->where('id', $timeSlotId)->first();
        if (! $slot) {
            throw new ExcepcionNoEncontrada("El turno con ID {$timeSlotId} no existe");
        }
        if (($slot->clinic_id ?? null) !== null && $slot->clinic_id !== $clinicId) {
            throw new ExcepcionReglaDeNegocio('El turno no pertenece a la clínica indicada');
        }
        if (($slot->professional_id ?? null) !== null && $slot->professional_id !== $professionalId) {
            throw new ExcepcionReglaDeNegocio('El profesional indicado no coincide con el profesional del turno');
        }

        if ($treatmentId !== null && $treatmentId !== '') {
            $tratamiento = DB::table('treatments')->where('id', $treatmentId)->first();
            if (! $tratamiento) {
                throw new ExcepcionNoEncontrada("Tratamiento {$treatmentId} no encontrado");
            }
            if (($tratamiento->patientId ?? null) !== $patientId) {
                throw new ExcepcionReglaDeNegocio('El tratamiento no pertenece al paciente');
            }
            if (($tratamiento->clinicId ?? null) !== null && $tratamiento->clinicId !== $clinicId) {
                throw new ExcepcionReglaDeNegocio('El tratamiento no pertenece a la clínica');
            }
        }
    }

    private function validarCapacidadCompartida(object $slot, int $capacidad): void
    {
        $fecha = (string) ($slot->date ?? '');
        $hora = (string) ($slot->start_time ?? '');
        if ($fecha === '' || $hora === '') {
            return;
        }

        $franja = substr($hora, 0, 5);
        $slotsDia = DB::table('time_slots')->where('date', $fecha)->get();
        $franjaSlots = $slotsDia
            ->filter(fn (object $s): bool => substr((string) ($s->start_time ?? ''), 0, 5) === $franja)
            ->values();

        if ($franjaSlots->isEmpty()) {
            return;
        }

        $ids = $franjaSlots->pluck('id')->all();
        $totalActivas = DB::table('appointments')
            ->whereIn('timeSlotId', $ids)
            ->whereIn('status', EstadoCita::activos())
            ->count();

        $capacidades = $franjaSlots
            ->map(fn (object $s): int => (int) ($s->capacity ?? 1))
            ->filter(fn (int $c): bool => $c > 0);

        $compartida = $capacidades->isNotEmpty() ? (int) $capacidades->min() : $capacidad;

        if ($totalActivas >= $compartida) {
            throw new ExcepcionCapacidadTurnoExcedida(
                "El horario {$franja} alcanzó la capacidad máxima compartida ({$compartida})",
            );
        }
    }

    /** @return array<string, mixed> */
    private function filaInsert(Cita $cita): array
    {
        return [
            'id' => $cita->id,
            'patientId' => $cita->patientId,
            'professionalId' => $cita->professionalId,
            'timeSlotId' => $cita->timeSlotId,
            'treatmentId' => $cita->treatmentId,
            'clinicId' => $cita->clinicId,
            'status' => $cita->estado,
            'notes' => $cita->notes,
            'createdAt' => $cita->createdAt,
            'updatedAt' => now()->format('Y-m-d H:i:s.u'),
        ];
    }

    private function insertarCita(Cita $cita): void
    {
        DB::table('appointments')->insert($this->filaInsert($cita));
    }

    private function actualizarCita(Cita $cita): void
    {
        DB::table('appointments')->where('id', $cita->id)->update([
            'professionalId' => $cita->professionalId,
            'timeSlotId' => $cita->timeSlotId,
            'treatmentId' => $cita->treatmentId,
            'clinicId' => $cita->clinicId,
            'status' => $cita->estado,
            'attendedByProfessionalId' => $cita->attendedByProfessionalId,
            'confirmedAt' => $cita->confirmedAt,
            'completedAt' => $cita->completedAt,
            'cancelledAt' => $cita->cancelledAt,
            'cancelledByUserId' => $cita->cancelledByUserId,
            'cancellationReason' => $cita->cancellationReason,
            'noShowAt' => $cita->noShowAt,
            'rescheduledAt' => $cita->rescheduledAt,
            'rescheduledByUserId' => $cita->rescheduledByUserId,
            'notes' => $cita->notes,
            'reminderSentAt' => $cita->reminderSentAt,
            'updatedAt' => now()->format('Y-m-d H:i:s.u'),
        ]);
    }

    private function bloquearCita(string $id): object
    {
        $fila = DB::table('appointments')->where('id', $id)->lockForUpdate()->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Cita {$id} no encontrada");
        }

        return $fila;
    }

    /**
     * @return array{treatmentId: string, sessionNumber: int, treatmentCompleted: bool}|null
     */
    private function registrarSesionTratamiento(Cita $cita): ?array
    {
        if ($cita->treatmentId === null || $cita->treatmentId === '') {
            return null;
        }

        $tratamiento = DB::table('treatments')
            ->where('id', $cita->treatmentId)
            ->lockForUpdate()
            ->first();
        if (! $tratamiento) {
            throw new ExcepcionNoEncontrada("Tratamiento {$cita->treatmentId} no encontrado");
        }

        $existe = DB::table('treatment_sessions')
            ->where('appointmentId', $cita->id)
            ->exists();
        if ($existe) {
            return null;
        }

        if ($tratamiento->status !== 'ACTIVE') {
            throw new ExcepcionConflicto('El tratamiento no está activo');
        }

        $completadas = DB::table('treatment_sessions')
            ->where('treatmentId', $cita->treatmentId)
            ->where('status', 'COMPLETED')
            ->count();

        if ($completadas >= (int) $tratamiento->totalSessions) {
            throw new ExcepcionConflicto('El tratamiento ya alcanzó el máximo de sesiones');
        }

        $numero = $completadas + 1;
        $ahora = now()->format('Y-m-d H:i:s');

        DB::table('treatment_sessions')->insert([
            'id' => (string) Str::uuid(),
            'treatmentId' => $cita->treatmentId,
            'appointmentId' => $cita->id,
            'sessionNumber' => $numero,
            'status' => 'COMPLETED',
            'notes' => $cita->notes,
            'completedAt' => $ahora,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        $tratamientoCompletado = false;
        if ($numero >= (int) $tratamiento->totalSessions) {
            DB::table('treatments')
                ->where('id', $cita->treatmentId)
                ->update([
                    'status' => 'COMPLETED',
                    'endDate' => now()->format('Y-m-d'),
                    'updatedAt' => $ahora,
                ]);
            $tratamientoCompletado = true;
        }

        return [
            'treatmentId' => (string) $cita->treatmentId,
            'sessionNumber' => $numero,
            'treatmentCompleted' => $tratamientoCompletado,
        ];
    }

    private function contarActivasEnSlot(string $slotId): int
    {
        return DB::table('appointments')
            ->where('timeSlotId', $slotId)
            ->whereIn('status', EstadoCita::activos())
            ->count();
    }

    private function tieneCitaActivaEnFecha(string $patientId, string $fecha, ?string $excluirCitaId = null): bool
    {
        $query = DB::table('appointments')
            ->join('time_slots', 'time_slots.id', '=', 'appointments.timeSlotId')
            ->where('appointments.patientId', $patientId)
            ->where('time_slots.date', $fecha)
            ->whereIn('appointments.status', EstadoCita::activos());

        if ($excluirCitaId !== null) {
            $query->where('appointments.id', '!=', $excluirCitaId);
        }

        return $query->exists();
    }

    private function recalcularSlot(string $slotId): void
    {
        $slot = DB::table('time_slots')->where('id', $slotId)->first();
        if (! $slot) {
            return;
        }

        $activas = $this->contarActivasEnSlot($slotId);
        $capacidad = max(1, (int) ($slot->capacity ?? 1));
        $restantes = $capacidad - $activas;
        $estado = (string) $slot->status;

        if ($estado !== 'BLOCKED' && $estado !== 'EXPIRED') {
            $estado = $restantes <= 0 ? 'BOOKED' : 'AVAILABLE';
        }

        DB::table('time_slots')
            ->where('id', $slotId)
            ->update([
                'status' => $estado,
                'updated_at' => now()->format('Y-m-d H:i:s'),
            ]);
    }

    private function inicioSlot(object $slot): ?DateTimeImmutable
    {
        $fecha = (string) ($slot->date ?? '');
        $hora = (string) ($slot->start_time ?? '');
        if ($fecha === '' || $hora === '') {
            return null;
        }
        if (strlen($hora) === 5) {
            $hora .= ':00';
        }

        try {
            return new DateTimeImmutable($fecha.' '.$hora);
        } catch (\Throwable) {
            return null;
        }
    }

    private function ventanaCancelacionHoras(): int
    {
        $ventana = (int) config('kinesiology.clinical.cancellation_window_hours', 24);

        return $ventana >= 0 ? $ventana : 24;
    }

    private function asegurarPuedeVer(UsuarioAutenticado $usuario, object $fila): void
    {
        $id = (string) $fila->id;

        if ($this->esAdmin($usuario)) {
            return;
        }

        $this->asegurarAccesoClinica($usuario, $this->clinicaDeFila($fila));

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null) {
            if ((string) $fila->professionalId === $profesionalId) {
                return;
            }
            throw new ExcepcionNoEncontrada("Cita {$id} no encontrada");
        }

        if ($this->esStaff($usuario)) {
            return;
        }

        $pacienteId = $this->obtenerPacienteIdDeUsuario($usuario->userId);
        if ($pacienteId !== null && (string) $fila->patientId === $pacienteId) {
            return;
        }

        throw new ExcepcionNoEncontrada("Cita {$id} no encontrada");
    }

    private function asegurarStaffConAcceso(UsuarioAutenticado $usuario, object $fila): void
    {
        if ($this->esAdmin($usuario)) {
            return;
        }

        $this->asegurarAccesoClinica($usuario, $this->clinicaDeFila($fila));

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null) {
            if ((string) $fila->professionalId === $profesionalId) {
                return;
            }
            throw new ExcepcionNoEncontrada('Cita '.$fila->id.' no encontrada');
        }

        if ($this->esStaff($usuario)) {
            return;
        }

        throw new ExcepcionNoEncontrada('Cita '.$fila->id.' no encontrada');
    }

    private function asegurarPuedeCompletar(UsuarioAutenticado $usuario, object $fila): void
    {
        if ($this->esAdmin($usuario)) {
            return;
        }

        $this->asegurarAccesoClinica($usuario, $this->clinicaDeFila($fila));

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null && (string) $fila->professionalId === $profesionalId) {
            return;
        }

        throw new ExcepcionNoEncontrada('Cita '.$fila->id.' no encontrada');
    }

    private function clinicaDeFila(object $fila): ?string
    {
        $clinicId = $fila->clinicId ?? null;
        if ($clinicId === null || $clinicId === '') {
            $clinicId = DB::table('patients')->where('id', $fila->patientId)->value('clinicId');
        }

        return is_string($clinicId) && $clinicId !== '' ? $clinicId : null;
    }

    private function asegurarAccesoClinica(UsuarioAutenticado $usuario, ?string $clinicId): void
    {
        if ($this->esAdmin($usuario)) {
            return;
        }

        $alcance = $usuario->clinicId;
        if ($alcance === null || $alcance === '' || $clinicId === null || $clinicId === '' || $alcance !== $clinicId) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }
    }

    private function esAdmin(UsuarioAutenticado $usuario): bool
    {
        return in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true);
    }

    private function esStaff(UsuarioAutenticado $usuario): bool
    {
        return in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true)
            || in_array(Roles::CLINIC_ADMIN, $usuario->rolesNormalizados(), true)
            || in_array(Roles::STAFF, $usuario->rolesNormalizados(), true);
    }

    private function obtenerProfesionalIdDeUsuario(string $userId): ?string
    {
        $id = DB::table('professionals')
            ->join('persons', 'persons.id', '=', 'professionals.personId')
            ->where('persons.userId', $userId)
            ->value('professionals.id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function obtenerPacienteIdDeUsuario(string $userId): ?string
    {
        $id = DB::table('patients')
            ->join('persons', 'persons.id', '=', 'patients.personId')
            ->where('persons.userId', $userId)
            ->value('patients.id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** @return array<string, mixed> */
    private function formatearFila(object $fila): array
    {
        $cita = Cita::reconstituir($fila)->aArreglo();
        $cita['appointmentDate'] = $fila->slotDate ?? null;
        $cita['timeSlot'] = [
            'id' => $fila->timeSlotId,
            'date' => $fila->slotDate ?? null,
            'startTime' => $fila->slotStartTime ?? null,
            'endTime' => $fila->slotEndTime ?? null,
        ];

        return $cita;
    }
}
