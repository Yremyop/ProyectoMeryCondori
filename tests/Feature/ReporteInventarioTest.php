<?php

namespace Tests\Feature;

use App\Models\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReporteInventarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_reporte_de_inventario_muestra_existencias_actuales_y_opcion_de_impresion(): void
    {
        $conStock = $this->producto([
            'codigo' => 'INV1',
            'nombre' => 'Producto disponible',
            'precio' => 12,
            'stock' => 8,
            'stock_minimo' => 5,
            'es_personalizado' => false,
        ]);
        $sinStock = $this->producto([
            'codigo' => 'INV2',
            'nombre' => 'Producto agotado',
            'precio' => 4,
            'stock' => 0,
            'stock_minimo' => 2,
            'es_personalizado' => false,
        ]);
        $this->producto(['codigo' => 'INV3', 'nombre' => 'Producto inactivo', 'activo' => false, 'es_personalizado' => false]);
        $this->producto(['codigo' => 'INV4', 'nombre' => 'Producto personalizado', 'es_personalizado' => true]);
        $this->actingAs($this->admin());

        $reporte = $this->get('/reportes?tipo=inventario')->assertOk()
            ->assertSee('Inventario actual')
            ->assertSee('Imprimir inventario')
            ->assertSee('Producto disponible')
            ->assertSee('Producto agotado')
            ->assertDontSee('Producto inactivo')
            ->assertDontSee('Producto personalizado')
            ->assertSee('Sin stock')
            // Los botones de tipo de reporte van en el encabezado, junto al título; marca el actual.
            ->assertSee('appbar-report-tipo', false);
        $marcado = fn ($respuesta) => preg_match('/class="chip is-on"\s+aria-current="true"\s*>(\w+)</', $respuesta->getContent(), $m) ? $m[1] : null;
        $this->assertSame('Inventario', $marcado($reporte));
        $pedidos = $this->get('/reportes?tipo=pedidos')->assertOk()->assertSee('appbar-report-tipo', false);
        $this->assertSame('Pedidos', $marcado($pedidos));

        $this->assertSame([$sinStock->id, $conStock->id], $reporte->viewData('productos')->pluck('id')->all());
        $this->assertSame([2, 8, 8, 96.0], [
            $reporte->viewData('totalProductos'),
            $reporte->viewData('totalUnidades'),
            $reporte->viewData('totalDisponible'),
            $reporte->viewData('valorInventario'),
        ]);
    }

    public function test_reporte_de_inventario_va_por_paginas_y_se_imprime_completo(): void
    {
        foreach (range(1, 17) as $n) {
            $this->producto(['codigo' => sprintf('PAG%02d', $n), 'nombre' => sprintf('Producto %02d', $n), 'stock' => 2, 'es_personalizado' => false]);
        }
        $this->actingAs($this->admin());

        // Página 1: 15 filas; los totales cuentan los 17.
        $this->get('/reportes?tipo=inventario')->assertOk()
            ->assertViewHas('productos', fn ($p) => $p->count() === 15 && $p->total() === 17)
            ->assertViewHas('totalProductos', 17)->assertViewHas('totalUnidades', 34)
            ->assertSee('Producto 15')->assertDontSee('Producto 16')
            ->assertSee('imprimir=1', false)->assertDontSee('data-autoprint', false);
        // Página 2: el resto, conservando el tipo de reporte en el enlace.
        $this->get('/reportes?tipo=inventario&page=2')->assertOk()
            ->assertSee('Producto 16')->assertSee('Producto 17')->assertDontSee('Producto 15');
        // Para imprimir: todo el inventario, sin paginación, y se abre el diálogo de impresión.
        $this->get('/reportes?tipo=inventario&imprimir=1')->assertOk()
            ->assertViewHas('productos', fn ($p) => $p->count() === 17)
            ->assertSee('Producto 01')->assertSee('Producto 17')->assertSee('data-autoprint', false);
    }
}
