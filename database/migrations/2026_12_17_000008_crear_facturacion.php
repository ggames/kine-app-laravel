<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clinic_billing_configs')) {
            Schema::create('clinic_billing_configs', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('clinicId');
                $table->string('razonSocial', 255)->default('');
                $table->string('nombreFantasia', 255)->nullable();
                $table->string('cuit', 20)->default('');
                $table->string('condicionIva', 40)->default('MONOTRIBUTO');
                $table->integer('puntoVenta')->default(1);
                $table->string('domicilioFiscal', 255)->nullable();
                $table->string('ciudad', 100)->nullable();
                $table->string('provincia', 100)->nullable();
                $table->string('codigoPostal', 20)->nullable();
                $table->string('telefonoContacto', 64)->nullable();
                $table->string('emailContacto', 255)->nullable();
                $table->string('ingresosBrutos', 64)->nullable();
                $table->date('fechaInicioActividades')->nullable();
                $table->string('tipoComprobanteDefault', 20)->default('FACTURA_C');
                $table->string('conceptoDefault', 255)->default('Sesión de Kinesiología y Fisioterapia');
                $table->decimal('precioDefault', 10, 2)->default(0);
                $table->decimal('alicuotaIvaDefault', 5, 2)->default(0);
                $table->boolean('facturacionElectronicaHabilitada')->default(true);
                $table->string('modoAfip', 20)->default('HOMOLOGACION');
                $table->integer('proximoNumeroFactura')->default(1);
                $table->string('banco', 255)->nullable();
                $table->string('tipoCuenta', 100)->nullable();
                $table->string('titularCuenta', 255)->nullable();
                $table->string('cbu', 50)->nullable();
                $table->string('aliasCbu', 50)->nullable();
                $table->text('leyendaPie')->nullable();
                $table->boolean('mostrarDatosBancariosEnComprobante')->default(true);
                $table->timestampTz('createdAt')->useCurrent();
                $table->timestampTz('updatedAt')->useCurrent();

                $table->unique('clinicId', 'IDX_clinic_billing_configs_clinicId');
            });
        }

        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('clinicId')->nullable();
                $table->uuid('patientId');
                $table->string('status', 20)->default('ISSUED');
                $table->decimal('subtotal', 10, 2)->default(0);
                $table->decimal('taxAmount', 10, 2)->default(0);
                $table->decimal('total', 10, 2)->default(0);
                $table->string('cae', 100)->nullable();
                $table->timestampTz('caeExpirationAt')->nullable();
                $table->boolean('isElectronic')->default(false);
                $table->timestampTz('createdAt')->useCurrent();
                $table->timestampTz('updatedAt')->useCurrent();

                $table->index('clinicId', 'IDX_invoices_clinicId');
                $table->index('patientId', 'IDX_invoices_patientId');
                $table->index('status', 'IDX_invoices_status');
            });
        }

        if (! Schema::hasTable('invoice_items')) {
            Schema::create('invoice_items', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('invoiceId');
                $table->string('description', 255);
                $table->integer('quantity');
                $table->decimal('unitPrice', 10, 2);
                $table->decimal('total', 10, 2);
                $table->timestampTz('createdAt')->useCurrent();

                $table->index('invoiceId', 'IDX_invoice_items_invoiceId');
                $table->foreign('invoiceId')->references('id')->on('invoices')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('invoiceId');
                $table->string('method', 32);
                $table->decimal('amount', 10, 2);
                $table->string('status', 32)->default('PENDING');
                $table->string('reference', 100)->nullable();
                $table->timestampTz('createdAt')->useCurrent();

                $table->index('invoiceId', 'IDX_payments_invoiceId');
                $table->index('status', 'IDX_payments_status');
                $table->foreign('invoiceId')->references('id')->on('invoices')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        // clinic_billing_configs is owned by phase8 migration.
    }
};
