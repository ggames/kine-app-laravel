<?php

namespace App\Compartido\Infraestructura\Http;

/**
 * Contexto de la petición HTTP actual (request id, IP, user agent).
 * Se registra como singleton y el middleware AsignarIdPeticion lo renueva en
 * cada petición.
 */
class ContextoPeticion
{
    private ?string $requestId = null;

    private ?string $ip = null;

    private ?string $userAgent = null;

    public function establecer(?string $requestId, ?string $ip, ?string $userAgent): void
    {
        $this->requestId = $requestId;
        $this->ip = $ip;
        $this->userAgent = $userAgent;
    }

    public function limpiar(): void
    {
        $this->requestId = null;
        $this->ip = null;
        $this->userAgent = null;
    }

    public function requestId(): ?string
    {
        return $this->requestId;
    }

    public function ip(): ?string
    {
        return $this->ip;
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }
}
