<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VentasDemoCuatroSemanasSeeder extends Seeder
{
    public function run(): void
    {
        $vendedores = Usuario::whereIn('usuario', ['mery.admin', 'sandra.vendedor'])
            ->where('estado', 'Activo')
            ->get();

        if ($vendedores->isEmpty()) {
            $this->command?->warn('No hay usuarios activos para asignar las ventas de demostración.');
            return;
        }

        $productos = Producto::activos()->conStock()->where('stock', '>', 0)
            ->orderBy('id')
            ->get();

        if ($productos->isEmpty()) {
            $this->command?->warn('No hay productos con stock para generar las ventas de demostración.');
            return;
        }

        $nombresClientes = [
            'María Elena Condori',
            'Jorge Luis Villarroel',
            'Ana Patricia Mendiete',
            'Carlos Alberto Aguilar',
            'Rosa María Azurduy',
            'Daniela Condori Aguilar',
            'Miguel Ángel Villarroel',
            'Lucía Fernanda Mendiete',
            'Roberto Carlos Azurduy',
            'Gabriela Aguilar Condori',
            'Fernando Villarroel Mendiete',
            'Paola Mendiete Azurduy',
        ];

        $clientes = collect();
        foreach ($nombresClientes as $indice => $nombre) {
            $numero = $indice + 1;
            $documento = 'DEMO-' . str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
            $cliente = Cliente::updateOrCreate(
                ['documento' => $documento],
                [
                    'nombre' => $nombre,
                    'telefono' => '7000' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT),
                ]
            );
            $clientes->push($cliente);
        }

        $clienteIds = $clientes->pluck('id');
        Venta::whereIn('cliente_id', $clienteIds)->get()->each(function (Venta $venta) {
            $venta->detalles()->delete();
            $venta->delete();
        });

        mt_srand(20261208);
        $ventasCreadas = 0;

        DB::transaction(function () use (&$ventasCreadas, $clientes, $productos, $vendedores) {
            for ($semana = 0; $semana < 4; $semana++) {
                $inicioSemana = today()->subDays(27)->addDays($semana * 7);
                $dias = [0, 1, 2, 3, 4, 5, 6];

                foreach ($dias as $dia) {
                    $cantidadDia = match ($dia) {
                        0, 6 => mt_rand(1, 2),
                        2, 4 => mt_rand(2, 3),
                        default => mt_rand(1, 2),
                    };

                    for ($ventaIndice = 0; $ventaIndice < $cantidadDia; $ventaIndice++) {
                        $cliente = $clientes->random();
                        $vendedor = $vendedores->random();
                        $fecha = $inicioSemana->copy()->addDays($dia);

                        $venta = Venta::create([
                            'cliente_id' => $cliente->id,
                            'cliente_nombre_snapshot' => $cliente->nombre,
                            'cliente_documento_snapshot' => $cliente->documento,
                            'cliente_telefono_snapshot' => $cliente->telefono,
                            'cliente_email_snapshot' => $cliente->email,
                            'usuario_id' => $vendedor->id,
                            'fecha' => $fecha->toDateString(),
                            'total' => 0,
                            'descuento' => 0,
                            'forma_pago' => ['Efectivo', 'QR', 'Transferencia'][mt_rand(0, 2)],
                        ]);

                        $total = 0;
                        $cantidadProductos = mt_rand(1, 3);
                        $seleccionados = $productos->random(min($cantidadProductos, $productos->count()));

                        foreach ($seleccionados as $producto) {
                            $cantidad = mt_rand(1, 4);
                            $precio = (float) $producto->precio;
                            $subtotal = $cantidad * $precio;

                            VentaDetalle::create([
                                'venta_id' => $venta->id,
                                'producto_id' => $producto->id,
                                'cantidad' => $cantidad,
                                'precio_unitario' => $precio,
                                'subtotal' => $subtotal,
                            ]);
                            $total += $subtotal;
                        }

                        $venta->update(['total' => round($total, 2)]);
                        $ventasCreadas++;
                    }
                }
            }
        });

        $this->command?->info("Ventas de demostración: {$ventasCreadas} ventas creadas en las últimas 4 semanas.");
    }
}
