<?php

namespace App\Modulos\Facturacion\Infraestructura\Http\Peticiones;

use App\Compartido\Infraestructura\Validacion\PeticionApi;
use App\Modulos\Facturacion\Dominio\Valores\TipoComprobante;
use Illuminate\Validation\Rule;

/** Petición para crear/actualizar config de billing. */
class BillingConfigRequest extends PeticionApi
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'razonSocial' => ['required', 'string', 'max:255'],
            'nombreFantasia' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cuit' => ['required', 'string', 'max:20'],
            'condicionIva' => ['sometimes', 'nullable', 'string', Rule::in(['MONOTRIBUTO', 'RESPONSABLE_INSCRIPTO', 'EXENTO', 'CONSUMIDOR_FINAL'])],
            'puntoVenta' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'domicilioFiscal' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ciudad' => ['sometimes', 'nullable', 'string', 'max:100'],
            'provincia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'codigoPostal' => ['sometimes', 'nullable', 'string', 'max:20'],
            'telefonoContacto' => ['sometimes', 'nullable', 'string', 'max:64'],
            'emailContacto' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ingresosBrutos' => ['sometimes', 'nullable', 'string', 'max:64'],
            'fechaInicioActividades' => ['sometimes', 'nullable', 'date'],
            'tipoComprobanteDefault' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(TipoComprobante::cases()))],
            'conceptoDefault' => ['sometimes', 'nullable', 'string', 'max:255'],
            'precioDefault' => ['sometimes', 'nullable', 'numeric'],
            'alicuotaIvaDefault' => ['sometimes', 'nullable', 'numeric'],
            'facturacionElectronicaHabilitada' => ['sometimes', 'nullable', 'boolean'],
            'modoAfip' => ['sometimes', 'nullable', 'string', Rule::in(['HOMOLOGACION', 'PRODUCCION'])],
            'proximoNumeroFactura' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'mostrarDatosBancariosEnComprobante' => ['sometimes', 'nullable', 'boolean'],
        ];
    }
}