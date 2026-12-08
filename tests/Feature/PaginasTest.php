<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Recorre todas las pantallas con datos de demostración para detectar errores de vistas/consultas. */
class PaginasTest extends TestCase
{
    use RefreshDatabase;

    public function test_todas_las_pantallas_cargan_para_el_administrador(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::where('rol', 'Administrador')->first());
        $venta = Venta::first();

        $rutas = [
            '/', '/clientes', '/clientes?buscar=Juan',
            '/productos', '/productos?buscar=PAR&categoria=Parches%20Personalizados&color=Rojo&orden=desc', '/productos/1/edit',
            '/inventario', '/inventario?buscar=ESP',
            '/ventas', '/ventas?modo_venta=pedido', '/ventas?modo_venta=pedido&editar_pedido_id=1',
            '/pedidos', '/reportes', '/reportes?periodo=semanal&desde=2020-01-01&hasta=2099-12-31',
            '/reportes?periodo=diario', '/reportes?pdf=1', '/usuarios',
            '/buscar', '/buscar?q=Juan', '/buscar?q=1', '/buscar?q=zzzzzz',
            "/ventas/{$venta->id}/comprobante", "/ventas/{$venta->id}/comprobante?print=1",
        ];
        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertOk();
        }
    }

    public function test_dashboard_muestra_alertas_del_seeder(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::where('rol', 'Vendedor')->first());

        $this->get('/')->assertOk()
            ->assertSee('Requiere atención')
            ->assertSee('bajo el mínimo')
            ->assertSee('Ingresos por día')
            ->assertSee('Estado de pedidos')
            ->assertDontSee('Accesos rápidos')
            ->assertDontSee('data-global-search', false) // el dashboard no tiene buscador
            ->assertDontSee('Usuarios'); // el vendedor no ve el menú de administración
        $this->get('/clientes')->assertSee('clientes-appbar-search', false); // los demás módulos sí
        $this->get('/ventas')->assertSee('data-global-search', false);

        $this->actingAs(Usuario::where('rol', 'Administrador')->first())
            ->get('/')->assertOk()->assertDontSee('Accesos rápidos');
    }

    public function test_pantallas_de_operacion_cargan_para_el_vendedor(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::where('rol', 'Vendedor')->first());

        foreach (['/clientes/1/edit', '/ventas?modal_venta=directa', '/ventas?modal_venta=pedido', '/pedidos?registrar=definido', '/pedidos?registrar=personalizado', '/inventario', '/productos'] as $ruta) {
            $this->get($ruta)->assertOk();
        }
        foreach (['/reportes', '/usuarios', '/productos/1/edit'] as $ruta) {
            $this->get($ruta)->assertForbidden();
        }
    }

    public function test_pdfs_se_descargan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(Usuario::first());
        $venta = Venta::first();

        foreach (["/ventas/{$venta->id}/comprobante.pdf", '/ventas/historial.pdf'] as $ruta) {
            $r = $this->get($ruta)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-1.4', $r->getContent());
        }
    }
}
