<?php

namespace Tests;

use App\Modulos\Usuarios\Dominio\Valores\Roles;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

abstract class TestCase extends BaseTestCase
{
    protected function crearClinica(string $nombre = 'Clínica Principal'): string
    {
        $id = (string) Str::uuid();
        DB::table('clinics')->insert([
            'id' => $id,
            'name' => $nombre,
        ]);

        return $id;
    }

    /**
     * @param  array<int, string>  $roles
     * @return array<string, mixed>
     */
    protected function crearUsuario(
        string $email,
        string $password,
        array $roles = ['PATIENT'],
        string $status = 'ACTIVE',
        ?string $clinicId = null,
    ): array {
        $id = (string) Str::uuid();
        $rolesNormalizados = Roles::normalizar(null, $roles);
        $rolPrimario = Roles::rolPrimarioDesdeNormalizados($rolesNormalizados);

        DB::table('users')->insert([
            'id' => $id,
            'email' => strtolower(trim($email)),
            'passwordHash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]),
            'role' => $rolPrimario,
            'roles' => implode(',', $rolesNormalizados),
            'status' => $status,
            'activationTokenHash' => null,
            'activationTokenExpiresAt' => null,
            'tokenVersion' => 0,
            'clinicId' => $clinicId,
            'createdAt' => now(),
        ]);

        return (array) DB::table('users')->where('id', $id)->first();
    }

    /**
     * @return array{access_token: string, refresh_token: ?string, respuesta: TestResponse}
     */
    protected function iniciarSesion(string $email, string $password): array
    {
        $respuesta = $this->postJson('/auth/login', [
            'email' => $email,
            'password' => $password,
        ]);
        $respuesta->assertStatus(200);

        $cookie = $this->obtenerCookie($respuesta, 'refresh_token');

        return [
            'access_token' => (string) $respuesta->json('access_token'),
            'refresh_token' => $cookie?->getValue(),
            'respuesta' => $respuesta,
        ];
    }

    protected function obtenerCookie(TestResponse $respuesta, string $nombre = 'refresh_token'): ?Cookie
    {
        return $respuesta->getCookie($nombre, false);
    }

    protected function extraerTokenDeUrl(string $url): string
    {
        $consulta = parse_url($url, PHP_URL_QUERY);
        parse_str((string) $consulta, $parametros);

        return (string) ($parametros['token'] ?? '');
    }
}
