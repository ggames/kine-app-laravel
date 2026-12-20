<?php

namespace App\Modulos\Autenticacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Infraestructura\Correo\ServicioCorreoSaliente;
use App\Compartido\Infraestructura\Persistencia\FormatoFecha;
use App\Compartido\Infraestructura\Seguridad\ServicioContrasena;
use App\Compartido\Infraestructura\Seguridad\ServicioJwt;
use App\Modulos\Autenticacion\Dominio\PoliticaContrasena;
use App\Modulos\Autenticacion\Dominio\TokenSeguro;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Entidades\Usuario;
use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Casos de uso de registro de pacientes, alta de profesionales y activación. */
class ServicioRegistro
{
    public function __construct(
        private readonly RepositorioUsuarios $usuarios,
        private readonly ServicioContrasena $contrasena,
        private readonly ServicioJwt $jwt,
        private readonly ServicioTokensRefresco $tokensRefresco,
        private readonly ServicioCorreoSaliente $correo,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{respuesta: array<string, mixed>, refresh_token: string}
     */
    public function registrarPaciente(array $datos): array
    {
        try {
            $resultado = DB::transaction(function () use ($datos): array {
                $email = strtolower(trim((string) $datos['email']));
                $documento = trim((string) $datos['documentId']);

                if ($this->usuarios->buscarPorEmail($email)) {
                    throw new ExcepcionConflicto(
                        "El correo '{$email}' ya se encuentra registrado",
                    );
                }

                PoliticaContrasena::asegurar((string) $datos['password']);
                $ahora = new DateTimeImmutable('now');

                $usuario = new Usuario(
                    id: (string) Str::uuid(),
                    email: $email,
                    passwordHash: $this->contrasena->hash((string) $datos['password']),
                    role: Roles::PATIENT,
                    roles: [Roles::PATIENT],
                    status: EstadoUsuario::ACTIVO,
                    tokenVersion: 0,
                    clinicId: null,
                    createdAt: $ahora,
                );
                $this->usuarios->insertar($usuario);

                $personaFila = DB::table('persons')->where('documentId', $documento)->first();
                if (! $personaFila) {
                    $personaId = (string) Str::uuid();
                    DB::table('persons')->insert([
                        'id' => $personaId,
                        'firstName' => trim((string) $datos['firstName']),
                        'lastName' => trim((string) $datos['lastName']),
                        'documentId' => $documento,
                        'birthDate' => $datos['birthDate'] ?? null,
                        'gender' => $datos['gender'] ?? 'NOT_SPECIFIED',
                        'phone' => $datos['phone'] ?? null,
                        'email' => $email,
                        'address' => $datos['address'] ?? null,
                        'emergencyContactName' => $datos['emergencyContactName'] ?? null,
                        'emergencyContactPhone' => $datos['emergencyContactPhone'] ?? null,
                        'archivedAt' => null,
                        'archivedByUserId' => null,
                        'userId' => $usuario->id,
                        'createdAt' => $ahora,
                        'updatedAt' => $ahora,
                    ]);
                    $persona = DB::table('persons')->where('id', $personaId)->first();
                } else {
                    if ($personaFila->userId && $personaFila->userId !== $usuario->id) {
                        throw new ExcepcionConflicto(
                            "El documento '{$documento}' ya se encuentra registrado",
                        );
                    }
                    if (! $personaFila->userId) {
                        DB::table('persons')->where('id', $personaFila->id)->update([
                            'userId' => $usuario->id,
                            'updatedAt' => $ahora,
                        ]);
                        $persona = DB::table('persons')->where('id', $personaFila->id)->first();
                    } else {
                        $persona = $personaFila;
                    }
                }

                $pacienteExistente = DB::table('patients')
                    ->where('personId', $persona->id)
                    ->first();
                if ($pacienteExistente) {
                    throw new ExcepcionConflicto(
                        "Ya existe un perfil de paciente con el documento '{$documento}'",
                    );
                }

                $pacienteId = (string) Str::uuid();
                DB::table('patients')->insert([
                    'id' => $pacienteId,
                    'personId' => $persona->id,
                    'obraSocialId' => null,
                    'prepagaId' => null,
                    'healthInsuranceId' => null,
                    'clinicId' => null,
                    'nroAfiliado' => null,
                    'archivedAt' => null,
                    'archivedByUserId' => null,
                    'createdAt' => $ahora,
                    'updatedAt' => $ahora,
                ]);
                $paciente = DB::table('patients')->where('id', $pacienteId)->first();

                $this->correo->encolarBienvenida(
                    $usuario->email,
                    (string) $persona->firstName,
                    null,
                );

                $accessToken = $this->jwt->emitirParaUsuario(
                    $usuario->id,
                    $usuario->email,
                    null,
                    Roles::PATIENT,
                    [Roles::PATIENT],
                    0,
                );

                return [
                    'access_token' => $accessToken,
                    'user' => $this->respuestaUsuario($usuario),
                    'person' => $this->respuestaPersona($persona),
                    'patient' => $this->respuestaPaciente($paciente),
                ];
            });
        } catch (QueryException $error) {
            $this->traducirViolacionUnica($error);
            throw $error;
        }

        $refreshToken = $this->tokensRefresco->emitir((string) $resultado['user']['id']);

        $this->auditoria->registrar(
            EventoAuditoria::PATIENT_REGISTERED,
            (string) $resultado['user']['id'],
            (string) $resultado['user']['id'],
        );

        return ['respuesta' => $resultado, 'refresh_token' => $refreshToken];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function registrarProfesional(array $datos, ?string $actorUserId = null): array
    {
        try {
            $resultado = DB::transaction(function () use ($datos, $actorUserId): array {
                $email = strtolower(trim((string) $datos['email']));
                $documento = trim((string) $datos['documentId']);
                $matricula = trim((string) $datos['licenseNumber']);

                if ($this->usuarios->buscarPorEmail($email)) {
                    throw new ExcepcionConflicto(
                        "El correo '{$email}' ya se encuentra registrado",
                    );
                }

                if ($matricula !== '') {
                    $matriculaExistente = DB::table('professionals')
                        ->where('licenseNumber', $matricula)
                        ->first();
                    if ($matriculaExistente) {
                        throw new ExcepcionConflicto(
                            "La matrícula '{$matricula}' ya se encuentra registrada",
                        );
                    }
                }

                $ahora = new DateTimeImmutable('now');
                $tokenActivacion = TokenSeguro::generarHex(32);
                $tokenHash = TokenSeguro::hash($tokenActivacion);
                $expiraActivacion = $ahora->modify('+24 hours');

                $rolesSolicitados = Roles::normalizar(null, (array) ($datos['roles'] ?? []));
                $permitidos = [Roles::STAFF, Roles::PATIENT];
                $invalidos = array_values(array_diff($rolesSolicitados, $permitidos));
                if ($invalidos !== []) {
                    throw new \App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio(
                        'Roles no permitidos: '.implode(', ', $invalidos),
                    );
                }
                $roles = in_array(Roles::STAFF, $rolesSolicitados, true)
                    ? $rolesSolicitados
                    : array_merge([Roles::STAFF], $rolesSolicitados);

                $clinicaId = $datos['clinicId'] ?? null;
                if (! $clinicaId && $actorUserId) {
                    $actor = $this->usuarios->buscarPorId($actorUserId);
                    $clinicaId = $actor?->clinicId ?? null;
                }

                $passwordPlano = ! empty($datos['password'])
                    ? (string) $datos['password']
                    : TokenSeguro::generarHex(12);

                $usuario = new Usuario(
                    id: (string) Str::uuid(),
                    email: $email,
                    passwordHash: $this->contrasena->hash($passwordPlano),
                    role: Roles::STAFF,
                    roles: $roles,
                    status: EstadoUsuario::PENDIENTE,
                    activationTokenHash: $tokenHash,
                    activationTokenExpiresAt: $expiraActivacion,
                    tokenVersion: 0,
                    clinicId: $clinicaId,
                    createdAt: $ahora,
                );
                $this->usuarios->insertar($usuario);

                $personaFila = DB::table('persons')->where('documentId', $documento)->first();
                if (! $personaFila) {
                    $personaId = (string) Str::uuid();
                    DB::table('persons')->insert([
                        'id' => $personaId,
                        'firstName' => trim((string) $datos['firstName']),
                        'lastName' => trim((string) $datos['lastName']),
                        'documentId' => $documento,
                        'birthDate' => $datos['birthDate'] ?? null,
                        'gender' => $datos['gender'] ?? 'NOT_SPECIFIED',
                        'phone' => $datos['phone'] ?? null,
                        'email' => $email,
                        'address' => $datos['address'] ?? null,
                        'emergencyContactName' => $datos['emergencyContactName'] ?? null,
                        'emergencyContactPhone' => $datos['emergencyContactPhone'] ?? null,
                        'archivedAt' => null,
                        'archivedByUserId' => null,
                        'userId' => $usuario->id,
                        'createdAt' => $ahora,
                        'updatedAt' => $ahora,
                    ]);
                    $persona = DB::table('persons')->where('id', $personaId)->first();
                } else {
                    if ($personaFila->userId && $personaFila->userId !== $usuario->id) {
                        throw new ExcepcionConflicto(
                            "El documento '{$documento}' ya se encuentra registrado",
                        );
                    }
                    if (! $personaFila->userId) {
                        DB::table('persons')->where('id', $personaFila->id)->update([
                            'userId' => $usuario->id,
                            'updatedAt' => $ahora,
                        ]);
                        $persona = DB::table('persons')->where('id', $personaFila->id)->first();
                    } else {
                        $persona = $personaFila;
                    }
                }

                $profesionalExistente = DB::table('professionals')
                    ->where('personId', $persona->id)
                    ->first();
                if ($profesionalExistente) {
                    throw new ExcepcionConflicto(
                        "Ya existe un profesional con el documento '{$documento}'",
                    );
                }

                $profesionalId = (string) Str::uuid();
                DB::table('professionals')->insert([
                    'id' => $profesionalId,
                    'personId' => $persona->id,
                    'specialty' => (string) $datos['specialty'],
                    'licenseNumber' => $matricula,
                    'isActive' => true,
                    'deactivatedAt' => null,
                    'createdAt' => $ahora,
                    'updatedAt' => $ahora,
                ]);
                $profesional = DB::table('professionals')->where('id', $profesionalId)->first();

                $this->correo->encolarActivacion(
                    $usuario->email,
                    (string) $persona->firstName,
                    $tokenActivacion,
                    $usuario->clinicId,
                );

                $baseUrl = rtrim((string) config('app.url', 'http://localhost:3000'), '/');
                $enlaceActivacion = $baseUrl.'/activate-account?token='.rawurlencode($tokenActivacion);
                $exponerEnlace = config('kinesiology.node_env', config('app.env')) !== 'production';

                $respuesta = [
                    'message' => 'Profesional registrado con estado PENDING. Enlace de activación enviado.',
                    'user' => [
                        'id' => $usuario->id,
                        'email' => $usuario->email,
                        'role' => Roles::STAFF,
                        'roles' => $usuario->roles,
                        'status' => $usuario->status->value,
                        'activationTokenExpiresAt' => FormatoFecha::iso($expiraActivacion),
                    ],
                    'person' => $this->respuestaPersona($persona),
                    'professional' => $this->respuestaProfesional($profesional),
                ];

                if ($exponerEnlace) {
                    $respuesta['activationToken'] = $tokenActivacion;
                    $respuesta['activationLink'] = $enlaceActivacion;
                }

                return $respuesta;
            });
        } catch (QueryException $error) {
            $this->traducirViolacionUnica($error);
            throw $error;
        }

        $this->auditoria->registrar(
            EventoAuditoria::PROFESSIONAL_REGISTERED,
            $actorUserId,
            (string) $resultado['user']['id'],
        );

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{respuesta: array<string, mixed>, refresh_token: string}
     */
    public function activarCuenta(array $datos): array
    {
        $resultado = DB::transaction(function () use ($datos): array {
            $tokenHash = TokenSeguro::hash((string) $datos['token']);
            $fila = DB::table('users')
                ->where('activationTokenHash', $tokenHash)
                ->where('status', EstadoUsuario::PENDIENTE->value)
                ->first();

            if (! $fila) {
                throw new \App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio(
                    'Token de activación inválido o ya utilizado',
                );
            }

            if ($fila->activationTokenExpiresAt) {
                $expiracion = new DateTimeImmutable((string) $fila->activationTokenExpiresAt);
                if ($expiracion < new DateTimeImmutable('now')) {
                    throw new \App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio(
                        'El token de activación ha expirado (24h de validez)',
                    );
                }
            }

            PoliticaContrasena::asegurar((string) $datos['password']);
            $passwordHash = $this->contrasena->hash((string) $datos['password']);

            DB::table('users')->where('id', $fila->id)->update([
                'passwordHash' => $passwordHash,
                'status' => EstadoUsuario::ACTIVO->value,
                'activationTokenHash' => null,
                'activationTokenExpiresAt' => null,
            ]);

            $usuario = $this->usuarios->buscarPorId((string) $fila->id);
            if (! $usuario) {
                throw new ExcepcionNoEncontrada('Usuario no encontrado');
            }

            $accessToken = $this->jwt->emitirParaUsuario(
                $usuario->id,
                $usuario->email,
                $usuario->clinicId,
                $usuario->rolPrimario(),
                $usuario->rolesNormalizados(),
                $usuario->tokenVersion,
            );

            return [
                'message' => 'Cuenta activada exitosamente.',
                'access_token' => $accessToken,
                'user' => $this->respuestaUsuario($usuario),
            ];
        });

        $refreshToken = $this->tokensRefresco->emitir((string) $resultado['user']['id']);

        $this->auditoria->registrar(
            EventoAuditoria::ACCOUNT_ACTIVATED,
            (string) $resultado['user']['id'],
            (string) $resultado['user']['id'],
        );

        return ['respuesta' => $resultado, 'refresh_token' => $refreshToken];
    }

    /**
     * @return array<string, mixed>
     */
    private function respuestaUsuario(Usuario $usuario): array
    {
        return [
            'id' => $usuario->id,
            'email' => $usuario->email,
            'role' => $usuario->rolPrimario(),
            'roles' => $usuario->rolesNormalizados(),
            'status' => $usuario->status->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function respuestaPersona(object $persona): array
    {
        return [
            'id' => $persona->id,
            'firstName' => $persona->firstName,
            'lastName' => $persona->lastName,
            'documentId' => $persona->documentId,
            'birthDate' => $persona->birthDate,
            'gender' => $persona->gender,
            'phone' => $persona->phone,
            'email' => $persona->email,
            'address' => $persona->address,
            'emergencyContactName' => $persona->emergencyContactName,
            'emergencyContactPhone' => $persona->emergencyContactPhone,
            'archivedAt' => FormatoFecha::iso($persona->archivedAt),
            'archivedByUserId' => $persona->archivedByUserId,
            'userId' => $persona->userId,
            'createdAt' => FormatoFecha::iso($persona->createdAt),
            'updatedAt' => FormatoFecha::iso($persona->updatedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function respuestaPaciente(object $paciente): array
    {
        return [
            'id' => $paciente->id,
            'personId' => $paciente->personId,
            'obraSocialId' => $paciente->obraSocialId,
            'prepagaId' => $paciente->prepagaId,
            'healthInsuranceId' => $paciente->healthInsuranceId,
            'clinicId' => $paciente->clinicId,
            'nroAfiliado' => $paciente->nroAfiliado,
            'archivedAt' => FormatoFecha::iso($paciente->archivedAt),
            'archivedByUserId' => $paciente->archivedByUserId,
            'createdAt' => FormatoFecha::iso($paciente->createdAt),
            'updatedAt' => FormatoFecha::iso($paciente->updatedAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function respuestaProfesional(object $profesional): array
    {
        return [
            'id' => $profesional->id,
            'personId' => $profesional->personId,
            'specialty' => $profesional->specialty,
            'licenseNumber' => $profesional->licenseNumber,
            'isActive' => (bool) $profesional->isActive,
            'deactivatedAt' => FormatoFecha::iso($profesional->deactivatedAt),
            'createdAt' => FormatoFecha::iso($profesional->createdAt),
            'updatedAt' => FormatoFecha::iso($profesional->updatedAt),
        ];
    }

    private function traducirViolacionUnica(QueryException $error): void
    {
        $codigo = (string) $error->getCode();
        $mensaje = strtolower($error->getMessage());

        if (
            $codigo === '23000'
            || $codigo === '23505'
            || str_contains($mensaje, 'unique')
            || str_contains($mensaje, 'duplicate')
        ) {
            throw new ExcepcionConflicto(
                'El email, documento o matrícula ya se encuentra registrado',
            );
        }
    }
}
