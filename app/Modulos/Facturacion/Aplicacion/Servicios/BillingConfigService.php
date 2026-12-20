<?php

namespace App\Modulos\Facturacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionConflicto;
use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de configuración de facturación por clínica. */
class BillingConfigService
{
    /**
     * @return array<string, mixed>
     */
    public function obtenerOCrear(string $clinicId, UsuarioAutenticado $usuario): array
    {
        $this->asegurarAccesoClinica($usuario, $clinicId);

        $fila = DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->first();
        if (! $fila) {
            $ahora = now();
            $id = (string) Str::uuid();
            DB::table('clinic_billing_configs')->insert([
                'id' => $id,
                'clinicId' => $clinicId,
                'razonSocial' => '',
                'nombreFantasia' => null,
                'cuit' => '',
                'condicionIva' => 'MONOTRIBUTO',
                'puntoVenta' => 1,
                'domicilioFiscal' => null,
                'ciudad' => null,
                'provincia' => null,
                'codigoPostal' => null,
                'telefonoContacto' => null,
                'emailContacto' => null,
                'ingresosBrutos' => null,
                'fechaInicioActividades' => null,
                'tipoComprobanteDefault' => 'FACTURA_C',
                'conceptoDefault' => 'Sesión de Kinesiología y Fisioterapia',
                'precioDefault' => 0,
                'alicuotaIvaDefault' => 0,
                'facturacionElectronicaHabilitada' => true,
                'modoAfip' => 'HOMOLOGACION',
                'proximoNumeroFactura' => 1,
                'banco' => null,
                'tipoCuenta' => null,
                'titularCuenta' => null,
                'cbu' => null,
                'aliasCbu' => null,
                'leyendaPie' => null,
                'mostrarDatosBancariosEnComprobante' => true,
                'createdAt' => $ahora,
                'updatedAt' => $ahora,
            ]);
            $fila = DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->first();
        }

        return $this->formatear($fila);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, UsuarioAutenticado $usuario): array
    {
        $clinicId = (string) $datos['clinicId'];
        $this->asegurarAccesoClinica($usuario, $clinicId);

        $existente = DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->first();
        if ($existente) {
            throw new ExcepcionConflicto(
                "Ya existe una configuración de facturación para la clínica {$clinicId}. Use PUT para actualizar.",
            );
        }

        $ahora = now();
        $id = (string) Str::uuid();
        DB::table('clinic_billing_configs')->insert(array_merge(
            $this->valoresPorDefecto($id, $clinicId, $ahora),
            $this->camposPersistibles($datos),
            ['id' => $id, 'clinicId' => $clinicId, 'createdAt' => $ahora, 'updatedAt' => $ahora],
        ));

        return $this->formatear(DB::table('clinic_billing_configs')->where('id', $id)->first());
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizar(string $clinicId, array $datos, UsuarioAutenticado $usuario): array
    {
        $this->asegurarAccesoClinica($usuario, $clinicId);

        $fila = DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->first();
        $cambios = $this->camposPersistibles($datos);
        $cambios['updatedAt'] = now();

        if (! $fila) {
            $ahora = now();
            DB::table('clinic_billing_configs')->insert(array_merge(
                $this->valoresPorDefecto((string) Str::uuid(), $clinicId, $ahora),
                $cambios,
                ['clinicId' => $clinicId, 'createdAt' => $ahora],
            ));
        } else {
            DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->update($cambios);
        }

        return $this->formatear(DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->first());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerPorClinica(string $clinicId, UsuarioAutenticado $usuario): ?array
    {
        $this->asegurarAccesoClinica($usuario, $clinicId);

        $fila = DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->first();

        return $fila ? $this->formatear($fila) : null;
    }

    public function eliminar(string $clinicId, UsuarioAutenticado $usuario): void
    {
        if (!Roles::tieneAlguno($usuario, Roles::ADMIN, Roles::CLINIC_ADMIN)) {
            throw new ExcepcionProhibida('No tiene permisos para eliminar la configuración de facturación');
        }

        $this->asegurarAccesoClinica($usuario, $clinicId);

        $eliminados = DB::table('clinic_billing_configs')->where('clinicId', $clinicId)->delete();
        if ($eliminados === 0) {
            throw new ExcepcionNoEncontrada(
                "Configuración de facturación no encontrada para la clínica {$clinicId}",
            );
        }
    }

    public function asegurarAccesoClinica(UsuarioAutenticado $usuario, string $clinicId): void
    {
        if ($clinicId === '') {
            throw new ExcepcionReglaDeNegocio('Se requiere clinicId');
        }

        if (Roles::tieneAlguno($usuario, Roles::ADMIN)) {
            return;
        }

        if ($usuario->clinicId === null || $usuario->clinicId !== $clinicId) {
            throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function camposPersistibles(array $datos): array
    {
        $permitidos = [
            'razonSocial', 'nombreFantasia', 'cuit', 'condicionIva', 'puntoVenta',
            'domicilioFiscal', 'ciudad', 'provincia', 'codigoPostal', 'telefonoContacto',
            'emailContacto', 'ingresosBrutos', 'fechaInicioActividades',
            'tipoComprobanteDefault', 'conceptoDefault', 'precioDefault', 'alicuotaIvaDefault',
            'facturacionElectronicaHabilitada', 'modoAfip', 'proximoNumeroFactura',
            'banco', 'tipoCuenta', 'titularCuenta', 'cbu', 'aliasCbu', 'leyendaPie',
            'mostrarDatosBancariosEnComprobante',
        ];

        $salida = [];
        foreach ($permitidos as $campo) {
            if (array_key_exists($campo, $datos)) {
                $salida[$campo] = $datos[$campo];
            }
        }

        if (array_key_exists('facturacionElectronicaHabilitada', $salida)) {
            $salida['facturacionElectronicaHabilitada'] = (bool) $salida['facturacionElectronicaHabilitada'];
        }
        if (array_key_exists('mostrarDatosBancariosEnComprobante', $salida)) {
            $salida['mostrarDatosBancariosEnComprobante'] = (bool) $salida['mostrarDatosBancariosEnComprobante'];
        }

        return $salida;
    }

    /**
     * @return array<string, mixed>
     */
    private function valoresPorDefecto(string $id, string $clinicId, mixed $ahora): array
    {
        return [
            'id' => $id,
            'clinicId' => $clinicId,
            'razonSocial' => '',
            'nombreFantasia' => null,
            'cuit' => '',
            'condicionIva' => 'MONOTRIBUTO',
            'puntoVenta' => 1,
            'domicilioFiscal' => null,
            'ciudad' => null,
            'provincia' => null,
            'codigoPostal' => null,
            'telefonoContacto' => null,
            'emailContacto' => null,
            'ingresosBrutos' => null,
            'fechaInicioActividades' => null,
            'tipoComprobanteDefault' => 'FACTURA_C',
            'conceptoDefault' => 'Sesión de Kinesiología y Fisioterapia',
            'precioDefault' => 0,
            'alicuotaIvaDefault' => 0,
            'facturacionElectronicaHabilitada' => true,
            'modoAfip' => 'HOMOLOGACION',
            'proximoNumeroFactura' => 1,
            'banco' => null,
            'tipoCuenta' => null,
            'titularCuenta' => null,
            'cbu' => null,
            'aliasCbu' => null,
            'leyendaPie' => null,
            'mostrarDatosBancariosEnComprobante' => true,
            'createdAt' => $ahora,
            'updatedAt' => $ahora,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatear(object $fila): array
    {
        $fecha = $fila->fechaInicioActividades;
        if ($fecha !== null && $fecha !== '') {
            $fecha = substr((string) $fecha, 0, 10);
        }

        return [
            'id' => (string) $fila->id,
            'clinicId' => (string) $fila->clinicId,
            'razonSocial' => (string) $fila->razonSocial,
            'nombreFantasia' => $fila->nombreFantasia,
            'cuit' => (string) $fila->cuit,
            'condicionIva' => (string) $fila->condicionIva,
            'puntoVenta' => (int) $fila->puntoVenta,
            'domicilioFiscal' => $fila->domicilioFiscal,
            'ciudad' => $fila->ciudad,
            'provincia' => $fila->provincia,
            'codigoPostal' => $fila->codigoPostal,
            'telefonoContacto' => $fila->telefonoContacto,
            'emailContacto' => $fila->emailContacto,
            'ingresosBrutos' => $fila->ingresosBrutos,
            'fechaInicioActividades' => $fecha,
            'tipoComprobanteDefault' => (string) $fila->tipoComprobanteDefault,
            'conceptoDefault' => (string) $fila->conceptoDefault,
            'precioDefault' => (float) $fila->precioDefault,
            'alicuotaIvaDefault' => (float) $fila->alicuotaIvaDefault,
            'facturacionElectronicaHabilitada' => (bool) $fila->facturacionElectronicaHabilitada,
            'modoAfip' => (string) $fila->modoAfip,
            'proximoNumeroFactura' => (int) $fila->proximoNumeroFactura,
            'banco' => $fila->banco,
            'tipoCuenta' => $fila->tipoCuenta,
            'titularCuenta' => $fila->titularCuenta,
            'cbu' => $fila->cbu,
            'aliasCbu' => $fila->aliasCbu,
            'leyendaPie' => $fila->leyendaPie,
            'mostrarDatosBancariosEnComprobante' => (bool) $fila->mostrarDatosBancariosEnComprobante,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }
}
