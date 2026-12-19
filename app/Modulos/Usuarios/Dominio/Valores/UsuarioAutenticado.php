<?php

namespace App\Modulos\Usuarios\Dominio\Valores;

/** Identidad autenticada extraída del access token y validada contra la base. */
final class UsuarioAutenticado
{
    /**
     * @param  array<int, string>  $roles
     */
    public function __construct(
        public readonly string $userId,
        public readonly string $email,
        public readonly ?string $clinicId,
        public readonly string $role,
        public readonly array $roles,
        public readonly int $tokenVersion,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function rolesNormalizados(): array
    {
        return Roles::normalizar($this->role, $this->roles);
    }
}
