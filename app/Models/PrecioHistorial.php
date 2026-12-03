<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrecioHistorial extends Model
{
    protected $table = 'precios_historial';

    public const UPDATED_AT = null;

    protected $fillable = ['producto_id', 'usuario_id', 'precio_anterior', 'precio_nuevo'];

    protected function casts(): array
    {
        return ['precio_anterior' => 'float', 'precio_nuevo' => 'float', 'created_at' => 'datetime'];
    }

    /** Deja constancia de quién cambió el precio y cuándo; si el precio no cambia no registra nada. */
    public static function registrar(int $productoId, float $anterior, float $nuevo, int $usuarioId): bool
    {
        if (round($anterior, 2) === round($nuevo, 2)) {
            return false;
        }
        static::create(['producto_id' => $productoId, 'usuario_id' => $usuarioId, 'precio_anterior' => $anterior, 'precio_nuevo' => $nuevo]);

        return true;
    }

    public function producto() { return $this->belongsTo(Producto::class); }

    public function usuario() { return $this->belongsTo(Usuario::class); }
}
