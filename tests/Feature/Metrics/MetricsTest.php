<?php

namespace Tests\Feature\Metrics;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class MetricsTest extends TestCase
{
    public function test_metrics_endpoint_requires_token_when_configured(): void
    {
        // Configurar token en el entorno de test
        config()->set('metrics.token', 'test-token-12345');

        $respuesta = $this->getJson('/metrics');

        // Sin token proporcionado, debería dar 401
        $respuesta->assertStatus(401);
        $respuesta->assertJsonPath('code', 'UNAUTHORIZED');
        $respuesta->assertJsonPath('message', 'Invalid metrics token');
    }

    public function test_metrics_endpoint_with_valid_token(): void
    {
        // Configurar token en el entorno de test
        config()->set('metrics.token', 'test-token-12345');

        $respuesta = $this->getJson('/metrics', [
            'HTTP_AUTHORIZATION' => 'Bearer test-token-12345',
        ]);

        $respuesta->assertStatus(200);
        $respuesta->assertJson(['metrics' => 'rendered']);
    }
}