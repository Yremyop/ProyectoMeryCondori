<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El acceso es solo con nombre de usuario: las cuentas que usaban un correo como usuario se renombran
 * en el mismo registro (mismo id), así se conserva su historial de ventas, pedidos e ingresos.
 */
return new class extends Migration
{
    private const NOMBRES = [
        'merycondorim971@gmail.com' => 'mery.admin',
        'sandralh.condori.2005@gmail.com' => 'sandra.vendedor',
    ];

    public function up(): void
    {
        foreach (DB::table('usuarios')->where('usuario', 'like', '%@%')->orderBy('id')->get(['id', 'usuario']) as $u) {
            $base = self::NOMBRES[$u->usuario]
                ?? preg_replace('/[^a-z0-9._-]/', '', strtolower(strstr($u->usuario, '@', true) ?: ''));
            $base = strlen($base) >= 3 ? substr($base, 0, 45) : 'usuario' . $u->id;
            $nombre = $base;
            for ($i = 2; DB::table('usuarios')->where('usuario', $nombre)->where('id', '<>', $u->id)->exists(); $i++) {
                $nombre = $base . $i;
            }
            DB::table('usuarios')->where('id', $u->id)->update(['usuario' => $nombre]);
        }
    }

    public function down(): void
    {
        // Irreversible a propósito: no se vuelven a usar correos como nombre de usuario.
    }
};
