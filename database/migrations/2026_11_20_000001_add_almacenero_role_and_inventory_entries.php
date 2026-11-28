<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('rol', 30)->default('Vendedor')->change();
        });

        Schema::create('inventario_ingresos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        if (DB::table('usuarios')->where('rol', 'Almacenero')->exists()) {
            throw new RuntimeException('Reasigna a los usuarios Almacenero antes de revertir esta migración.');
        }

        Schema::dropIfExists('inventario_ingresos');
        Schema::table('usuarios', function (Blueprint $table) {
            $table->enum('rol', ['Administrador', 'Vendedor'])->default('Vendedor')->change();
        });
    }
};
