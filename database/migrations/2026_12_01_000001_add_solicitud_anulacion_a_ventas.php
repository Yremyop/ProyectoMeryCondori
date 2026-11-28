<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** El Vendedor solicita la anulación (con motivo); el Administrador la aprueba o la rechaza. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $t) {
            $t->timestamp('anulacion_solicitada_at')->nullable();
            $t->foreignId('anulacion_solicitada_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $t->string('anulacion_motivo', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('anulacion_solicitada_por');
            $t->dropColumn(['anulacion_solicitada_at', 'anulacion_motivo']);
        });
    }
};