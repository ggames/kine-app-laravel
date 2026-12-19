<?php

namespace Tests\Feature\Notificaciones;

use App\Compartido\Infraestructura\Correo\CifradorTokens;
use App\Compartido\Infraestructura\Correo\ProcesadorOutboxCorreos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class OutboxProcessorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'kinesiology.mail.enabled' => true,
            'kinesiology.mail.max_attempts' => 3,
            'kinesiology.mail.from' => 'no-reply@test.local',
            'kinesiology.mail.from_name' => 'Kine Test',
            'kinesiology.mail.encryption_key' => str_repeat('k', 32),
            'app.name' => 'KineTest',
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function insertarOutbox(string $template, array $payload, array $extra = []): string
    {
        $id = (string) Str::uuid();
        DB::table('email_outbox')->insert(array_merge([
            'id' => $id,
            'to' => 'user@test.com',
            'template' => $template,
            'clinicId' => null,
            'payload' => json_encode($payload),
            'status' => 'PENDING',
            'attempts' => 0,
            'nextAttemptAt' => now()->subMinute(),
            'sentAt' => null,
            'lastError' => null,
            'createdAt' => now(),
            'updatedAt' => now(),
        ], $extra));

        return $id;
    }

    public function test_no_procesa_cuando_mail_deshabilitado(): void
    {
        config(['kinesiology.mail.enabled' => false]);
        Mail::fake();
        $id = $this->insertarOutbox('welcome', ['firstName' => 'Ana']);

        $resultado = app(ProcesadorOutboxCorreos::class)->procesar();

        $this->assertSame(['claimed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0], $resultado);
        Mail::assertNothingSent();
        $this->assertDatabaseHas('email_outbox', ['id' => $id, 'status' => 'PENDING']);
    }

    public function test_envia_pendiente_y_marca_sent_limpiando_payload(): void
    {
        Mail::fake();
        $id = $this->insertarOutbox('welcome', ['firstName' => 'Ana']);

        $resultado = app(ProcesadorOutboxCorreos::class)->procesar();

        $this->assertSame(1, $resultado['claimed']);
        $this->assertSame(1, $resultado['sent']);

        $fila = DB::table('email_outbox')->where('id', $id)->first();
        $this->assertSame('SENT', $fila->status);
        $this->assertNotNull($fila->sentAt);
        $this->assertNull($fila->lastError);
        $this->assertSame('{}', $fila->payload);
    }

    public function test_descifra_activation_url_y_envia(): void
    {
        Mail::fake();
        $cifrador = app(CifradorTokens::class);
        $encrypted = $cifrador->cifrar('https://app.test/activate-account?token=abc');
        $id = $this->insertarOutbox('activation', [
            'firstName' => 'Ana',
            'encryptedActivationUrl' => $encrypted,
        ]);

        $resultado = app(ProcesadorOutboxCorreos::class)->procesar();

        $this->assertSame(1, $resultado['sent']);
        $fila = DB::table('email_outbox')->where('id', $id)->first();
        $this->assertSame('SENT', $fila->status);
    }

    public function test_fallo_reintenta_y_luego_marca_failed(): void
    {
        Mail::shouldReceive('html')->andThrow(new \RuntimeException('SMTP down'));

        $id = $this->insertarOutbox('welcome', ['firstName' => 'Ana'], ['attempts' => 0]);

        $r1 = app(ProcesadorOutboxCorreos::class)->procesar();
        $this->assertSame(1, $r1['failed']);
        $fila = DB::table('email_outbox')->where('id', $id)->first();
        $this->assertSame('PENDING', $fila->status);
        $this->assertSame(1, (int) $fila->attempts);
        $this->assertStringContainsString('SMTP down', (string) $fila->lastError);

        // segundo intento (aún pendiente porque nextAttemptAt se puso al futuro; lo forzamos)
        DB::table('email_outbox')->where('id', $id)->update(['nextAttemptAt' => now()->subMinute(), 'status' => 'PENDING']);
        app(ProcesadorOutboxCorreos::class)->procesar();
        $fila = DB::table('email_outbox')->where('id', $id)->first();
        $this->assertSame('PENDING', $fila->status);
        $this->assertSame(2, (int) $fila->attempts);

        // tercer intento => FAILED (max_attempts=3)
        DB::table('email_outbox')->where('id', $id)->update(['nextAttemptAt' => now()->subMinute(), 'status' => 'PENDING']);
        app(ProcesadorOutboxCorreos::class)->procesar();
        $fila = DB::table('email_outbox')->where('id', $id)->first();
        $this->assertSame('FAILED', $fila->status);
        $this->assertSame(3, (int) $fila->attempts);
    }

    public function test_respeta_preferencias_y_permite_activacion(): void
    {
        Mail::fake();
        $usuario = $this->crearUsuario('user@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', null);
        DB::table('notification_preferences')->insert([
            'userId' => $usuario['id'],
            'emailEnabled' => true,
            'appointmentReminders' => false,
            'appointmentChanges' => true,
            'updatedAt' => now(),
        ]);

        $reminderId = $this->insertarOutbox('appointment_reminder', [
            'firstName' => 'Ana',
            'date' => '2026-12-10',
            'time' => '09:00',
            'professionalName' => 'Lic. Test',
        ]);
        $cifrador = app(CifradorTokens::class);
        $activationId = $this->insertarOutbox('activation', [
            'firstName' => 'Ana',
            'encryptedActivationUrl' => $cifrador->cifrar('https://app.test/activate-account?token=abc'),
        ]);

        $resultado = app(ProcesadorOutboxCorreos::class)->procesar(10);

        $this->assertSame(2, $resultado['claimed']);
        $this->assertSame(1, $resultado['sent']);
        $this->assertSame(1, $resultado['failed']);

        $reminder = DB::table('email_outbox')->where('id', $reminderId)->first();
        $this->assertSame('FAILED', $reminder->status);
        $this->assertStringContainsString('appointment reminders disabled', (string) $reminder->lastError);

        $activation = DB::table('email_outbox')->where('id', $activationId)->first();
        $this->assertSame('SENT', $activation->status);
    }

    public function test_comando_artisan_procesa_outbox(): void
    {
        Mail::fake();
        $this->insertarOutbox('welcome', ['firstName' => 'Ana']);

        $this->artisan('sistema:procesar-outbox-correos --limit=5')
            ->assertExitCode(0)
            ->expectsOutputToContain('Outbox procesado: claimed=1 sent=1 failed=0 skipped=0');

        $this->assertDatabaseHas('email_outbox', ['status' => 'SENT']);
    }
}
