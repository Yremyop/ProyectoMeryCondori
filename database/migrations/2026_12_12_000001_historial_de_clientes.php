<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Historial de clientes: quién registró o cambió cada dato, cuándo, y el valor anterior y el nuevo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_cambios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $t->string('campo', 20); // "registro" o el nombre del dato cambiado
            $t->string('anterior', 255)->nullable();
            $t->string('nuevo', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cliente_cambios');
    }
};
