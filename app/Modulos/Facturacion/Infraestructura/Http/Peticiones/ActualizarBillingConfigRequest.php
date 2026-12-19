<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use Illuminate\Validation\Rule;

/** Petición para actualizar configuración de facturación (parcial). */
class ActualizarBillingConfigRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'clinicId' => ['sometimes', 'nullable', 'uuid', 'exists:clinics,id'],
            'razonSocial' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nombreFantasia' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cuit' => ['sometimes', 'nullable', 'string', 'max:20'],
            'condicionIva' => ['sometimes', 'nullable', 'string', Rule::in(['MONOTRIBUTO', 'RESPONSABLE_INSCRIPTO', 'EXENTO', 'CONSUMIDOR_FINAL'])],
            'puntoVenta' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9999'],
            'domicilioFiscal' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ciudad' => ['sometimes', 'nullable', 'string', 'max:100'],
            'provincia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'codigoPostal' => ['sometimes', 'nullable', 'string', 'max:20'],
            'telefonoContacto' => ['sometimes', 'nullable', 'string', 'max:64'],
            'emailContacto' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ingresosBrutos' => ['sometimes', 'nullable', 'string', 'max:64'],
            'fechaInicioActividades' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'tipoComprobanteDefault' => ['sometimes', 'nullable', 'string', Rule::in(['FACTURA_A', 'FACTURA_B', 'FACTURA_C', 'RECIBO_X'])],
            'conceptoDefault' => ['sometimes', 'nullable', 'string', 'max:255'],
            'precioDefault' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'alicuotaIvaDefault' => ['sometimes', 'nullable', 'numeric'],
            'facturacionElectronicaHabilitada' => ['sometimes', 'nullable', 'boolean'],
            'modoAfip' => ['sometimes', 'nullable', 'string', Rule::in(['HOMOLOGACION', 'PRODUCCION'])],
            'proximoNumeroFactura' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'banco' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tipoCuenta' => ['sometimes', 'nullable', 'string', 'max:100'],
            'titularCuenta' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cbu' => ['sometimes', 'nullable', 'string', 'max:50'],
            'aliasCbu' => ['sometimes', 'nullable', 'string', 'max:50'],
            'leyendaPie' => ['sometimes', 'nullable', 'string'],
            'mostrarDatosBancariosEnComprobante' => ['sometimes', 'nullable', 'boolean'],
        ];
    }
}
