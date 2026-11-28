<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Venta extends Model
{
    public const UPDATED_AT = null;

    public const FORMAS_PAGO = ['Efectivo', 'QR', 'Transferencia'];

    protected $fillable = [
        'cliente_id', 'usuario_id', 'fecha', 'total', 'descuento', 'forma_pago', 'anulada_at', 'anulada_por',
        'anulacion_solicitada_at', 'anulacion_solicitada_por', 'anulacion_motivo',
    ];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'total' => 'float', 'descuento' => 'float', 'anulada_at' => 'datetime', 'anulacion_solicitada_at' => 'datetime'];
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

    public function usuario() { return $this->belongsTo(Usuario::class); }

    public function detalles() { return $this->hasMany(VentaDetalle::class); }

    public function getItemsTextoAttribute(): string
    {
        return $this->detalles->map(fn ($d) => $d->cantidad . 'x ' . ($d->producto->nombre ?? ''))->implode(', ');
    }
}
