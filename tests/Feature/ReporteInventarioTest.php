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
            ->assertSee('Sin stock');

        $this->assertSame([$sinStock->id, $conStock->id], $reporte->viewData('productos')->pluck('id')->all());
        $this->assertSame([2, 8, 8, 96.0], [
            $reporte->viewData('totalProductos'),
            $reporte->viewData('totalUnidades'),
            $reporte->viewData('totalDisponible'),
            $reporte->viewData('valorInventario'),
        ]);
    }
}
