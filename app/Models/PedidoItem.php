<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PedidoItem extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'pedido_id', 'producto_id', 'producto_codigo', 'producto_nombre', 'cantidad', 'precio_unitario', 'subtotal',
        'color', 'color_fondo', 'color_borde', 'tamano', 'diseno',
    ];

    /** "Mediano · Color principal: Azul · Fondo: Negro · Borde: Dorado" (solo lo que se registró). */
    public function getDetalleAttribute(): string
    {
        return implode(' · ', array_filter([
            $this->tamano,
            $this->color ? 'Color principal: ' . $this->color : null,
            $this->color_fondo ? 'Fondo: ' . $this->color_fondo : null,
            $this->color_borde ? 'Borde: ' . $this->color_borde : null,
        ]));
    }

    protected function casts(): array
    {
        return ['precio_unitario' => 'float', 'subtotal' => 'float', 'cantidad' => 'integer'];
    }

    public function pedido() { return $this->belongsTo(Pedido::class); }

    public function producto() { return $this->belongsTo(Producto::class); }
}
