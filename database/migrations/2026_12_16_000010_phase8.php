<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Create clinic_billing_configs table - base migration does NOT have this
        Schema::create('clinic_billing_configs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clinicId')->index();
            $table->string('razonSocial', 255)->nullable(false);
            $table->string('nombreFantasia', 255)->nullable();
            $table->string('cuit', 20)->nullable(false);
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
            $table->timestamp('createdAt')->useCurrent();
            $table->timestamp('updatedAt')->useCurrent();

            $table->unique(['clinicId'], 'IDX_clinic_billing_configs_clinicId');

            $table->foreign('clinicId', 'FK_clinic_billing_configs_clinicId')
                ->references('id')->on('clinics')
                ->onDelete('no action');
        });
    }

    public function down(): void
    {
        Schema::table('clinic_billing_configs', function (Blueprint $table): void {
            $table->dropForeign('FK_clinic_billing_configs_clinicId');
        });

        Schema::dropTable('clinic_billing_configs');
    }
};