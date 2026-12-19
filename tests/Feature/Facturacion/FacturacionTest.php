<?php

namespace Tests\Feature\Facturacion;

use App\Modulos\Facturacion\Aplicacion\Servicios\InvoicesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FacturacionTest extends TestCase
{
    use RefreshDatabase;

    private string $clinicaA;
    private string $clinicaB;

    protected function setUp(): void
    {
        parent::setUp();
        InvoicesService::reiniciarOverride();
        config(['kinesiology.facturacion.enabled' => false]);
        $this->clinicaA = $this->crearClinica('Clínica A');
        $this->clinicaB = $this->crearClinica('Clínica B');
    }

    private function token(string $email): string
    {
        Cache::flush();

        return $this->iniciarSesion($email, 'Password1234')['access_token'];
    }

    private function conToken(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /**
     * @return array{userId:string,personId:string,patientId:string}
     */
    private function crearPaciente(string $email, string $clinicId): array
    {
        $usuario = $this->crearUsuario($email, 'Password1234', ['PATIENT'], 'ACTIVE', $clinicId);
        $personId = (string) Str::uuid();
        DB::table('persons')->insert([
            'id' => $personId,
            'firstName' => 'Juan',
            'lastName' => 'Pérez',
            'documentId' => (string) random_int(10000000, 99999999),
            'gender' => 'NOT_SPECIFIED',
            'userId' => $usuario['id'],
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);
        $patientId = (string) Str::uuid();
        DB::table('patients')->insert([
            'id' => $patientId,
            'personId' => $personId,
            'clinicId' => $clinicId,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return ['userId' => (string) $usuario['id'], 'personId' => $personId, 'patientId' => $patientId];
    }

    public function test_billing_config_crud_y_scope(): void
    {
        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $this->crearUsuario('staffB@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaB);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenA = $this->token('staffA@test.com');
        $tokenB = $this->token('staffB@test.com');

        $this->getJson('/invoices/billing-config')->assertStatus(401);

        // get-or-create defaults para clínica del usuario
        $resp = $this->conToken($tokenA)->getJson('/invoices/billing-config');
        $resp->assertStatus(200)
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('razonSocial', '')
            ->assertJsonPath('cuit', '')
            ->assertJsonPath('condicionIva', 'MONOTRIBUTO')
            ->assertJsonPath('puntoVenta', 1)
            ->assertJsonPath('tipoComprobanteDefault', 'FACTURA_C')
            ->assertJsonPath('conceptoDefault', 'Sesión de Kinesiología y Fisioterapia')
            ->assertJsonPath('precioDefault', 0)
            ->assertJsonPath('alicuotaIvaDefault', 0)
            ->assertJsonPath('facturacionElectronicaHabilitada', true)
            ->assertJsonPath('modoAfip', 'HOMOLOGACION')
            ->assertJsonPath('proximoNumeroFactura', 1)
            ->assertJsonPath('mostrarDatosBancariosEnComprobante', true);

        // POST conflicto (ya existe)
        $this->conToken($tokenA)->postJson('/invoices/billing-config', [
            'clinicId' => $this->clinicaA,
            'razonSocial' => 'Mi Clinica',
            'cuit' => '20-12345678-9',
            'condicionIva' => 'MONOTRIBUTO',
        ])->assertStatus(409);

        // PUT upsert/update
        $upd = $this->conToken($tokenA)->putJson('/invoices/billing-config/'.$this->clinicaA, [
            'razonSocial' => 'Clínica A SRL',
            'cuit' => '30-12345678-9',
            'condicionIva' => 'RESPONSABLE_INSCRIPTO',
            'puntoVenta' => 2,
            'precioDefault' => 15000,
        ]);
        $upd->assertStatus(200)
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('razonSocial', 'Clínica A SRL')
            ->assertJsonPath('cuit', '30-12345678-9')
            ->assertJsonPath('condicionIva', 'RESPONSABLE_INSCRIPTO')
            ->assertJsonPath('puntoVenta', 2)
            ->assertJsonPath('precioDefault', 15000);

        // GET por clinicId
        $this->conToken($tokenA)->getJson('/invoices/billing-config/'.$this->clinicaA)
            ->assertStatus(200)
            ->assertJsonPath('razonSocial', 'Clínica A SRL');

        // No-admin no puede ver otra clínica
        $this->conToken($tokenA)->getJson('/invoices/billing-config/'.$this->clinicaB)->assertStatus(403);
        $this->conToken($tokenB)->getJson('/invoices/billing-config/'.$this->clinicaA)->assertStatus(403);

        // Admin puede ver cualquiera (con header)
        $this->conToken($tokenAdmin)->withHeader('X-Clinic-Id', $this->clinicaB)->getJson('/invoices/billing-config')
            ->assertStatus(200)
            ->assertJsonPath('clinicId', $this->clinicaB);
        $this->flushHeaders();

        // DELETE
        $this->conToken($tokenA)->deleteJson('/invoices/billing-config/'.$this->clinicaA)->assertStatus(204);
        // GET por clinicId tras delete => null
        $resp = $this->conToken($tokenA)->getJson('/invoices/billing-config/'.$this->clinicaA);
        $resp->assertStatus(200);
        $this->assertTrue($resp->json() === null || $resp->json() === []);
        // GET base recrea defaults (get-or-create)
        $this->conToken($tokenA)->getJson('/invoices/billing-config')
            ->assertStatus(200)
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('razonSocial', '');
        // eliminar de nuevo (recreada)
        $this->conToken($tokenA)->deleteJson('/invoices/billing-config/'.$this->clinicaA)->assertStatus(204);
        $this->conToken($tokenA)->deleteJson('/invoices/billing-config/'.$this->clinicaA)->assertStatus(404);
    }

    public function test_facturas_crear_listar_cancelar_y_pagar(): void
    {
        config(['kinesiology.facturacion.enabled' => true]);

        $this->crearUsuario('admin@test.com', 'Password1234', ['ADMIN']);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $tokenAdmin = $this->token('admin@test.com');
        $tokenA = $this->token('staffA@test.com');

        $pacA = $this->crearPaciente('p1@test.com', $this->clinicaA);
        $pacB = $this->crearPaciente('p2@test.com', $this->clinicaB);

        $this->getJson('/invoices')->assertStatus(401);

        // config status
        $this->conToken($tokenA)->getJson('/invoices/config/status')->assertStatus(200)->assertJsonPath('enabled', true);
        $this->conToken($tokenA)->patchJson('/invoices/config/status', ['enabled' => false])->assertStatus(200)->assertJsonPath('enabled', false);
        $this->conToken($tokenA)->getJson('/invoices/config/status')->assertStatus(200)->assertJsonPath('enabled', false);
        $this->conToken($tokenA)->patchJson('/invoices/config/status', ['enabled' => true])->assertStatus(200)->assertJsonPath('enabled', true);

        // crear factura
        $crear = $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacA['patientId'],
            'items' => [
                ['description' => 'Consulta', 'quantity' => 1, 'unitPrice' => 5000],
                ['description' => 'Terapia', 'quantity' => 2, 'unitPrice' => 2500],
            ],
        ]);
        $crear->assertStatus(201)
            ->assertJsonPath('clinicId', $this->clinicaA)
            ->assertJsonPath('patientId', $pacA['patientId'])
            ->assertJsonPath('status', 'ISSUED')
            ->assertJsonPath('subtotal', 10000)
            ->assertJsonPath('taxAmount', 0)
            ->assertJsonPath('total', 10000)
            ->assertJsonPath('isElectronic', false)
            ->assertJsonCount(2, 'items')
            ->assertJsonCount(0, 'payments')
            ->assertJsonPath('patient.id', $pacA['patientId']);

        $invoiceId = $crear->json('id');

        // listado
        $list = $this->conToken($tokenA)->getJson('/invoices');
        $list->assertStatus(200)->assertJsonCount(1);
        $this->assertSame($invoiceId, $list->json('0.id'));

        // detalle
        $this->conToken($tokenA)->getJson('/invoices/'.$invoiceId)->assertStatus(200)->assertJsonPath('id', $invoiceId);
        $this->conToken($tokenA)->getJson('/invoices/'.Str::uuid())->assertStatus(404);

        // paciente de otra clínica rechazado
        $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacB['patientId'],
            'items' => [['description' => 'X', 'quantity' => 1, 'unitPrice' => 100]],
        ])->assertStatus(400);

        // pago parcial
        $pago1 = $this->conToken($tokenA)->postJson('/invoices/'.$invoiceId.'/payment', [
            'method' => 'CASH',
            'amount' => 4000,
            'reference' => 'R1',
        ]);
        $pago1->assertStatus(200)
            ->assertJsonPath('invoiceId', $invoiceId)
            ->assertJsonPath('method', 'CASH')
            ->assertJsonPath('amount', 4000)
            ->assertJsonPath('status', 'COMPLETED')
            ->assertJsonPath('reference', 'R1');

        $this->conToken($tokenA)->getJson('/invoices/'.$invoiceId)->assertStatus(200)->assertJsonPath('status', 'ISSUED');

        // excedente
        $this->conToken($tokenA)->postJson('/invoices/'.$invoiceId.'/payment', [
            'method' => 'CASH',
            'amount' => 7000,
        ])->assertStatus(400);

        // pago final via alias /pay
        $this->conToken($tokenA)->postJson('/invoices/'.$invoiceId.'/pay', [
            'paymentMethod' => 'TRANSFER',
            'amount' => 6000,
            'referenceNumber' => 'TR-1',
        ])->assertStatus(200)->assertJsonPath('method', 'TRANSFER')->assertJsonPath('reference', 'TR-1');

        $this->conToken($tokenA)->getJson('/invoices/'.$invoiceId)->assertStatus(200)->assertJsonPath('status', 'PAID');

        // ya pagada
        $this->conToken($tokenA)->postJson('/invoices/'.$invoiceId.'/payment', [
            'amount' => 1,
        ])->assertStatus(400);

        // cancelar pagada
        $this->conToken($tokenA)->patchJson('/invoices/'.$invoiceId.'/cancel')->assertStatus(400);

        // cancelar otra factura
        $crear2 = $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacA['patientId'],
            'items' => [['description' => 'Otra', 'quantity' => 1, 'unitPrice' => 1000]],
            'paymentMethod' => 'CARD',
        ])->assertStatus(201);
        $inv2 = $crear2->json('id');
        $crear2->assertJsonCount(1, 'payments')->assertJsonPath('payments.0.status', 'PENDING')->assertJsonPath('payments.0.method', 'CARD');

        $this->conToken($tokenA)->patchJson('/invoices/'.$inv2.'/cancel')->assertStatus(200)->assertJsonPath('status', 'CANCELLED');
        $this->conToken($tokenA)->patchJson('/invoices/'.$inv2.'/cancel')->assertStatus(400);

        // no pagar cancelada
        $this->conToken($tokenA)->postJson('/invoices/'.$inv2.'/payment', ['amount' => 1])->assertStatus(400);

        // validaciones
        $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacA['patientId'],
            'items' => [],
        ])->assertStatus(400);
        $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacA['patientId'],
            'items' => [['description' => 'X', 'quantity' => 0, 'unitPrice' => 100]],
        ])->assertStatus(400);
        $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacA['patientId'],
            'items' => [['description' => 'X', 'quantity' => 1, 'unitPrice' => -1]],
        ])->assertStatus(400);

        // admin puede listar global / filtrar
        $this->conToken($tokenAdmin)->getJson('/invoices')->assertStatus(200);
    }

    public function test_facturacion_deshabilitada_rechaza_creacion(): void
    {
        config(['kinesiology.facturacion.enabled' => false]);
        $this->crearUsuario('staffA@test.com', 'Password1234', ['CLINIC_ADMIN'], 'ACTIVE', $this->clinicaA);
        $tokenA = $this->token('staffA@test.com');
        $pacA = $this->crearPaciente('p1@test.com', $this->clinicaA);

        $this->conToken($tokenA)->postJson('/invoices', [
            'patientId' => $pacA['patientId'],
            'items' => [['description' => 'X', 'quantity' => 1, 'unitPrice' => 100]],
        ])->assertStatus(400)->assertJsonPath('message', 'Facturación deshabilitada. Active ENABLE_INVOICING para usar este módulo.');
    }
}
