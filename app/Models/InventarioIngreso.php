<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventarioIngreso extends Model
{
    protected $table = 'inventario_ingresos';

    public const UPDATED_AT = null;

    protected $fillable = ['producto_id', 'usuario_id', 'cantidad'];

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'created_at' => 'datetime'];
    }

    public function producto() { return $this->belongsTo(Producto::class); }

    public function usuario() { return $this->belongsTo(Usuario::class); }
}
