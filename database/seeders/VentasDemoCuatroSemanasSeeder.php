<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Ventas de demostración de las últimas 4 semanas (10 a 20 por semana) para el dashboard y los reportes.
 * No se ejecuta con migrate --seed: se carga a mano con
 * php artisan db:seed --class=VentasDemoCuatroSemanasSeeder
 * Cada venta descuenta stock como una venta real; al volver a ejecutarlo, devuelve el stock de las ventas
 * demo anteriores, las borra y genera otras sin duplicarlas.
 */
class VentasDemoCuatroSemanasSeeder extends Seeder
{
    /**
     * Clientes demo: CI con el formato de un carnet boliviano (7 u 8 dígitos) => nombre. En el orden de los
     * antiguos DEMO-001 a DEMO-012, que se pasan a estos CI. Un cliente demo se reconoce por su CI y su nombre.
     */
    private const CLIENTES = [
        '4827315' => 'María Elena Condori',
        '5193648' => 'Jorge Luis Villarroel',
        '6052871' => 'Ana Patricia Mendiete',
        '7314592' => 'Carlos Alberto Aguilar',
        '8426037' => 'Rosa María Azurduy',
        '9137264' => 'Daniela Condori Aguilar',
        '5768021' => 'Miguel Ángel Villarroel',
        '6481359' => 'Lucía Fernanda Mendiete',
        '7925146' => 'Roberto Carlos Azurduy',
        '4390572' => 'Gabriela Aguilar Condori',
        '8659413' => 'Fernando Villarroel Mendiete',
        '10284637' => 'Paola Mendiete Azurduy',
    ];

    public function run(): void
    {
        // Las ventas las registran los vendedores; el administrador no vende.
        $vendedores = Usuario::where('rol', 'Vendedor')
            ->where('estado', 'Activo')
            ->orderBy('id')
            ->get()
            ->values();

        if ($vendedores->isEmpty()) {
            $this->command?->warn('No hay vendedores activos para asignar las ventas de demostración.');
            return;
        }

        $ventasCreadas = 0;
        $sinStock = false;

        try {
            DB::transaction(function () use ($vendedores, &$ventasCreadas, &$sinStock) {
                $clientes = $this->prepararClientes();

                // Se vende como máximo la mitad de lo disponible de cada producto, para no vaciar el inventario.
                // Lo reservado por pedidos Listo sigue en stock pero ya tiene dueño: no se vende.
                $reservado = Producto::reservadoPorProducto();
                $vendible = fn (Producto $p) => intdiv(max(0, $p->stock - ($reservado[$p->id] ?? 0)), 2);
                $productos = Producto::activos()->conStock()->where('stock', '>', 0)->orderBy('id')->get()
                    ->filter(fn (Producto $p) => $vendible($p) > 0)
                    ->values();
                $disponible = $productos->mapWithKeys(fn (Producto $p) => [$p->id => $vendible($p)])->all();

                if ($productos->isEmpty()) {
                    $sinStock = true;
                    return;
                }

                mt_srand(20261208);

                for ($semana = 0; $semana < 4; $semana++) {
                    $inicioSemana = today()->subDays(27)->addDays($semana * 7);
                    $dias = [];
                    for ($i = mt_rand(10, 20); $i > 0; $i--) {
                        $dias[] = mt_rand(0, 6);
                    }
                    sort($dias);

                    foreach ($dias as $dia) {
                        $lineas = $this->elegirLineas($productos, $disponible);
                        if ($lineas === []) {
                            break 2; // se acabó el stock disponible
                        }

                        $cliente = $clientes[mt_rand(0, $clientes->count() - 1)];
                        $vendedor = $vendedores[mt_rand(0, $vendedores->count() - 1)];

                        $venta = Venta::create([
                            'cliente_id' => $cliente->id,
                            'cliente_nombre_snapshot' => $cliente->nombre,
                            'cliente_documento_snapshot' => $cliente->documento,
                            'cliente_telefono_snapshot' => $cliente->telefono,
                            'cliente_email_snapshot' => $cliente->email,
                            'usuario_id' => $vendedor->id,
                            'fecha' => $inicioSemana->copy()->addDays($dia)->toDateString(),
                            'total' => 0,
                            'descuento' => 0,
                            'forma_pago' => ['Efectivo', 'QR', 'Transferencia'][mt_rand(0, 2)],
                        ]);

                        $total = 0;
                        foreach ($lineas as [$producto, $cantidad]) {
                            $subtotal = $cantidad * (float) $producto->precio;
                            VentaDetalle::create([
                                'venta_id' => $venta->id,
                                'producto_id' => $producto->id,
                                'cantidad' => $cantidad,
                                'precio_unitario' => (float) $producto->precio,
                                'subtotal' => $subtotal,
                            ]);
                            Producto::whereKey($producto->id)->decrement('stock', $cantidad);
                            $total += $subtotal;
                        }

                        $venta->update(['total' => round($total, 2)]);
                        $ventasCreadas++;
                    }
                }
            });
        } catch (\DomainException $e) {
            $this->command?->error($e->getMessage() . ' No se cambió nada.');
            return;
        }

        if ($sinStock) {
            $this->command?->warn('No hay productos con stock disponible para generar las ventas de demostración.');
            return;
        }
        $this->command?->info("Ventas de demostración: {$ventasCreadas} ventas creadas en las últimas 4 semanas.");
    }

