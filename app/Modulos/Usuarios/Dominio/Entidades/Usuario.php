<?php

namespace App\Modulos\Usuarios\Dominio\Entidades;

use App\Modulos\Usuarios\Dominio\Valores\EstadoUsuario;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use DateTimeImmutable;

/** Entidad de dominio del usuario de autenticación. */
final class Usuario
{
    /**
     * @param  array<int, string>  $roles
     */
    public function __construct(
        public string $id,
        public string $email,
        public string $passwordHash,
        public string $role,
        public array $roles,
        public EstadoUsuario $status,
        public ?string $activationTokenHash = null,
        public ?DateTimeImmutable $activationTokenExpiresAt = null,
        public int $tokenVersion = 0,
        public ?string $clinicId = null,
        public ?DateTimeImmutable $createdAt = null,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function rolesNormalizados(): array
    {
        return Roles::normalizar($this->role, $this->roles);
    }

    public function rolPrimario(): string
    {
        return Roles::rolPrimario($this->role, $this->roles);
    }

    public function estaActivo(): bool
    {
        return $this->status === EstadoUsuario::ACTIVO;
    }

    public function aContextoAutenticado(): UsuarioAutenticado
    {
        return new UsuarioAutenticado(
            $this->id,
            $this->email,
            $this->clinicId,
            $this->rolPrimario(),
            $this->rolesNormalizados(),
            $this->tokenVersion,
        );
    }
}
