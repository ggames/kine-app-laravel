<?php

namespace App\Modulos\HistoriasClinicas\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de notas clínicas (réplica de ClinicalNotesService de NestJS). */
class NotasClinicasService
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

        $propio = $this->autorizacion->obtenerProfesionalIdDeUsuario($usuario->userId);
        $professionalId = $propio ?? ($datos['professionalId'] ?? null);
        if ($professionalId === null || $professionalId === '') {
            throw new ExcepcionReglaDeNegocio(
                'Se requiere un profesional para crear la nota clínica',
            );
        }

        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);
        if (
            $propio !== null
            && ! empty($datos['professionalId'])
            && (string) $datos['professionalId'] !== $propio
            && ! $esAdmin
        ) {
            throw new ExcepcionReglaDeNegocio(
                'No se puede crear una nota a nombre de otro profesional',
            );
        }

        $content = trim((string) $datos['content']);
        if ($content === '') {
            throw new ExcepcionReglaDeNegocio(
                'El contenido de la nota no puede estar vacío',
            );
        }

        $clinicId = $this->autorizacion->clinicaDePaciente($patientId)
            ?? $this->autorizacion->clinicaPorDefecto();

        $id = (string) Str::uuid();
        $ahora = now();

        DB::table('clinical_notes')->insert([
            'id' => $id,
            'patientId' => $patientId,
            'professionalId' => (string) $professionalId,
            'clinicId' => $clinicId,
            'appointmentId' => $datos['appointmentId'] ?? null,
            'treatmentId' => $datos['treatmentId'] ?? null,
            'content' => $content,
            'signedAt' => null,
            'signedByProfessionalId' => null,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ]);

        $this->auditoria->registrar(
            EventoAuditoria::CLINICAL_NOTE_CREATED,
            $usuario->userId,
            null,
            null,
            [
                'clinicalNoteId' => $id,
                'patientId' => $patientId,
                'professionalId' => (string) $professionalId,
            ],
        );

        return $this->formatear($this->buscarFila($id));
    }

    /**
     * @param  array<string, mixed>  $consulta
     * @return array<int, array<string, mixed>>
     */
    public function listar(
        array $consulta,
        UsuarioAutenticado $usuario,
        ?string $clinicIdScope,
    ): array {
        $patientIdFiltro = isset($consulta['patientId']) && $consulta['patientId'] !== ''
            ? (string) $consulta['patientId']
            : null;

        if ($patientIdFiltro !== null) {
            $this->autorizacion->asegurarLecturaClinica($usuario, $patientIdFiltro);
        }

        $query = DB::table('clinical_notes');

        if ($patientIdFiltro !== null) {
            $query->where('patientId', $patientIdFiltro);
        }
        if ($clinicIdScope !== null && $clinicIdScope !== '') {
            $query->where('clinicId', $clinicIdScope);
        }

        $esAdmin = Roles::tieneAlguno($usuario, Roles::ADMIN);
        if (! $this->autorizacion->esPersonal($usuario)) {
            $propioPaciente = $this->autorizacion->obtenerPacienteIdDeUsuario($usuario->userId);
            if ($propioPaciente === null) {
                return [];
            }
            $query->where('patientId', $propioPaciente)->whereNotNull('signedAt');
        } elseif (! $esAdmin) {
            $legibles = $this->autorizacion->pacientesLegibles($usuario);
            if ($legibles !== null) {
                if ($legibles === []) {
                    return [];
                }
                $query->whereIn('patientId', $legibles);
            }
        }

        return $query
            ->orderByDesc('createdAt')
            ->get()
            ->map(fn (object $fila): array => $this->formatear($fila))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('clinical_notes')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
        }

        $this->autorizacion->asegurarLecturaClinica($usuario, (string) $fila->patientId);

        if (! $this->autorizacion->esPersonal($usuario) && $fila->signedAt === null) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
        }

        $this->auditoria->registrar(
            EventoAuditoria::CLINICAL_NOTE_VIEWED,
            $usuario->userId,
            null,
            null,
            ['clinicalNoteId' => $id, 'patientId' => (string) $fila->patientId],
        );

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $id, array $datos, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('clinical_notes')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
        }

        $this->autorizacion->asegurarLecturaClinica($usuario, (string) $fila->patientId);
        if (! $this->autorizacion->esPersonal($usuario) && $fila->signedAt === null) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
        }

        if ($fila->signedAt !== null) {
            throw new ExcepcionConflicto(
                'La nota clínica ya está firmada y no puede modificarse',
            );
        }

        $this->autorizacion->asegurarEscritura($usuario, (string) $fila->patientId);

        $content = trim((string) $datos['content']);
        if ($content === '') {
            throw new ExcepcionReglaDeNegocio(
                'El contenido de la nota no puede estar vacío',
            );
        }

        DB::table('clinical_notes')->where('id', $id)->update([
            'content' => $content,
            'updatedAt' => now(),
        ]);

        $this->auditoria->registrar(
            EventoAuditoria::CLINICAL_NOTE_UPDATED,
            $usuario->userId,
            null,
            null,
            ['clinicalNoteId' => $id, 'patientId' => (string) $fila->patientId],
        );

        return $this->formatear($this->buscarFila($id));
    }

    /**
     * @return array<string, mixed>
     */
    public function firmar(string $id, UsuarioAutenticado $usuario): array
    {
        $fila = DB::table('clinical_notes')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
        }

        $this->autorizacion->asegurarLecturaClinica($usuario, (string) $fila->patientId);
        if (! $this->autorizacion->esPersonal($usuario) && $fila->signedAt === null) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
        }

        if ($fila->signedAt !== null) {
            return $this->formatear($fila);
        }

        $this->autorizacion->asegurarEscritura($usuario, (string) $fila->patientId);

        $professionalId = $this->autorizacion->obtenerProfesionalIdDeUsuario($usuario->userId);
        $ahora = now();

        DB::table('clinical_notes')->where('id', $id)->update([
            'signedAt' => $ahora,
            'signedByProfessionalId' => $professionalId,
            'updatedAt' => $ahora,
        ]);

        $this->auditoria->registrar(
            EventoAuditoria::CLINICAL_NOTE_SIGNED,
            $usuario->userId,
            null,
            null,
            [
                'clinicalNoteId' => $id,
                'patientId' => (string) $fila->patientId,
                'signedByProfessionalId' => $professionalId,
            ],
        );

        return $this->formatear($this->buscarFila($id));
    }

    private function buscarFila(string $id): object
    {
        $fila = DB::table('clinical_notes')->where('id', $id)->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Nota clínica {$id} no encontrada");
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
            'professionalId' => $fila->professionalId,
            'clinicId' => $fila->clinicId,
            'appointmentId' => $fila->appointmentId,
            'treatmentId' => $fila->treatmentId,
            'content' => $fila->content,
            'signedAt' => $fila->signedAt,
            'signedByProfessionalId' => $fila->signedByProfessionalId,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }
}
