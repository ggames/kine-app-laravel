<?php

namespace App\Modulos\Privacidad\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de privacidad: exportación y anonimización de pacientes (réplica de PrivacyService). */
class PrivacidadService
{
    public function __construct(
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function exportarPaciente(string $patientId, UsuarioAutenticado $actor): array
    {
        $patient = DB::table('patients')->where('id', $patientId)->first();
        if (! $patient) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }

        $personId = (string) $patient->personId;

        $persona = DB::table('persons')->where('id', $personId)->first();
        $appointments = DB::table('appointments')
            ->where('patientId', $patientId)
            ->orderByDesc('createdAt')
            ->get();
        $treatments = DB::table('treatments')
            ->where('patientId', $patientId)
            ->orderByDesc('createdAt')
            ->get();
        $treatmentSessions = DB::table('treatment_sessions as ts')
            ->join('treatments as t', 't.id', '=', 'ts.treatmentId')
            ->where('t.patientId', $patientId)
            ->select('ts.*')
            ->orderByDesc('ts.createdAt')
            ->get();
        $clinicalNotes = DB::table('clinical_notes')
            ->where('patientId', $patientId)
            ->orderByDesc('createdAt')
            ->get();
        $medicalHistories = DB::table('medical_histories')
            ->where('patientId', $patientId)
            ->orderByDesc('createdAt')
            ->get();

        $this->auditoria->registrar(
            EventoAuditoria::DATA_EXPORTED,
            $actor->userId,
            null,
            null,
            ['patientId' => $patientId, 'scope' => 'patient'],
        );

        return [
            'exportedAt' => now()->toISOString(),
            'patient' => (array) $patient,
            'person' => $persona ? (array) $persona : null,
            'appointments' => $appointments->map(fn (object $f) => (array) $f)->all(),
            'treatments' => $treatments->map(fn (object $f) => (array) $f)->all(),
            'treatmentSessions' => $treatmentSessions->map(fn (object $f) => (array) $f)->all(),
            'clinicalNotes' => $clinicalNotes->map(fn (object $f) => (array) $f)->all(),
            'medicalHistories' => $medicalHistories->map(fn (object $f) => (array) $f)->all(),
        ];
    }

    /**
     * @return array{anonymized: bool, patientId: string}
     */
    public function anonimizarPaciente(string $patientId, UsuarioAutenticado $actor): array
    {
        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }

        $personId = (string) $paciente->personId;
        $documentoAnonimo = 'ANON-'.Str::uuid();

        DB::transaction(function () use ($patientId, $personId, $documentoAnonimo, $actor): void {
            $persona = DB::table('persons')->where('id', $personId)->first();
            $userId = $persona?->userId;

            $ahora = now();
            if ($userId !== null && $userId !== '') {
                DB::table('users')->where('id', $userId)->update([
                    'email' => 'anon-'.Str::uuid().'@anon.invalid',
                    'passwordHash' => '',
                    'status' => 'INACTIVE',
                    'role' => 'PATIENT',
                    'roles' => 'PATIENT',
                    'tokenVersion' => DB::raw('"tokenVersion" + 1'),
                    'activationTokenHash' => null,
                    'activationTokenExpiresAt' => null,
                ]);

                DB::table('refresh_tokens')
                    ->where('userId', $userId)
                    ->whereNull('revokedAt')
                    ->update(['revokedAt' => $ahora]);
            }

            DB::table('persons')->where('id', $personId)->update([
                'firstName' => 'ANONIMIZADO',
                'lastName' => 'ANONIMIZADO',
                'documentId' => $documentoAnonimo,
                'birthDate' => null,
                'gender' => 'NOT_SPECIFIED',
                'phone' => null,
                'email' => null,
                'address' => null,
                'emergencyContactName' => null,
                'emergencyContactPhone' => null,
                'archivedAt' => $ahora,
                'archivedByUserId' => $actor->userId,
                'updatedAt' => $ahora,
            ]);

            DB::table('patients')->where('id', $patientId)->update([
                'archivedAt' => $ahora,
                'archivedByUserId' => $actor->userId,
                'updatedAt' => $ahora,
            ]);
        });

        $this->auditoria->registrar(
            EventoAuditoria::DATA_ANONYMIZED,
            $actor->userId,
            null,
            null,
            ['patientId' => $patientId, 'personId' => $personId],
        );

        return ['anonymized' => true, 'patientId' => $patientId];
    }
}
