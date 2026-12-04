<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Un pedido personalizado puede tener varios productos: el diseño (colores, tamaño y descripción) pasa a
 * guardarse en cada línea. Los pedidos anteriores tenían un solo diseño en el pedido: se copia a sus líneas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido_items', function (Blueprint $t) {
            $t->string('color', 150)->nullable();
            $t->string('color_fondo', 60)->nullable();
            $t->string('color_borde', 60)->nullable();
            $t->string('tamano', 80)->nullable();
            $t->string('diseno', 200)->nullable();
        });

        DB::table('pedidos')->where('tipo_pedido', 'personalizado')->orderBy('id')
            ->each(fn ($p) => DB::table('pedido_items')->where('pedido_id', $p->id)->update([
                'color' => $p->colores, 'color_fondo' => $p->color_fondo, 'tamano' => $p->tamano, 'diseno' => $p->diseno,
            ]));
    }

    public function down(): void
    {
        Schema::table('pedido_items', function (Blueprint $t) {
            $t->dropColumn(['color', 'color_fondo', 'color_borde', 'tamano', 'diseno']);
        });
    }
};
