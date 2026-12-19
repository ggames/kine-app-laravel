<?php

namespace App\Modulos\HistoriasClinicas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Autorización sobre registros clínicos (réplica de AuthorizationService de NestJS).
 *
 * - ADMIN: acceso global.
 * - Profesional tratante de la misma clínica.
 * - CLINIC_ADMIN / STAFF de la clínica del paciente.
 * - Paciente dueño de su propio registro.
 */
class AutorizacionRegistroClinico
{
    public function puedeLeer(UsuarioAutenticado $usuario, string $patientId): bool
    {
        $roles = $usuario->rolesNormalizados();

        if (in_array(Roles::ADMIN, $roles, true)) {
            return true;
        }

        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            return false;
        }

        // Fail-closed: el usuario debe estar asignado a la clínica del paciente.
        if ($usuario->clinicId === null || $paciente->clinicId === null || $paciente->clinicId !== $usuario->clinicId) {
            return false;
        }

        $profesionalId = DB::table('professionals')
            ->join('persons', 'persons.id', '=', 'professionals.personId')
            ->where('persons.userId', $usuario->userId)
            ->value('professionals.id');

        if ($profesionalId !== null) {
            return $this->esProfesionalTratante((string) $profesionalId, $patientId);
        }

        if (in_array(Roles::CLINIC_ADMIN, $roles, true) || in_array(Roles::STAFF, $roles, true)) {
            return true;
        }

        $persona = DB::table('persons')->where('id', $paciente->personId)->first();

        return $persona !== null
            && isset($persona->userId)
            && (string) $persona->userId === $usuario->userId;
    }

    public function asegurarLectura(UsuarioAutenticado $usuario, string $patientId): void
    {
        if (! $this->puedeLeer($usuario, $patientId)) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }
    }

    private function esProfesionalTratante(string $professionalId, string $patientId): bool
    {
        $tieneCitas = DB::table('appointments')
            ->where('professionalId', $professionalId)
            ->where('patientId', $patientId)
            ->exists();

        if ($tieneCitas) {
            return true;
        }

        return DB::table('treatments')
            ->where('prescribingProfessionalId', $professionalId)
            ->where('patientId', $patientId)
            ->exists();
    }

    /** Réplica de assertCanWriteClinicalRecord. */
    public function asegurarEscritura(UsuarioAutenticado $usuario, string $patientId): void
    {
        if ($this->esAdmin($usuario)) {
            return;
        }

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null && $this->esProfesionalTratante($profesionalId, $patientId)) {
            return;
        }

        throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
    }

    /** Réplica de assertCanAccessPatient. */
    public function asegurarAccesoPaciente(UsuarioAutenticado $usuario, string $patientId): void
    {
        if (! $this->puedeAccederPaciente($usuario, $patientId)) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }
    }

    public function puedeAccederPaciente(UsuarioAutenticado $usuario, string $patientId): bool
    {
        if ($this->esAdmin($usuario)) {
            return true;
        }

        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            return false;
        }

        if (
            $usuario->clinicId === null || $paciente->clinicId === null
            || $paciente->clinicId !== $usuario->clinicId
        ) {
            return false;
        }

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null) {
            return $this->esProfesionalTratante($profesionalId, $patientId);
        }

        if ($this->esPersonal($usuario)) {
            return true;
        }

        $persona = DB::table('persons')->where('id', $paciente->personId)->first();

        return $persona !== null
            && isset($persona->userId)
            && (string) $persona->userId === $usuario->userId;
    }

    /** Réplica de assertCanReadClinicalRecord (ADMIN, profesional tratante o paciente dueño). */
    public function asegurarLecturaClinica(UsuarioAutenticado $usuario, string $patientId): void
    {
        if (! $this->puedeLeerRegistroClinico($usuario, $patientId)) {
            throw new ExcepcionNoEncontrada("Paciente {$patientId} no encontrado");
        }
    }

    public function puedeLeerRegistroClinico(UsuarioAutenticado $usuario, string $patientId): bool
    {
        if ($this->esAdmin($usuario)) {
            return true;
        }

        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            return false;
        }

        if (
            $usuario->clinicId === null || $paciente->clinicId === null
            || $paciente->clinicId !== $usuario->clinicId
        ) {
            return false;
        }

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null) {
            return $this->esProfesionalTratante($profesionalId, $patientId);
        }

        $persona = DB::table('persons')->where('id', $paciente->personId)->first();

        return $persona !== null
            && isset($persona->userId)
            && (string) $persona->userId === $usuario->userId;
    }

    public function obtenerProfesionalIdDeUsuario(string $userId): ?string
    {
        $id = DB::table('professionals')
            ->join('persons', 'persons.id', '=', 'professionals.personId')
            ->where('persons.userId', $userId)
            ->value('professionals.id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function obtenerPacienteIdDeUsuario(string $userId): ?string
    {
        $id = DB::table('patients')
            ->join('persons', 'persons.id', '=', 'patients.personId')
            ->where('persons.userId', $userId)
            ->value('patients.id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * Réplica de getReadablePatientIds: null para ADMIN (sin restricción),
     * arreglo de IDs de pacientes legibles para el resto.
     *
     * @return array<int, string>|null
     */
    public function pacientesLegibles(UsuarioAutenticado $usuario): ?array
    {
        if ($this->esAdmin($usuario)) {
            return null;
        }

        $profesionalId = $this->obtenerProfesionalIdDeUsuario($usuario->userId);
        if ($profesionalId !== null) {
            $citas = DB::table('appointments')
                ->where('professionalId', $profesionalId)
                ->whereNotNull('patientId')
                ->distinct()
                ->pluck('patientId')
                ->all();
            $tratamientos = DB::table('treatments')
                ->where('prescribingProfessionalId', $profesionalId)
                ->whereNotNull('patientId')
                ->distinct()
                ->pluck('patientId')
                ->all();

            return array_values(array_unique(array_map('strval', array_merge($citas, $tratamientos))));
        }

        $pacienteId = $this->obtenerPacienteIdDeUsuario($usuario->userId);

        return $pacienteId !== null ? [$pacienteId] : [];
    }

    public function clinicaDePaciente(string $patientId): ?string
    {
        $clinicId = DB::table('patients')->where('id', $patientId)->value('clinicId');

        return is_string($clinicId) && $clinicId !== '' ? $clinicId : null;
    }

    public function clinicaPorDefecto(): string
    {
        if ($this->clinicaPorDefectoCache !== null) {
            return $this->clinicaPorDefectoCache;
        }

        $existente = DB::table('clinics')->orderBy('name')->value('id');
        if (is_string($existente) && $existente !== '') {
            return $this->clinicaPorDefectoCache = $existente;
        }

        $id = (string) Str::uuid();
        DB::table('clinics')->insert(['id' => $id, 'name' => 'Clínica Principal']);

        return $this->clinicaPorDefectoCache = $id;
    }

    public function esPersonal(UsuarioAutenticado $usuario): bool
    {
        return Roles::tieneAlguno($usuario, Roles::ADMIN, Roles::CLINIC_ADMIN, Roles::STAFF);
    }

    private ?string $clinicaPorDefectoCache = null;

    private function esAdmin(UsuarioAutenticado $usuario): bool
    {
        return Roles::tieneAlguno($usuario, Roles::ADMIN);
    }

}
