<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Completa el correo y el celular de recuperación de la cuenta mery.admin con los valores del .env
 * (ADMIN_CORREO_RECUPERACION, ADMIN_CELULAR_RECUPERACION). No pisa datos ya registrados ni cambia contraseñas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $datos = [
            'correo_recuperacion' => config('auth.recuperacion_admin.correo'),
            'celular_recuperacion' => config('auth.recuperacion_admin.celular'),
        ];
        foreach (array_filter($datos) as $columna => $valor) {
            DB::table('usuarios')->where('usuario', 'mery.admin')->whereNull($columna)->update([$columna => $valor]);
        }
    }

    public function down(): void
    {
        // Son datos del usuario: no se borran al revertir.
    }
};
