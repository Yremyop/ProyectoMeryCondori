<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los personalizados ya no pasan por Inventario: los que quedaron sin publicar y tienen un pedido abierto
 * se registran en el catálogo (antes solo aparecían al registrar su ingreso de producción).
 */
return new class extends Migration
{
    public function up(): void
    {
        $conPedidoAbierto = DB::table('pedido_items')->join('pedidos', 'pedidos.id', '=', 'pedido_items.pedido_id')
            ->where('pedidos.tipo_pedido', 'personalizado')->whereNotIn('pedidos.estado', ['Entregado', 'Cancelado'])
            ->whereNotNull('pedido_items.producto_id')->pluck('pedido_items.producto_id')->unique()->all();

        DB::table('productos')->whereIn('id', $conPedidoAbierto)->where('es_personalizado', true)->update(['activo' => true]);
    }

    public function down(): void
    {
        // No se vuelve a ocultar: no se sabe cuáles estaban sin publicar.
    }
};
