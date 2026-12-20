<?php

namespace App\Modulos\Citas\Aplicacion;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;

/** Centraliza reglas de acceso para citas. */
class PoliticaAccesoCitas
{
    public function asegurarPuedeVer(UsuarioAutenticado $usuario, object $fila): void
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

    public function asegurarStaffConAcceso(UsuarioAutenticado $usuario, object $fila): void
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

    public function asegurarPuedeCompletar(UsuarioAutenticado $usuario, object $fila): void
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

    public function clinicaDeFila(object $fila): ?string
    {
        $clinicId = $fila->clinicId ?? null;
        if ($clinicId === null || $clinicId === '') {
            $clinicId = DB::table('patients')->where('id', $fila->patientId)->value('clinicId');
        }

        return is_string($clinicId) && $clinicId !== '' ? $clinicId : null;
    }

    public function asegurarAccesoClinica(UsuarioAutenticado $usuario, ?string $clinicId): void
    {
        if ($this->esAdmin($usuario)) {
            return;
        }

        $alcance = $usuario->clinicId;
        if ($alcance === null || $alcance === '' || $clinicId === null || $clinicId === '' || $alcance !== $clinicId) {
            throw new ExcepcionNoEncontrada('Resource not found');
        }
    }

    public function esAdmin(UsuarioAutenticado $usuario): bool
    {
        return in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true);
    }

    public function esStaff(UsuarioAutenticado $usuario): bool
    {
        return in_array(Roles::ADMIN, $usuario->rolesNormalizados(), true)
            || in_array(Roles::CLINIC_ADMIN, $usuario->rolesNormalizados(), true)
            || in_array(Roles::STAFF, $usuario->rolesNormalizados(), true);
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
}
