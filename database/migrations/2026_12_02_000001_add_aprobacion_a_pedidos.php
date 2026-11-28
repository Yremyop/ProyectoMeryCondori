<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aprobación de pedidos personalizados: pendiente (espera al Administrador), observado (vuelve al Vendedor
 * con un motivo) o aprobado (queda Listo para vender). Los pedidos definidos no la usan (null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->string('aprobacion', 20)->nullable();
            $t->string('aprobacion_motivo', 255)->nullable();
            $t->foreignId('aprobado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $t->timestamp('aprobado_at')->nullable();
        });

        // Personalizados existentes: los que ya están Listo o entregados se dan por aprobados; los abiertos esperan aprobación.
        DB::table('pedidos')->where('tipo_pedido', 'personalizado')->whereIn('estado', ['Listo', 'Entregado'])
            ->update(['aprobacion' => 'aprobado']);
        DB::table('pedidos')->where('tipo_pedido', 'personalizado')->whereIn('estado', ['Pendiente', 'EnProceso'])
            ->update(['aprobacion' => 'pendiente']);
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('aprobado_por');
            $t->dropColumn(['aprobacion', 'aprobacion_motivo', 'aprobado_at']);
        });
    }
};