<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tipo "personalizado": producto creado a partir de un pedido personalizado (junto a "catálogo" y "genérico"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $t) {
            $t->boolean('es_personalizado')->default(false)->after('es_generico');
        });

        // Los productos que ya nacieron de un pedido personalizado pasan a ese tipo.
        $deItemsPersonalizados = DB::table('pedido_items')
            ->join('pedidos', 'pedidos.id', '=', 'pedido_items.pedido_id')
            ->where('pedidos.tipo_pedido', 'personalizado')
            ->whereNotNull('pedido_items.producto_id')
            ->select('pedido_items.producto_id');
        DB::table('productos')->where('es_generico', false)->whereIn('id', $deItemsPersonalizados)
            ->update(['es_personalizado' => true]);
    }

    public function down(): void
    {
        Schema::table('productos', fn (Blueprint $t) => $t->dropColumn('es_personalizado'));
    }
};
