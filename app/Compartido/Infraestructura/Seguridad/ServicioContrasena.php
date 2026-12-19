<?php

namespace App\Compartido\Infraestructura\Seguridad;

/**
 * Envoltorio de bcrypt compatible con los hashes generados por Node (bcrypt)
 * y por PHP. El costo se mantiene en 10 como en el proyecto original.
 */
class ServicioContrasena
{
    private ?string $hashFicticio = null;

    public function hash(string $contrasena): string
    {
        return password_hash($contrasena, PASSWORD_BCRYPT, [
            'cost' => (int) config('kinesiology.password.bcrypt_cost', 10),
        ]);
    }

    public function verificar(string $contrasena, string $hash): bool
    {
        if ($hash === '') {
            return false;
        }

        // bcrypt de Node usa $2b$/$2a$; PHP crypt espera $2y$.
        $hashCompatible = preg_replace('/^\$2[ab]\$/', '$2y$', $hash) ?? $hash;

        return password_verify($contrasena, $hashCompatible);
    }

    public function verificarContraFicticio(string $contrasena): void
    {
        if ($this->hashFicticio === null) {
            $this->hashFicticio = password_hash('dummy-password-not-used', PASSWORD_BCRYPT, [
                'cost' => (int) config('kinesiology.password.bcrypt_cost', 10),
            ]);
        }

        password_verify($contrasena, $this->hashFicticio);
    }
}
