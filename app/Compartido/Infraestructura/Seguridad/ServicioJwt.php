<?php

namespace App\Compartido\Infraestructura\Seguridad;

use App\Compartido\Dominio\Excepciones\ExcepcionNoAutorizada;
use DateTimeImmutable;
use DateTimeZone;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use RuntimeException;
use Throwable;

/**
 * Emisión y validación de access tokens JWT HS256 con los mismos claims que
 * el proyecto NestJS: sub, email, clinicId, role, roles, ver.
 */
class ServicioJwt
{
    private Configuration $configuracion;

    private string $secreto;

    public function __construct()
    {
        $secreto = (string) config('kinesiology.jwt.secret', '');
        if ($secreto === '' || strlen($secreto) < 32) {
            throw new RuntimeException(
                'JWT_SECRET must be defined and at least 32 characters long',
            );
        }
        $this->secreto = $secreto;
        $this->configuracion = Configuration::forSymmetricSigner(
            new Sha256(),
            InMemory::plainText($secreto),
        );
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function emitirParaUsuario(
        string $userId,
        string $email,
        ?string $clinicId,
        string $role,
        array $roles,
        int $tokenVersion,
    ): string {
        $ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $ttlSegundos = $this->ttlEnSegundos((string) config('kinesiology.jwt.access_ttl', '15m'));
        $expiracion = $ahora->modify("+{$ttlSegundos} seconds");

        $constructor = $this->configuracion->builder()
            ->issuedAt($ahora)
            ->expiresAt($expiracion)
            ->relatedTo($userId)
            ->withClaim('email', $email)
            ->withClaim('clinicId', $clinicId)
            ->withClaim('role', $role)
            ->withClaim('roles', array_values($roles))
            ->withClaim('ver', $tokenVersion);

        return $constructor->getToken(
            $this->configuracion->signer(),
            $this->configuracion->signingKey(),
        )->toString();
    }

    /**
     * @return array<string, mixed>
     */
    public function decodificar(string $jwt): array
    {
        try {
            $token = $this->configuracion->parser()->parse($jwt);
            $constraint = new SignedWith(
                $this->configuracion->signer(),
                $this->configuracion->verificationKey(),
            );
            if (! $this->configuracion->validator()->validate($token, $constraint)) {
                throw new ExcepcionNoAutorizada('Token inválido');
            }

            $claims = $token->claims();
            if (! $claims->has(RegisteredClaims::EXPIRATION_TIME)) {
                throw new ExcepcionNoAutorizada('Token inválido');
            }

            $expiracion = $claims->get(RegisteredClaims::EXPIRATION_TIME);
            if (! $expiracion instanceof DateTimeImmutable) {
                $expiracion = new DateTimeImmutable((string) $expiracion);
            }
            if ($expiracion->getTimestamp() <= time()) {
                throw new ExcepcionNoAutorizada('Token expirado');
            }

            return [
                'sub' => $claims->get(RegisteredClaims::SUBJECT),
                'email' => $claims->get('email'),
                'clinicId' => $claims->get('clinicId'),
                'role' => $claims->get('role'),
                'roles' => (array) $claims->get('roles', []),
                'ver' => $claims->get('ver'),
                'exp' => $expiracion->getTimestamp(),
                'iat' => $claims->has(RegisteredClaims::ISSUED_AT)
                    ? $claims->get(RegisteredClaims::ISSUED_AT)->getTimestamp()
                    : null,
            ];
        } catch (ExcepcionNoAutorizada $e) {
            throw $e;
        } catch (Throwable) {
            throw new ExcepcionNoAutorizada('Token inválido');
        }
    }

    /**
     * Extrae las claims sin verificar la firma (para logout y metadatos).
     *
     * @return array<string, mixed>|null
     */
    public function cargaSinValidar(string $jwt): ?array
    {
        $partes = explode('.', $jwt);
        if (count($partes) !== 3) {
            return null;
        }

        $payload = strtr($partes[1], '-_', '+/');
        $payload .= str_repeat('=', (4 - strlen($payload) % 4) % 4);
        $decodificado = base64_decode($payload, true);
        if ($decodificado === false) {
            return null;
        }

        $carga = json_decode($decodificado, true);

        return is_array($carga) ? $carga : null;
    }

    private function ttlEnSegundos(string $ttl): int
    {
        $ttl = trim($ttl);
        if (is_numeric($ttl)) {
            return max(1, (int) $ttl);
        }

        if (preg_match('/^(\d+)([smhd])$/', $ttl, $coincidencias) === 1) {
            $valor = (int) $coincidencias[1];
            $unidad = $coincidencias[2];

            return max(1, match ($unidad) {
                's' => $valor,
                'm' => $valor * 60,
                'h' => $valor * 3600,
                'd' => $valor * 86400,
                default => 15 * 60,
            });
        }

        return 15 * 60;
    }
}
