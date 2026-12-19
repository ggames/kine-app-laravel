<?php

namespace App\Modulos\Autenticacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use Illuminate\Support\Facades\DB;

/** Consulta y actualización del perfil del usuario autenticado. */
class ServicioPerfil
{
    public function __construct(private readonly RepositorioUsuarios $usuarios)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $usuarioId): array
    {
        $usuario = $this->usuarios->buscarPorId($usuarioId);
        if (! $usuario) {
            throw new ExcepcionNoEncontrada('Usuario no encontrado');
        }

        $persona = DB::table('persons')->where('userId', $usuarioId)->first();
        $paciente = null;
        $profesional = null;

        if ($persona) {
            $paciente = DB::table('patients')->where('personId', $persona->id)->first();
            $profesional = DB::table('professionals')->where('personId', $persona->id)->first();
        }

        $obraSocial = '';
        if ($paciente) {
            $idsSeguro = array_values(array_filter([
                $paciente->obraSocialId ?? null,
                $paciente->healthInsuranceId ?? null,
            ]));

            if ($idsSeguro !== []) {
                $seguros = DB::table('health_insurances')
                    ->whereIn('id', $idsSeguro)
                    ->get()
                    ->keyBy('id');

                $nombreObraSocial = $paciente->obraSocialId
                    ? ($seguros[$paciente->obraSocialId]->name ?? '')
                    : '';
                $nombreSeguro = $paciente->healthInsuranceId
                    ? ($seguros[$paciente->healthInsuranceId]->name ?? '')
                    : '';
                $obraSocial = $nombreObraSocial ?: $nombreSeguro;
            }
        }

        return [
            'id' => $paciente?->id ?: $usuario->id,
            'userId' => $usuario->id,
            'personId' => $persona?->id,
            'patientId' => $paciente?->id,
            'professionalId' => $profesional?->id,
            'email' => $usuario->email,
            'firstName' => $persona?->firstName ?: '',
            'lastName' => $persona?->lastName ?: '',
            'documentId' => $persona?->documentId ?: '',
            'phone' => $persona?->phone ?: '',
            'obraSocial' => $obraSocial,
            'nroAfiliado' => $paciente?->nroAfiliado ?: '',
            'role' => $usuario->rolPrimario(),
            'roles' => $usuario->rolesNormalizados(),
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $usuarioId, array $datos): array
    {
        $persona = DB::table('persons')->where('userId', $usuarioId)->first();
        if ($persona) {
            $cambiosPersona = [];
            if (! empty($datos['firstName'])) {
                $cambiosPersona['firstName'] = $datos['firstName'];
            }
            if (! empty($datos['lastName'])) {
                $cambiosPersona['lastName'] = $datos['lastName'];
            }
            if (! empty($datos['phone'])) {
                $cambiosPersona['phone'] = $datos['phone'];
            }
            if ($cambiosPersona !== []) {
                $cambiosPersona['updatedAt'] = now();
                DB::table('persons')->where('id', $persona->id)->update($cambiosPersona);
            }

            $paciente = DB::table('patients')->where('personId', $persona->id)->first();
            if ($paciente) {
                $cambiosPaciente = [];
                if (array_key_exists('healthInsuranceId', $datos)) {
                    $cambiosPaciente['healthInsuranceId'] = $datos['healthInsuranceId'];
                }
                if (array_key_exists('nroAfiliado', $datos)) {
                    $cambiosPaciente['nroAfiliado'] = $datos['nroAfiliado'];
                }
                if ($cambiosPaciente !== []) {
                    $cambiosPaciente['updatedAt'] = now();
                    DB::table('patients')->where('id', $paciente->id)->update($cambiosPaciente);
                }
            }
        }

        return $this->obtener($usuarioId);
    }
}
