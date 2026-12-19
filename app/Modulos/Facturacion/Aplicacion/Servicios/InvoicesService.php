<?php

namespace App\Modulos\Facturacion\Aplicacion\Servicios;

use App\Compartido\Dominio\Excepciones\ExcepcionNoEncontrada;
use App\Compartido\Dominio\Excepciones\ExcepcionProhibida;
use App\Compartido\Dominio\Excepciones\ExcepcionReglaDeNegocio;
use App\Modulos\Usuarios\Dominio\Valores\Roles;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Servicio de facturas y pagos. */
class InvoicesService
{
    private static ?bool $overrideHabilitado = null;

    public function estaHabilitado(): bool
    {
        if (self::$overrideHabilitado !== null) {
            return self::$overrideHabilitado;
        }

        return (bool) config('kinesiology.facturacion.enabled', false);
    }

    public function configurarHabilitado(bool $habilitado): bool
    {
        self::$overrideHabilitado = $habilitado;

        return $this->estaHabilitado();
    }

    public static function reiniciarOverride(): void
    {
        self::$overrideHabilitado = null;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crear(array $datos, UsuarioAutenticado $usuario, ?string $clinicScopeId): array
    {
        if (! $this->estaHabilitado()) {
            throw new ExcepcionReglaDeNegocio(
                'Facturación deshabilitada. Active ENABLE_INVOICING para usar este módulo.',
            );
        }

        $items = $datos['items'] ?? null;
        if (! is_array($items) || count($items) === 0) {
            throw new ExcepcionReglaDeNegocio('La factura debe tener al menos un ítem');
        }
        foreach ($items as $item) {
            $cantidad = $item['quantity'] ?? null;
            $precio = $item['unitPrice'] ?? null;
            if (! is_numeric($cantidad) || (float) $cantidad <= 0) {
                throw new ExcepcionReglaDeNegocio('La cantidad de cada ítem debe ser mayor a cero');
            }
            if (! is_numeric($precio) || (float) $precio < 0) {
                throw new ExcepcionReglaDeNegocio('El precio unitario de cada ítem no puede ser negativo');
            }
        }

        $patientId = (string) $datos['patientId'];
        $patientClinicId = $this->clinicaDePaciente($patientId);
        $clinicId = $clinicScopeId ?: ($datos['clinicId'] ?? null) ?: $usuario->clinicId ?: $patientClinicId;
        $clinicId = is_string($clinicId) && $clinicId !== '' ? $clinicId : null;

        $this->asegurarAccesoClinica($usuario, $clinicId);

        if ($patientClinicId !== null && $clinicId !== null && $patientClinicId !== $clinicId) {
            throw new ExcepcionReglaDeNegocio('El paciente no pertenece a la clínica indicada');
        }

        $invoiceId = (string) Str::uuid();

        DB::transaction(function () use ($datos, $items, $patientId, $clinicId, $invoiceId): void {
            $subtotal = 0.0;
            foreach ($items as $item) {
                $subtotal += ((float) $item['quantity']) * ((float) $item['unitPrice']);
            }
            $taxAmount = 0.0;
            $total = $subtotal + $taxAmount;
            $ahora = now();

            DB::table('invoices')->insert([
                'id' => $invoiceId,
                'clinicId' => $clinicId,
                'patientId' => $patientId,
                'status' => 'ISSUED',
                'subtotal' => $subtotal,
                'taxAmount' => $taxAmount,
                'total' => $total,
                'cae' => null,
                'caeExpirationAt' => null,
                'isElectronic' => false,
                'createdAt' => $ahora,
                'updatedAt' => $ahora,
            ]);

            foreach ($items as $item) {
                $cantidad = (float) $item['quantity'];
                $precio = (float) $item['unitPrice'];
                DB::table('invoice_items')->insert([
                    'id' => (string) Str::uuid(),
                    'invoiceId' => $invoiceId,
                    'description' => (string) $item['description'],
                    'quantity' => (int) $cantidad,
                    'unitPrice' => $precio,
                    'total' => $cantidad * $precio,
                    'createdAt' => $ahora,
                ]);
            }

            $paymentMethod = $datos['paymentMethod'] ?? null;
            if (is_string($paymentMethod) && $paymentMethod !== '' && $paymentMethod !== 'CASH') {
                DB::table('payments')->insert([
                    'id' => (string) Str::uuid(),
                    'invoiceId' => $invoiceId,
                    'method' => $paymentMethod,
                    'amount' => $total,
                    'status' => 'PENDING',
                    'reference' => null,
                    'createdAt' => $ahora,
                ]);
            }
        });

        return $this->obtener($invoiceId, $usuario);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<int, array<string, mixed>>
     */
    public function listar(array $filtros, UsuarioAutenticado $usuario, ?string $clinicScopeId): array
    {
        $clinicId = $clinicScopeId ?: $usuario->clinicId;
        $clinicId = is_string($clinicId) && $clinicId !== '' ? $clinicId : null;
        if ($clinicId !== null) {
            $this->asegurarAccesoClinica($usuario, $clinicId);
        }

        $query = DB::table('invoices');
        if ($clinicId !== null) {
            $query->where('clinicId', $clinicId);
        }

        $from = isset($filtros['from']) && is_string($filtros['from']) && $filtros['from'] !== '' ? $filtros['from'] : null;
        $to = isset($filtros['to']) && is_string($filtros['to']) && $filtros['to'] !== '' ? $filtros['to'] : null;
        if ($from !== null && $to !== null) {
            $query->where('createdAt', '>=', $from.' 00:00:00')->where('createdAt', '<=', $to.' 23:59:59');
        } elseif ($from !== null) {
            $query->where('createdAt', '>=', $from.' 00:00:00');
        } elseif ($to !== null) {
            $query->where('createdAt', '<=', $to.' 23:59:59');
        }

        $query->orderByDesc('createdAt');

        $limit = isset($filtros['limit']) ? (int) $filtros['limit'] : 0;
        $page = isset($filtros['page']) ? (int) $filtros['page'] : 0;
        if ($limit > 0) {
            $query->limit($limit);
            if ($page > 0) {
                $query->offset(($page - 1) * $limit);
            }
        }

        $filas = $query->get();

        return $filas->map(fn (object $fila): array => $this->formatearCompleta($fila))->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function obtener(string $id, UsuarioAutenticado $usuario): array
    {
        $query = DB::table('invoices')->where('id', $id);
        if (! Roles::tieneAlguno($usuario, Roles::ADMIN) && $usuario->clinicId !== null && $usuario->clinicId !== '') {
            $query->where('clinicId', $usuario->clinicId);
        }

        $fila = $query->first();
        if (! $fila) {
            throw new ExcepcionNoEncontrada("Factura {$id} no encontrada");
        }

        $this->asegurarAccesoClinica($usuario, $fila->clinicId !== null ? (string) $fila->clinicId : null);

        return $this->formatearCompleta($fila);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelar(string $id, UsuarioAutenticado $usuario): array
    {
        return DB::transaction(function () use ($id, $usuario): array {
            $fila = DB::table('invoices')->where('id', $id)->lockForUpdate()->first();
            if (! $fila) {
                throw new ExcepcionNoEncontrada("Factura {$id} no encontrada");
            }

            $this->asegurarAccesoClinica($usuario, $fila->clinicId !== null ? (string) $fila->clinicId : null);

            if ((string) $fila->status === 'CANCELLED') {
                throw new ExcepcionReglaDeNegocio("Factura {$id} ya está cancelada");
            }
            if ((string) $fila->status === 'PAID') {
                throw new ExcepcionReglaDeNegocio('No se puede cancelar una factura ya pagada');
            }

            DB::table('invoices')->where('id', $id)->update([
                'status' => 'CANCELLED',
                'updatedAt' => now(),
            ]);

            return $this->obtener($id, $usuario);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function registrarPago(string $invoiceId, array $datos, UsuarioAutenticado $usuario): array
    {
        $method = $datos['method'] ?? $datos['paymentMethod'] ?? 'CASH';
        $reference = $datos['reference'] ?? $datos['referenceNumber'] ?? null;
        $amount = $datos['amount'] ?? null;

        return DB::transaction(function () use ($invoiceId, $usuario, $method, $reference, $amount): array {
            $factura = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            if (! $factura) {
                throw new ExcepcionNoEncontrada("Factura {$invoiceId} no encontrada");
            }

            $this->asegurarAccesoClinica($usuario, $factura->clinicId !== null ? (string) $factura->clinicId : null);

            if ((string) $factura->status === 'CANCELLED') {
                throw new ExcepcionReglaDeNegocio('No se puede registrar un pago sobre una factura cancelada');
            }
            if ((string) $factura->status === 'PAID') {
                throw new ExcepcionReglaDeNegocio("Factura {$invoiceId} ya está pagada");
            }
            if (! is_numeric($amount) || (float) $amount <= 0) {
                throw new ExcepcionReglaDeNegocio('El monto debe ser mayor a cero');
            }

            $amount = (float) $amount;
            $total = (float) $factura->total;
            $yaPagado = (float) (DB::table('payments')
                ->where('invoiceId', $invoiceId)
                ->where('status', 'COMPLETED')
                ->sum('amount'));
            $restante = max(0.0, $total - $yaPagado);
            if ($amount > $restante) {
                $montoFmt = $this->formatearNumero($amount);
                $restanteFmt = $this->formatearNumero($restante);
                throw new ExcepcionReglaDeNegocio(
                    "El monto ({$montoFmt}) excede el saldo pendiente de la factura ({$restanteFmt})",
                );
            }

            $pagoId = (string) Str::uuid();
            $ahora = now();
            DB::table('payments')->insert([
                'id' => $pagoId,
                'invoiceId' => $invoiceId,
                'method' => is_string($method) && $method !== '' ? $method : 'CASH',
                'amount' => $amount,
                'status' => 'COMPLETED',
                'reference' => is_string($reference) && $reference !== '' ? $reference : null,
                'createdAt' => $ahora,
            ]);

            if (($yaPagado + $amount) >= $total) {
                DB::table('invoices')->where('id', $invoiceId)->update([
                    'status' => 'PAID',
                    'updatedAt' => $ahora,
                ]);
            }

            $pago = DB::table('payments')->where('id', $pagoId)->first();

            return $this->formatearPago($pago);
        });
    }

    private function asegurarAccesoClinica(UsuarioAutenticado $usuario, ?string $clinicId): void
    {
        if ($clinicId === null || $clinicId === '') {
            if (Roles::tieneAlguno($usuario, Roles::ADMIN)) {
                return;
            }
            // no-admin sin clínica resoluble: denegar por seguridad
            if ($usuario->clinicId === null) {
                throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
            }

            return;
        }

        if (Roles::tieneAlguno($usuario, Roles::ADMIN)) {
            return;
        }

        if ($usuario->clinicId === null || $usuario->clinicId !== $clinicId) {
            throw new ExcepcionProhibida('No tiene acceso a la clínica solicitada');
        }
    }

    private function clinicaDePaciente(string $patientId): ?string
    {
        $clinicId = DB::table('patients')->where('id', $patientId)->value('clinicId');

        return is_string($clinicId) && $clinicId !== '' ? $clinicId : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearCompleta(object $fila): array
    {
        $invoice = $this->formatearFactura($fila);
        $invoice['items'] = DB::table('invoice_items')
            ->where('invoiceId', $fila->id)
            ->orderBy('createdAt')
            ->get()
            ->map(fn (object $item): array => $this->formatearItem($item))
            ->all();
        $invoice['payments'] = DB::table('payments')
            ->where('invoiceId', $fila->id)
            ->orderBy('createdAt')
            ->get()
            ->map(fn (object $pago): array => $this->formatearPago($pago))
            ->all();
        $invoice['patient'] = $this->cargarPaciente((string) $fila->patientId);

        return $invoice;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearFactura(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'clinicId' => $fila->clinicId,
            'patientId' => (string) $fila->patientId,
            'status' => (string) $fila->status,
            'subtotal' => (float) $fila->subtotal,
            'taxAmount' => (float) $fila->taxAmount,
            'total' => (float) $fila->total,
            'cae' => $fila->cae,
            'caeExpirationAt' => $fila->caeExpirationAt,
            'isElectronic' => (bool) $fila->isElectronic,
            'createdAt' => $fila->createdAt,
            'updatedAt' => $fila->updatedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearItem(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'invoiceId' => (string) $fila->invoiceId,
            'description' => (string) $fila->description,
            'quantity' => (int) $fila->quantity,
            'unitPrice' => (float) $fila->unitPrice,
            'total' => (float) $fila->total,
            'createdAt' => $fila->createdAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPago(object $fila): array
    {
        return [
            'id' => (string) $fila->id,
            'invoiceId' => (string) $fila->invoiceId,
            'method' => (string) $fila->method,
            'amount' => (float) $fila->amount,
            'status' => (string) $fila->status,
            'reference' => $fila->reference,
            'createdAt' => $fila->createdAt,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cargarPaciente(string $patientId): ?array
    {
        $paciente = DB::table('patients')->where('id', $patientId)->first();
        if (! $paciente) {
            return null;
        }

        $persona = DB::table('persons')->where('id', $paciente->personId)->first();
        $datos = (array) $paciente;
        $datos['person'] = $persona ? (array) $persona : null;

        return $datos;
    }

    private function formatearNumero(float $valor): string
    {
        $texto = (string) $valor;
        // match JS-like simple formatting for message (e.g. 5000 not 5000.00)
        if (str_contains($texto, '.')) {
            $texto = rtrim(rtrim($texto, '0'), '.');
        }

        return $texto;
    }
}
