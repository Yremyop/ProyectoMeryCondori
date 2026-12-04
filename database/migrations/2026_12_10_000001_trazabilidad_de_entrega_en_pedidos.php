<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quién y cuándo dejó Listo un pedido. Sin usuario (listo_por nulo) = pasó solo a Listo porque había stock. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->foreignId('listo_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $t->timestamp('listo_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('listo_por');
            $t->dropColumn('listo_at');
        });
    }
};
