<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->string('cliente_nombre_snapshot', 150)->nullable();
            $table->string('cliente_documento_snapshot', 50)->nullable();
            $table->string('cliente_telefono_snapshot', 30)->nullable();
            $table->string('cliente_email_snapshot', 150)->nullable();
        });

        DB::table('ventas')->select('id', 'cliente_id', 'created_at')->orderBy('id')->chunkById(500, function ($ventas) {
            $clientes = DB::table('clientes')
                ->whereIn('id', $ventas->pluck('cliente_id')->unique())
                ->get(['id', 'nombre', 'documento', 'telefono', 'email'])
                ->keyBy('id');
            $cambios = DB::table('cliente_cambios')
                ->whereIn('cliente_id', $clientes->keys())
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['cliente_id', 'campo', 'anterior', 'created_at'])
                ->groupBy('cliente_id');

            foreach ($ventas as $venta) {
                $cliente = $clientes->get($venta->cliente_id);
                if (!$cliente) {
                    continue;
                }

                $datos = [
                    'cliente_nombre_snapshot' => $cliente->nombre,
                    'cliente_documento_snapshot' => $cliente->documento,
                    'cliente_telefono_snapshot' => $cliente->telefono,
                    'cliente_email_snapshot' => $cliente->email,
                ];
                $campos = [
                    'nombre' => 'cliente_nombre_snapshot',
                    'documento' => 'cliente_documento_snapshot',
                    'telefono' => 'cliente_telefono_snapshot',
                    'email' => 'cliente_email_snapshot',
                ];

                foreach ($cambios->get($venta->cliente_id, []) as $cambio) {
                    if ($cambio->created_at <= $venta->created_at) {
                        continue;
                    }
                    if (isset($campos[$cambio->campo])) {
                        $datos[$campos[$cambio->campo]] = $cambio->anterior;
                    }
                }

                DB::table('ventas')->where('id', $venta->id)->update($datos);
            }
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn([
                'cliente_nombre_snapshot',
                'cliente_documento_snapshot',
                'cliente_telefono_snapshot',
                'cliente_email_snapshot',
            ]);
        });
    }
};
