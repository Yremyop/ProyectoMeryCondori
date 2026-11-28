<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Una venta no se borra: se anula (devuelve el stock y deja de contar en reportes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $t) {
            $t->timestamp('anulada_at')->nullable()->index();
            $t->foreignId('anulada_por')->nullable()->constrained('usuarios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('anulada_por');
            $t->dropColumn('anulada_at');
        });
    }
};
