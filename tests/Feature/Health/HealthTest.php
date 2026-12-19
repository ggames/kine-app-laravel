<?php

namespace Tests\Feature\Health;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_check_returns_ok(): void
    {
        $respuesta = $this->getJson('/health/check');

        $respuesta->assertStatus(200);
        $respuesta->assertJsonStructure([
            'statusCode', 'code', 'message', 'error', 'requestId', 'path', 'timestamp',
        ]);
        $respuesta->assertHeader('X-API-Version', '1');
        $this->assertNotEmpty($respuesta->headers->get('X-Request-Id'));
    }
}