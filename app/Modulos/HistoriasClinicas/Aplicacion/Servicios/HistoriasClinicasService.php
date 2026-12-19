<?php

namespace App\Modulos\HistoriasClinicas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de historias clínicas (réplica de MedicalHistoriesService de NestJS). */
class HistoriasClinicasService
{
    public function __construct(
        private readonly AutorizacionRegistroClinico $autorizacion,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, UsuarioAutenticado $usuario): array
    {
        $patientId = (string) $datos['patientId'];
        $this->autorizacion->asegurarEscritura($usuario, $patientId);

        $existente = DB::table('medical_histories')
            ->where('patientId', $patientId)
            ->whereNull('archivedAt')
            ->first();
        if ($existente) {
            throw new ExcepcionConflicto(
                "El paciente {$patientId} ya tiene una historia clínica activa",
            );
        }

        $id = (string) Str::uuid();
        $ahora = now();

        DB::table('medical_histories')->insert([
            'id' => $id,
            'medicalRecordNumber' => $datos['medicalRecordNumber'] ?? null,
            'diagnosis' => $datos['diagnosis'] ?? null,
            'referringDoctor' => $datos['referringDoctor'] ?? null,
            'medicalReferralDocument' => $datos['medicalReferralDocument'] ?? null,
            'medicalHistory' => $datos['medicalHistory'] ?? null,
            'patientId' => $patientId,
            'archivedAt' => null,
            'archivedByUserId' => null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        $this->auditoria->registrar(
            EventoAuditoria::MEDICAL_HISTORY_CREATED,
            $usuario->userId,
            null,
            null,
            ['medicalHistoryId' => $id, 'patientId' => $patientId],
        );

        return $this->formatear($this->buscarFila($id));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listar(UsuarioAutenticado $usuario): array
    {
        $query = DB::table('medical_histories')
            ->whereNull('archivedAt')
            ->orderByDesc('createdAt');

        $legibles = $this->autorizacion->pacientesLegibles($usuario);
        if ($legibles !== null) {
            if ($legibles === []) {
                return [];
            }
            $query->whereIn('patientId', $legibles);
        }

        $filas = $query->get();
        $pacientes = $this->cargarPacientes(
            $filas->pluck('patientId')->filter()->map(fn ($id): string => (string) $id)->unique()->all(),
        );

        return $filas->map(function (object $fila) use ($pacientes): array {
            $datos = $this->formatear($fila);
            $datos['patient'] = $pacientes[(string) $fila->patientId] ?? null;

            return $datos;
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('medical_histories')
            ->where('id', $id)
            ->whereNull('archivedAt')
            ->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Medical history {$id} not found");
        }

        $patientId = (string) $fila->patientId;
        $this->autorizacion->asegurarLecturaClinica($usuario, $patientId);

        $this->auditoria->registrar(
            EventoAuditoria::MEDICAL_HISTORY_VIEWED,
            $usuario->userId,
            null,
            null,
            ['medicalHistoryId' => $id, 'patientId' => $patientId],
        );

        return $this->formatearConPaciente($fila);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerPorPaciente(string $patientId, UsuarioAutenticado $usuario): array
    {
        $this->autorizacion->asegurarLecturaClinica($usuario, $patientId);

        $fila = DB::table('medical_histories')
            ->where('patientId', $patientId)
            ->whereNull('archivedAt')
            ->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada(
                "Medical history for patient {$patientId} not found",
            );
        }

        $this->auditoria->registrar(
            EventoAuditoria::MEDICAL_HISTORY_VIEWED,
            $usuario->userId,
            null,
            null,
            ['medicalHistoryId' => (string) $fila->id, 'patientId' => $patientId],
        );

        return $this->formatearConPaciente($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('medical_histories')
            ->where('id', $id)
            ->whereNull('archivedAt')
            ->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Medical history {$id} not found");
        }

        $patientId = (string) $fila->patientId;
        $this->autorizacion->asegurarEscritura($usuario, $patientId);

        $campos = ['medicalRecordNumber', 'diagnosis', 'referringDoctor', 'medicalReferralDocument', 'medicalHistory'];
        $cambios = [];
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $datos)) {
                $cambios[$campo] = $datos[$campo];
            }
        }
        $cambios['updatedAt'] = now();

        DB::table('medical_histories')->where('id', $id)->update($cambios);

        $this->auditoria->registrar(
            EventoAuditoria::MEDICAL_HISTORY_UPDATED,
            $usuario->userId,
            null,
            null,
            ['medicalHistoryId' => $id, 'patientId' => $patientId],
        );

        return $this->formatearConPaciente($this->buscarFila($id));
    }

    /**
     * @return array<string, mixed>
     */
    public function archivar(string $id, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('medical_histories')
            ->where('id', $id)
            ->whereNull('archivedAt')
            ->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Medical history {$id} not found");
        }

        $patientId = (string) $fila->patientId;
        $this->autorizacion->asegurarEscritura($usuario, $patientId);

        DB::table('medical_histories')->where('id', $id)->update([
            'archivedAt' => now(),
            'archivedByUserId' => $usuario->userId,
            'updatedAt' => now(),
        ]);

        $this->auditoria->registrar(
            EventoAuditoria::MEDICAL_HISTORY_ARCHIVED,
            $usuario->userId,
            null,
            null,
            ['medicalHistoryId' => $id, 'patientId' => $patientId],
        );

        return $this->formatear($this->buscarFila($id));
    }

    private function buscarFila(string $id): object
    {
        $fila = DB::table('medical_histories')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Medical history {$id} not found");
        }

        return $fila;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'patientId' => $fila->patientId,
            'medicalRecordNumber' => $fila->medicalRecordNumber,
            'diagnosis' => $fila->diagnosis,
            'referringDoctor' => $fila->referringDoctor,
            'medicalReferralDocument' => $fila->medicalReferralDocument,
            'medicalHistory' => $fila->medicalHistory,
            'archivedAt' => $fila->archivedAt,
            'archivedByUserId' => $fila->archivedByUserId,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearConPaciente(object $fila): array
    {
        $datos = $this->formatear($fila);
        $pacientes = $this->cargarPacientes([(string) $fila->patientId]);
        $datos['patient'] = $pacientes[(string) $fila->patientId] ?? null;

        return $datos;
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

        $filas = DB::table('patients')->whereIn('id', $ids)->get();
        $personIds = $filas->pluck('personId')->filter()->map(fn ($id): string => (string) $id)->unique()->all();

        $personas = [];
        if ($personIds !== []) {
            foreach (DB::table('persons')->whereIn('id', $personIds)->get() as $persona) {
                $personas[(string) $persona->id] = (array) $persona;
            }
        }

        $resultado = [];
        foreach ($filas as $fila) {
            $datos = (array) $fila;
            $datos['person'] = $personas[(string) $fila->personId] ?? null;
            $resultado[(string) $fila->id] = $datos;
        }

        return $resultado;
    }
}
