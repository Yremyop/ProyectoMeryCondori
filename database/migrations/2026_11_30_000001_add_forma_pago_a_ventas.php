<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cómo se pagó la venta (en ventas por pedido, el saldo cobrado al facturar). Las anteriores quedan como Efectivo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', fn (Blueprint $t) => $t->string('forma_pago', 20)->default('Efectivo'));
    }

    public function down(): void
    {
        Schema::table('ventas', fn (Blueprint $t) => $t->dropColumn('forma_pago'));
    }
};