<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Flujo de pedidos personalizados: Pendiente → (Aprobar) En proceso → (Entregar) Listo, o Rechazado.
 * Rechazado = estado "Cancelado" con aprobacion "rechazado". El pedido que se vuelve a hacer apunta al rechazado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->foreignId('pedido_origen_id')->nullable()->constrained('pedidos')->nullOnDelete();
        });

        // Los que esperan aprobación se ven Pendiente; los antes "observados" pasan a Rechazado y se pueden rehacer.
        DB::table('pedidos')->where('tipo_pedido', 'personalizado')->where('aprobacion', 'pendiente')->where('estado', 'EnProceso')
            ->update(['estado' => 'Pendiente']);
        DB::table('pedidos')->where('tipo_pedido', 'personalizado')->where('aprobacion', 'observado')->whereNotIn('estado', ['Entregado', 'Cancelado'])
            ->update(['aprobacion' => 'rechazado', 'estado' => 'Cancelado']);
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pedido_origen_id');
        });
    }
};
