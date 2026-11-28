<?php

namespace Database\Seeders;

use App\Models\InventarioIngreso;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class LimpiarUsuariosPruebaSeeder extends Seeder
{
    private const CUENTAS = [
        'vendedor' => 'Vendedor',
        'vendedor2' => 'Vendedor',
        'admin' => 'Administrador',
    ];

    public function run(): void
    {
        $eliminados = 0;
        $ventasReasignadas = 0;
        $omitidos = [];

        DB::transaction(function () use (&$eliminados, &$ventasReasignadas, &$omitidos): void {
            $usuarios = Usuario::whereIn('usuario', array_keys(self::CUENTAS))->get();
            $candidatos = $usuarios->filter(function (Usuario $usuario): bool {
                return $usuario->estado === 'Inactivo'
                    && (self::CUENTAS[$usuario->usuario] ?? null) === $usuario->rol;
            });
            $omitidos = $usuarios->reject(fn (Usuario $usuario) => $candidatos->contains('id', $usuario->id))
                ->pluck('usuario')->all();

            $bloqueos = [];
            foreach ($candidatos as $usuario) {
                $ingresos = Schema::hasTable('inventario_ingresos')
                    ? InventarioIngreso::where('usuario_id', $usuario->id)->count()
                    : 0;
                if ($ingresos > 0) {
                    $bloqueos[] = "{$usuario->usuario}: {$ingresos} ingreso(s) de inventario";
                }
            }

            if ($bloqueos !== []) {
                throw new RuntimeException(
                    'No se eliminaron usuarios para preservar el historial asociado. Revisa: ' . implode('; ', $bloqueos)
                );
            }

            $ids = $candidatos->modelKeys();
            $ventasReasignadas = $ids === [] ? 0 : Venta::whereIn('usuario_id', $ids)->count();
            if ($ventasReasignadas > 0) {
                $destinatario = Usuario::where('usuario', 'sandralh.condori.2005@gmail.com')
                    ->where('rol', 'Vendedor')
                    ->where('estado', 'Activo')
                    ->first();

                if ($destinatario === null) {
                    throw new RuntimeException(
                        'No se reasignaron ventas: la cuenta activa sandralh.condori.2005@gmail.com no existe con rol Vendedor.'
                    );
                }

                Venta::whereIn('usuario_id', $ids)->update(['usuario_id' => $destinatario->id]);
            }

            if ($ids !== [] && Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->whereIn('user_id', $ids)->delete();
            }

            foreach ($candidatos as $usuario) {
                $usuario->delete();
                $eliminados++;
            }
        });

        if ($this->command !== null) {
            $this->command->info("Usuarios de prueba eliminados definitivamente: {$eliminados}.");
            if ($ventasReasignadas > 0) {
                $this->command->info(
                    "Ventas reasignadas a sandralh.condori.2005@gmail.com: {$ventasReasignadas}."
                );
            }
            if ($omitidos !== []) {
                $this->command->warn(
                    'Se conservaron por no coincidir con el rol esperado o no estar Inactivos: ' . implode(', ', $omitidos)
                );
            }
        }
    }
}
