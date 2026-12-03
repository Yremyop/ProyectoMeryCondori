<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recuperación de contraseña del Administrador por correo: correo y celular de recuperación
 * (no se usan para iniciar sesión, que sigue siendo con nombre de usuario) y la tabla de tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->string('correo_recuperacion', 150)->nullable();
            $t->string('celular_recuperacion', 20)->nullable();
        });

        if (!Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $t) {
                $t->string('email', 150)->primary(); // guarda el correo de recuperación
                $t->string('token');
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::table('usuarios', function (Blueprint $t) {
            $t->dropColumn(['correo_recuperacion', 'celular_recuperacion']);
        });
    }
};
