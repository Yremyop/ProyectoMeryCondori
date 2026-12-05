<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Venta extends Model
{
    public const UPDATED_AT = null;

    public const FORMAS_PAGO = ['Efectivo', 'QR', 'Transferencia', 'QR-Efectivo', 'Transaccion-Efectivo'];
    public const FORMAS_PAGO_MIXTAS = ['QR-Efectivo', 'Transaccion-Efectivo'];

    protected $fillable = [
        'cliente_id', 'usuario_id', 'fecha', 'total', 'descuento', 'forma_pago', 'monto_pago_digital', 'monto_pago_efectivo', 'anulada_at', 'anulada_por',
        'anulacion_solicitada_at', 'anulacion_solicitada_por', 'anulacion_motivo', 'cliente_nombre_snapshot',
        'cliente_documento_snapshot', 'cliente_telefono_snapshot', 'cliente_email_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date', 'total' => 'float', 'descuento' => 'float',
            'monto_pago_digital' => 'float', 'monto_pago_efectivo' => 'float',
            'anulada_at' => 'datetime', 'anulacion_solicitada_at' => 'datetime',
        ];
    }

    /** Ventas que cuentan en reportes y dashboard. */
    public function scopeVigentes($q) { return $q->whereNull('anulada_at'); }

    public function getAnuladaAttribute(): bool { return $this->anulada_at !== null; }

    /** El Vendedor pidió anularla y el Administrador todavía no decidió. */
    public function getAnulacionPendienteAttribute(): bool
    {
        return $this->anulacion_solicitada_at !== null && !$this->anulada;
    }

    public function scopeAnulacionPendiente($q) { return $q->whereNotNull('anulacion_solicitada_at')->whereNull('anulada_at'); }

    public function solicitante() { return $this->belongsTo(Usuario::class, 'anulacion_solicitada_por'); }

    /** Pedido que se facturó con esta venta (null en ventas directas). */
    public function pedido() { return $this->hasOne(Pedido::class); }

    public function cliente() { return $this->belongsTo(Cliente::class); }

    public function getNombreClienteAttribute(): ?string
    {
        return $this->cliente_nombre_snapshot ?? $this->cliente?->nombre;
    }

    public function getDocumentoClienteAttribute(): ?string
    {
        return $this->cliente_nombre_snapshot !== null
            ? $this->cliente_documento_snapshot
            : $this->cliente?->documento;
    }

    public function getTelefonoClienteAttribute(): ?string
    {
        return $this->cliente_nombre_snapshot !== null
            ? $this->cliente_telefono_snapshot
            : $this->cliente?->telefono;
    }

    public function getEmailClienteAttribute(): ?string
    {
        return $this->cliente_nombre_snapshot !== null
            ? $this->cliente_email_snapshot
            : $this->cliente?->email;
    }

    public function usuario() { return $this->belongsTo(Usuario::class); }

    public function detalles() { return $this->hasMany(VentaDetalle::class); }

    public function getItemsTextoAttribute(): string
    {
        return $this->detalles->map(fn ($d) => $d->cantidad . 'x ' . ($d->producto->nombre ?? ''))->implode(', ');
    }

    public static function esFormaPagoMixta(?string $formaPago): bool
    {
        return in_array($formaPago, self::FORMAS_PAGO_MIXTAS, true);
    }

    public static function desglosePagoValido(?string $formaPago, $digital, $efectivo, float $monto): bool
    {
        if (!self::esFormaPagoMixta($formaPago)) {
            return true;
        }
        if (round($monto, 2) === 0.0 && ($digital === null || $digital === '') && ($efectivo === null || $efectivo === '')) {
            return true;
        }
        if (!is_numeric($digital) || !is_numeric($efectivo) || (float) $digital <= 0 || (float) $efectivo <= 0) {
            return false;
        }

        return (int) round(((float) $digital + (float) $efectivo) * 100) === (int) round($monto * 100);
    }

    public function getFormaPagoDetalleAttribute(): string
    {
        if (!self::esFormaPagoMixta($this->forma_pago)) {
            return $this->forma_pago === 'Transaccion-Efectivo' ? 'Transacción-Efectivo' : $this->forma_pago;
        }
        $digital = $this->forma_pago === 'QR-Efectivo' ? 'QR' : 'Transacción';
        $metodo = $digital . ' + Efectivo';

        return $metodo . ' (' . $digital . ': Bs ' . number_format((float) $this->monto_pago_digital, 2)
            . ' + Efectivo: Bs ' . number_format((float) $this->monto_pago_efectivo, 2) . ')';
    }
}