    /**
     * Crea o actualiza los 12 clientes demo y borra sus ventas anteriores, devolviendo al stock lo que esas
     * ventas descontaron. Los clientes de la versión anterior (CI "DEMO-001"…) se pasan al CI nuevo; sus
     * ventas se borran sin tocar el stock, porque esa versión no lo descontaba.
     * Si un CI demo ya es de un cliente real (otro nombre), se detiene sin tocar nada.
     */
    private function prepararClientes(): \Illuminate\Support\Collection
    {
        $ocupados = Cliente::whereIn('documento', array_map('strval', array_keys(self::CLIENTES)))->get()
            ->filter(fn (Cliente $c) => $c->nombre !== self::CLIENTES[$c->documento]);
        if ($ocupados->isNotEmpty()) {
            throw new \DomainException('El CI ' . $ocupados->pluck('documento')->implode(', ')
                . ' ya pertenece a un cliente real; cambia ese CI en VentasDemoCuatroSemanasSeeder::CLIENTES.');
        }

        $clientes = collect();
        foreach (array_keys(self::CLIENTES) as $indice => $documento) {
            $documento = (string) $documento;
            $nombre = self::CLIENTES[$documento];
            $numero = $indice + 1;
            $documentoAntiguo = 'DEMO-' . str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
            $telefono = '7000' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);

            if ($antiguo = Cliente::where('documento', $documentoAntiguo)->first()) {
                $this->borrarVentas($antiguo, devolverStock: false);
            }

            $cliente = Cliente::where('documento', $documento)->first();
            if ($cliente) {
                $this->borrarVentas($cliente, devolverStock: true);
            }
            if ($antiguo && !$cliente) {
                $antiguo->update(['documento' => $documento, 'nombre' => $nombre, 'telefono' => $telefono]);
                $cliente = $antiguo;
            } elseif ($antiguo && !$antiguo->pedidos()->exists()) {
                $antiguo->delete(); // ya existe el cliente con el CI nuevo y el antiguo quedó sin ventas ni pedidos
            }

            $cliente ??= Cliente::create(['documento' => $documento, 'nombre' => $nombre, 'telefono' => $telefono]);
            if ($cliente->nombre !== $nombre || $cliente->telefono !== $telefono) {
                $cliente->update(['nombre' => $nombre, 'telefono' => $telefono]);
            }
            $clientes->push($cliente);
        }

        return $clientes;
    }

    /** Borra las ventas del cliente; si $devolverStock, repone lo vendido (salvo en ventas anuladas, que ya lo repusieron). */
    private function borrarVentas(Cliente $cliente, bool $devolverStock): void
    {
        Venta::with('detalles')->where('cliente_id', $cliente->id)->get()->each(function (Venta $venta) use ($devolverStock) {
            if ($devolverStock && !$venta->anulada) {
                foreach ($venta->detalles as $detalle) {
                    if ($detalle->producto_id) {
                        Producto::whereKey($detalle->producto_id)->increment('stock', $detalle->cantidad);
                    }
                }
            }
            $venta->detalles()->delete();
            $venta->delete();
        });
    }

    /**
     * De 1 a 3 productos distintos con cantidad de 1 a 4, sin pasar lo disponible. Descuenta de $disponible.
     *
     * @return array<int, array{0: Producto, 1: int}>
     */
    private function elegirLineas(\Illuminate\Support\Collection $productos, array &$disponible): array
    {
        $candidatos = $productos->filter(fn (Producto $p) => $disponible[$p->id] > 0)->values();
        $lineas = [];
        for ($i = min(mt_rand(1, 3), $candidatos->count()); $i > 0; $i--) {
            $indice = mt_rand(0, $candidatos->count() - 1);
            $producto = $candidatos[$indice];
            $candidatos->splice($indice, 1);
            $cantidad = min(mt_rand(1, 4), $disponible[$producto->id]);
            $disponible[$producto->id] -= $cantidad;
            $lineas[] = [$producto, $cantidad];
        }

        return $lineas;
    }
}
