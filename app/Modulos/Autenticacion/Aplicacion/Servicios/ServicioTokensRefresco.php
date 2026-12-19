<?php

namespace App\Modulos\Autenticacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Infraestructura\Http\ContextoPeticion;
use App\Modulos\Autenticacion\Dominio\Contratos\RepositorioTokensRefresco;
use App\Modulos\Autenticacion\Dominio\TokenSeguro;
use App\Modulos\Auditoria\Aplicacion\ServicioAuditoria;
use App\Modulos\Auditoria\Dominio\EventoAuditoria;
use App\Modulos\Usuarios\Dominio\Contratos\RepositorioUsuarios;
use App\Modulos\Usuarios\Dominio\Entidades\Usuario;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;

/** Emisión, rotación y revocación de refresh tokens opacos. */
class ServicioTokensRefresco
{
    public function __construct(
        private readonly RepositorioTokensRefresco $repositorio,
        private readonly RepositorioUsuarios $usuarios,
        private readonly ContextoPeticion $contexto,
        private readonly ServicioAuditoria $auditoria,
    ) {
    }

    public function emitir(string $userId): string
    {
        $token = TokenSeguro::generarHex(48);
        $familyId = (string) Str::uuid();
        $ahora = $this->ahora();

        $this->repositorio->insertar([
            'id' => (string) Str::uuid(),
            'userId' => $userId,
            'tokenHash' => TokenSeguro::hash($token),
            'familyId' => $familyId,
            'expiresAt' => $this->expiracion($ahora),
            'userAgent' => $this->contexto->userAgent(),
            'ip' => $this->contexto->ip(),
            'createdAt' => $ahora,
        ]);

        return $token;
    }

    /**
     * @return array{token: string, usuario: Usuario}
     */
    public function rotar(string $tokenPlano): array
    {
        $tokenHash = TokenSeguro::hash($tokenPlano);

        $resultado = $this->repositorio->transaccion(function () use ($tokenHash): array {
            $actual = $this->repositorio->buscarPorHashBloqueado($tokenHash);

            if (! $actual) {
                return ['estado' => 'invalido'];
            }

            if ($actual['revokedAt'] !== null) {
                $this->repositorio->revocarFamilia((string) $actual['familyId']);

                return [
                    'estado' => 'reuso',
                    'userId' => (string) $actual['userId'],
                ];
            }

            if ($actual['expiresAt'] instanceof DateTimeImmutable
                && $actual['expiresAt']->getTimestamp() <= time()) {
                return ['estado' => 'expirado'];
            }

            $usuario = $this->usuarios->buscarPorId((string) $actual['userId']);
            if (! $usuario || ! $usuario->estaActivo()) {
                return ['estado' => 'no_habilitado'];
            }

            $ahora = $this->ahora();
            $nuevoToken = TokenSeguro::generarHex(48);
            $nuevoId = (string) Str::uuid();

            $this->repositorio->insertar([
                'id' => $nuevoId,
                'userId' => $usuario->id,
                'tokenHash' => TokenSeguro::hash($nuevoToken),
                'familyId' => $actual['familyId'],
                'expiresAt' => $this->expiracion($ahora),
                'userAgent' => $this->contexto->userAgent(),
                'ip' => $this->contexto->ip(),
                'createdAt' => $ahora,
            ]);

            $this->repositorio->marcarRevocado((string) $actual['id'], $nuevoId);

            return [
                'estado' => 'ok',
                'token' => $nuevoToken,
                'usuario' => $usuario,
            ];
        });

        if ($resultado['estado'] === 'reuso') {
            $this->auditoria->registrar(
                EventoAuditoria::REFRESH_TOKEN_REUSE,
                null,
                (string) $resultado['userId'],
            );
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada(
                'Refresh token inválido',
            );
        }

        if ($resultado['estado'] === 'invalido') {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada(
                'Refresh token inválido',
            );
        }
        if ($resultado['estado'] === 'expirado') {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada(
                'Refresh token expirado',
            );
        }
        if ($resultado['estado'] === 'no_habilitado') {
            throw new \App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada(
                'Usuario no habilitado',
            );
        }

        return [
            'token' => $resultado['token'],
            'usuario' => $resultado['usuario'],
        ];
    }

    public function revocar(string $tokenPlano): void
    {
        if ($tokenPlano === '') {
            return;
        }

        $this->repositorio->revocarPorHash(TokenSeguro::hash($tokenPlano));
    }

    public function revocarTodos(string $userId): int
    {
        return $this->repositorio->revocarTodosPorUsuario($userId);
    }

    public function limpiarExpirados(): int
    {
        return $this->repositorio->eliminarExpirados($this->ahora());
    }

    private function ahora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function expiracion(DateTimeImmutable $ahora): DateTimeImmutable
    {
        $dias = (int) config('kinesiology.refresh.ttl_days', 30);
        if ($dias <= 0) {
            $dias = 30;
        }

        return $ahora->modify("+{$dias} days");
    }
}
