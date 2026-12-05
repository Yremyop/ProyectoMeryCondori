<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->decimal('monto_pago_digital', 10, 2)->nullable();
            $table->decimal('monto_pago_efectivo', 10, 2)->nullable();
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->decimal('monto_adelanto_digital', 10, 2)->nullable();
            $table->decimal('monto_adelanto_efectivo', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropColumn(['monto_adelanto_digital', 'monto_adelanto_efectivo']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn(['monto_pago_digital', 'monto_pago_efectivo']);
        });
    }
};
