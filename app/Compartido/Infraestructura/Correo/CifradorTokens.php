<?php

namespace App\Compartido\Infraestructura\Correo;

use RuntimeException;

/**
 * Cifra enlaces con tokens (activación, restablecimiento) con AES-256-GCM.
 * Formato compatible con TokenCipher del proyecto NestJS:
 * base64(iv).base64(tag).base64(ciphertext)
 */
class CifradorTokens
{
    private string $clave;

    public function __construct()
    {
        $secreto = (string) config('kinesiology.mail.encryption_key', '');
        if ($secreto === '' || strlen($secreto) < 32) {
            throw new RuntimeException(
                'MAIL_ENCRYPTION_KEY o JWT_SECRET debe tener al menos 32 caracteres',
            );
        }
        $this->clave = hash('sha256', $secreto, true);
    }

    public function cifrar(string $valor): string
    {
        $iv = random_bytes(12);
        $etiqueta = '';
        $cifrado = openssl_encrypt(
            $valor,
            'aes-256-gcm',
            $this->clave,
            OPENSSL_RAW_DATA,
            $iv,
            $etiqueta,
            '',
            16,
        );
        if ($cifrado === false) {
            throw new RuntimeException('No se pudo cifrar el token');
        }

        return implode('.', [
            base64_encode($iv),
            base64_encode($etiqueta),
            base64_encode($cifrado),
        ]);
    }

    public function descifrar(string $valor): string
    {
        $partes = explode('.', $valor);
        if (count($partes) !== 3) {
            throw new RuntimeException('Invalid encrypted payload');
        }

        [$ivCodificado, $etiquetaCodificada, $cifradoCodificado] = $partes;
        $resultado = openssl_decrypt(
            base64_decode($cifradoCodificado, true) ?: '',
            'aes-256-gcm',
            $this->clave,
            OPENSSL_RAW_DATA,
            base64_decode($ivCodificado, true) ?: '',
            base64_decode($etiquetaCodificada, true) ?: '',
        );

        if ($resultado === false) {
            throw new RuntimeException('Invalid encrypted payload');
        }

        return $resultado;
    }
}
