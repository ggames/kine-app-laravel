<?php

namespace Tests\Feature\HistoriasClinicas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdjuntosTest extends TestCase
{
    use RefreshDatabase;

    private string $directorio;

    private string $clinicaId;

    private string $patientId;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directorio = sys_get_temp_dir().'/adjuntos-test-'.Str::uuid();
        config(['kinesiology.attachments.upload_dir' => $this->directorio]);

        $this->clinicaId = $this->crearClinica('Clínica Adjuntos');
        $this->patientId = $this->crearPaciente($this->clinicaId);

        $admin = $this->crearUsuario('admin-adjuntos@test.com', 'Password1234', ['ADMIN']);
        $this->token = $this->iniciarSesion($admin['email'], 'Password1234')['access_token'];
    }

    protected function tearDown(): void
    {
        $this->eliminarDirectorio($this->directorio);
        parent::tearDown();
    }

    public function test_guarda_archivo_y_registra_adjunto_con_base64(): void
    {
        $contenido = 'contenido';

        $respuesta = $this->conToken()->postJson('/attachments', [
            'patientId' => $this->patientId,
            'fileName' => 'informe.pdf',
            'mimeType' => 'application/pdf',
            'contentBase64' => base64_encode($contenido),
        ]);

        $respuesta->assertStatus(201)
            ->assertJsonPath('patientId', $this->patientId)
            ->assertJsonPath('clinicId', $this->clinicaId)
            ->assertJsonPath('fileName', 'informe.pdf')
            ->assertJsonPath('mimeType', 'application/pdf')
            ->assertJsonPath('sizeBytes', strlen($contenido))
            ->assertJsonPath('deletedAt', null);

        $id = (string) $respuesta->json('id');
        $this->assertNotSame('', $id);

        $this->assertDatabaseHas('clinical_attachments', [
            'id' => $id,
            'patientId' => $this->patientId,
            'clinicId' => $this->clinicaId,
            'fileName' => 'informe.pdf',
            'mimeType' => 'application/pdf',
            'sizeBytes' => strlen($contenido),
            'checksum' => hash('sha256', $contenido),
        ]);

        $storagePath = (string) $respuesta->json('storagePath');
        $this->assertFileExists($storagePath);
        $this->assertSame($contenido, file_get_contents($storagePath));
    }

    public function test_sanitiza_el_nombre_del_archivo(): void
    {
        $respuesta = $this->conToken()->postJson('/attachments', [
            'patientId' => $this->patientId,
            'fileName' => '../../evil name!.txt',
            'mimeType' => 'application/pdf',
            'contentBase64' => base64_encode('x'),
        ]);

        $respuesta->assertStatus(201);

        $storageKey = (string) $respuesta->json('storageKey');
        $this->assertStringContainsString('evil_name_.txt', $storageKey);
        $this->assertStringNotContainsString('..', $storageKey);
        $this->assertStringNotContainsString('/', $storageKey);
        $this->assertStringNotContainsString(' ', $storageKey);

        $storagePath = (string) $respuesta->json('storagePath');
        $this->assertStringNotContainsString('..', $storagePath);
    }

    public function test_subida_por_multipart(): void
    {
        $archivo = UploadedFile::fake()
            ->createWithContent('informe.pdf', 'contenido multipart')
            ->mimeType('application/pdf');

        $respuesta = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post('/attachments/multipart', [
                'patientId' => $this->patientId,
                'file' => $archivo,
            ]);

        $respuesta->assertStatus(201)
            ->assertJsonPath('fileName', 'informe.pdf')
            ->assertJsonPath('mimeType', 'application/pdf')
            ->assertJsonPath('sizeBytes', strlen('contenido multipart'));

        $storagePath = (string) $respuesta->json('storagePath');
        $this->assertSame('contenido multipart', file_get_contents($storagePath));
    }

    public function test_lista_adjuntos_vigentes_del_paciente(): void
    {
        $primero = $this->crearAdjunto('primero.pdf');
        $segundo = $this->crearAdjunto('segundo.pdf');
        $archivado = $this->crearAdjunto('archivado.pdf');
        $this->conToken()->postJson('/attachments/'.$archivado.'/archive')->assertStatus(200);

        $respuesta = $this->conToken()->getJson('/attachments?patientId='.$this->patientId);

        $respuesta->assertStatus(200);
        $this->assertIsArray($respuesta->json());
        $ids = array_column($respuesta->json(), 'id');
        $this->assertCount(2, $ids);
        $this->assertContains($primero, $ids);
        $this->assertContains($segundo, $ids);
        $this->assertNotContains($archivado, $ids);
        $this->assertSame($segundo, $ids[0], 'Debe ordenar por createdAt descendente');
    }

    public function test_adjunto_inexistente_devuelve_404(): void
    {
        $id = (string) Str::uuid();

        $this->conToken()->getJson('/attachments/'.$id)
            ->assertStatus(404)
            ->assertJsonPath('code', 'NOT_FOUND')
            ->assertJsonPath('message', 'Adjunto '.$id.' no encontrado');
    }

    public function test_descarga_contenido_en_base64(): void
    {
        $id = $this->crearAdjunto('nota.pdf', 'hola');

        $respuesta = $this->conToken()->getJson('/attachments/'.$id.'/download');

        $respuesta->assertStatus(200)
            ->assertJsonPath('fileName', 'nota.pdf')
            ->assertJsonPath('mimeType', 'application/pdf');

        $this->assertSame(
            'hola',
            base64_decode((string) $respuesta->json('contentBase64'), true),
        );
    }

    public function test_archivar_y_restaurar(): void
    {
        $id = $this->crearAdjunto('archivable.pdf');

        $archivado = $this->conToken()->postJson('/attachments/'.$id.'/archive');
        $archivado->assertStatus(200)->assertJsonPath('deletedAt', fn ($valor) => $valor !== null);
        $this->assertNotNull(DB::table('clinical_attachments')->where('id', $id)->value('deletedAt'));

        $this->conToken()->postJson('/attachments/'.$id.'/archive')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Adjunto '.$id.' ya está archivado');

        $restaurado = $this->conToken()->postJson('/attachments/'.$id.'/restore');
        $restaurado->assertStatus(200)->assertJsonPath('deletedAt', null);
        $this->assertNull(DB::table('clinical_attachments')->where('id', $id)->value('deletedAt'));

        $this->conToken()->postJson('/attachments/'.$id.'/restore')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Adjunto '.$id.' no está archivado');
    }

    public function test_rechaza_mime_no_permitido(): void
    {
        $respuesta = $this->conToken()->postJson('/attachments', [
            'patientId' => $this->patientId,
            'fileName' => 'virus.exe',
            'mimeType' => 'application/x-msdownload',
            'contentBase64' => base64_encode('x'),
        ]);

        $respuesta->assertStatus(400);
        $this->assertStringContainsString(
            'Tipo MIME no permitido: application/x-msdownload',
            (string) $respuesta->json('message'),
        );
    }

    public function test_rechaza_archivo_demasiado_grande(): void
    {
        $respuesta = $this->conToken()->postJson('/attachments', [
            'patientId' => $this->patientId,
            'fileName' => 'grande.pdf',
            'mimeType' => 'application/pdf',
            'contentBase64' => base64_encode(str_repeat('a', (10 * 1024 * 1024) + 1)),
        ]);

        $respuesta->assertStatus(400);
        $this->assertStringContainsString(
            'Archivo demasiado grande',
            (string) $respuesta->json('message'),
        );
    }

    public function test_requiere_autenticacion(): void
    {
        $this->getJson('/attachments?patientId='.$this->patientId)->assertStatus(401);
        $this->postJson('/attachments', [])->assertStatus(401);
    }

    public function test_paciente_dueno_puede_leer_sus_adjuntos(): void
    {
        $id = $this->crearAdjunto('propio.pdf');

        $dueno = $this->crearUsuario('dueno@test.com', 'Password1234', ['PATIENT'], 'ACTIVE', $this->clinicaId);
        DB::table('persons')
            ->where('id', DB::table('patients')->where('id', $this->patientId)->value('personId'))
            ->update(['userId' => $dueno['id']]);

        $token = $this->iniciarSesion('dueno@test.com', 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/attachments/'.$id)
            ->assertStatus(200)
            ->assertJsonPath('id', $id);
    }

    public function test_usuario_de_otra_clinica_no_puede_leer_adjuntos(): void
    {
        $id = $this->crearAdjunto('privado.pdf');

        $otraClinica = $this->crearClinica('Clínica Otra');
        $clinicAdmin = $this->crearUsuario(
            'admin-otra@test.com',
            'Password1234',
            ['CLINIC_ADMIN'],
            'ACTIVE',
            $otraClinica,
        );
        $token = $this->iniciarSesion($clinicAdmin['email'], 'Password1234')['access_token'];

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/attachments/'.$id)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Paciente '.$this->patientId.' no encontrado');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/attachments?patientId='.$this->patientId)
            ->assertStatus(404);
    }

    private function conToken(): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token);
    }

    private function crearAdjunto(string $fileName, string $contenido = 'contenido'): string
    {
        $respuesta = $this->conToken()->postJson('/attachments', [
            'patientId' => $this->patientId,
            'fileName' => $fileName,
            'mimeType' => 'application/pdf',
            'contentBase64' => base64_encode($contenido),
        ]);
        $respuesta->assertStatus(201);

        return (string) $respuesta->json('id');
    }

    private function crearPaciente(string $clinicaId): string
    {
        $personId = (string) Str::uuid();
        $patientId = (string) Str::uuid();

        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Ana',
            'lastName' => 'Gómez',
            'documentId' => (string) random_int(10000000, 99999999),
        ]);

        DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $clinicaId,
        ]);

        return $patientId;
    }

    private function eliminarDirectorio(string $directorio): void
    {
        if (! is_dir($directorio)) {
            return;
        }

        $archivos = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($archivos as $archivo) {
            if ($archivo->isDir()) {
                @rmdir($archivo->getPathname());
            } else {
                @unlink($archivo->getPathname());
            }
        }

        @rmdir($directorio);
    }
}
