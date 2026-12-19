<?php

namespace App\Modulos\HistoriasClinicas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;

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
}
