<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\InventarioIngreso;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulosTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $vendedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
        $this->vendedor = $this->vendedor();
        // Por defecto opera el Vendedor (registra clientes, pedidos y ventas); el Administrador se usa donde corresponde.
        $this->actingAs($this->vendedor);
    }

    public function test_pedido_definido_elige_productos_por_lineas_como_la_venta_directa(): void
    {
        $producto = $this->producto(['codigo' => 'LIN1', 'nombre' => 'Parche precio', 'precio' => 12.5, 'stock' => 8]);

        $this->get(route('pedidos.index', ['registrar' => 'definido']))
            ->assertSee('data-cliente-search', false)
            ->assertSee('name="cliente_documento"', false)
            ->assertSee('data-pedido-definido', false)
            ->assertSee('name="productos[0][producto_id]"', false)->assertSee('name="productos[0][cantidad]"', false)
            ->assertSee('data-venta-product-search', false)->assertSee('Agregar otro producto')
            ->assertSee('data-precio="12.5"', false)->assertSee('LIN1 · Parche precio (stock 8 · en reserva 0)')
            ->assertDontSee('Añadir al carrito')->assertDontSee('Carrito del pedido');

        $this->productoGenerico();
        $this->get(route('pedidos.index', ['registrar' => 'personalizado']))
            ->assertSee('data-cliente-search', false)
            ->assertSee('pedido-producto-base');
    }

    public function test_corregir_el_cliente_elegido_actualiza_sus_datos_y_queda_en_el_historial(): void
    {
        $cliente = $this->cliente(['nombre' => 'Juan Peres', 'documento' => '11111', 'telefono' => '70000000']);
        $otro = $this->cliente(['nombre' => 'Ana Ruiz', 'documento' => '22222']);
        $p = $this->producto(['precio' => 10, 'stock' => 9]);
        $venta = fn (array $x) => $this->post('/ventas', $x + ['cliente_id' => $cliente->id, 'cliente_corregir' => '1', 'cliente_nombre' => 'Juan Pérez',
            'cliente_documento' => '11111', 'cliente_telefono' => '71111111', 'cliente_email' => '', 'productos' => [['producto_id' => $p->id, 'cantidad' => 1]]]);

        $venta(['cliente_documento' => '22222'])->assertSessionHasErrors('cliente_documento'); // ese CI es de otro
        $venta(['cliente_nombre' => 'Juan 2'])->assertSessionHasErrors('cliente_nombre');
        $this->assertSame(['Juan Peres', 0], [$cliente->fresh()->nombre, Venta::count()]);

        $venta([])->assertSessionHasNoErrors();
        $this->assertSame(['Juan Pérez', '11111', '71111111'], [$cliente->fresh()->nombre, $cliente->fresh()->documento, $cliente->fresh()->telefono]);
        $this->assertSame([2, $cliente->id, 'Ana Ruiz'], [\App\Models\Cliente::count(), (int) Venta::sole()->cliente_id, $otro->fresh()->nombre]);

        $cambios = $cliente->cambios()->orderBy('id')->get();
        $this->assertSame(['registro', 'nombre', 'telefono'], $cambios->pluck('campo')->all());
        $this->assertSame(['Juan Peres', 'Juan Pérez', $this->vendedor->id], [$cambios[1]->anterior, $cambios[1]->nuevo, (int) $cambios[1]->usuario_id]);
        $this->get(route('clientes.historial', $cliente))->assertOk()->assertSee('Juan Peres')->assertSee('71111111')->assertSee($this->vendedor->nombre)
            ->assertSee($cambios[1]->created_at->format('d/m/Y H:i'));

        // Sin la marca de corrección (nada cambiado en el selector) los datos del cliente no se tocan.
        $venta(['cliente_corregir' => '', 'cliente_nombre' => 'Otro Nombre'])->assertSessionHasNoErrors();
        $this->assertSame('Juan Pérez', $cliente->fresh()->nombre);
    }

    public function test_ventas_conservan_los_datos_del_cliente_que_se_usaron_al_vender(): void
    {
        $cliente = $this->cliente([
            'nombre' => 'Juan Peres',
            'documento' => '11111',
            'telefono' => '50000000',
            'email' => 'anterior@example.com',
        ]);
        $producto = $this->producto(['precio' => 10, 'stock' => 5]);
        $productos = [['producto_id' => $producto->id, 'cantidad' => 1]];

        $this->post('/ventas', [
            'cliente_id' => $cliente->id,
            'productos' => $productos,
        ])->assertSessionHasNoErrors();
        $ventaAnterior = Venta::latest('id')->firstOrFail();

        $this->post('/ventas', [
            'cliente_id' => $cliente->id,
            'cliente_corregir' => '1',
            'cliente_nombre' => 'Juan Pérez',
            'cliente_documento' => '11111',
            'cliente_telefono' => '79999999',
            'cliente_email' => 'nuevo@example.com',
            'productos' => $productos,
        ])->assertSessionHasNoErrors();
        $ventaNueva = Venta::latest('id')->firstOrFail();

        $this->assertSame(
            ['Juan Peres', '11111', '50000000', 'anterior@example.com'],
            [$ventaAnterior->nombre_cliente, $ventaAnterior->documento_cliente, $ventaAnterior->telefono_cliente, $ventaAnterior->email_cliente]
        );
        $this->assertSame(
            ['Juan Pérez', '11111', '79999999', 'nuevo@example.com'],
            [$ventaNueva->nombre_cliente, $ventaNueva->documento_cliente, $ventaNueva->telefono_cliente, $ventaNueva->email_cliente]
        );
        $this->get(route('facturas.show', $ventaAnterior))->assertOk()
            ->assertSee('Juan Peres')->assertSee('NIT: 11111')->assertSee('Tel. 50000000')
            ->assertDontSee('Juan Pérez')->assertDontSee('79999999');
        $this->get(route('facturas.show', $ventaNueva))->assertOk()
            ->assertSee('Juan Pérez')->assertSee('NIT: 11111')->assertSee('Tel. 79999999');
        $this->get(route('buscar', ['q' => 'Juan Peres']))->assertOk()->assertSee('Juan Peres');
    }

    public function test_el_comprobante_de_venta_no_se_llama_factura_en_pantalla(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 3]);
        $this->post('/ventas', ['cliente_id' => $this->cliente()->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 1]]]);
        $venta = Venta::sole();

        $this->get("/ventas/{$venta->id}/comprobante")->assertOk()->assertSee('Comprobante de venta')->assertDontSeeText('Factura');
        $this->assertStringContainsString('comprobante_' . $venta->id . '.pdf', $this->get("/ventas/{$venta->id}/comprobante.pdf")->headers->get('Content-Disposition'));
        foreach (['/ventas', '/ventas?modal_venta=directa', '/ventas?modal_venta=pedido', '/pedidos?registrar=definido', '/pedidos?registrar=personalizado', '/'] as $pantalla) {
            $this->get($pantalla)->assertOk()->assertDontSeeText('Factur')->assertDontSeeText('factur');
        }
    }

    public function test_el_nombre_del_cliente_no_admite_numeros(): void
    {
        $base = ['documento' => '99999', 'telefono' => '', 'email' => ''];
        foreach (['Juan 123', 'Pedro2', '4444', '<b>x</b>'] as $malo) {
            $this->post('/clientes', ['nombre' => $malo] + $base)->assertSessionHasErrors('nombre');
        }
        $p = $this->producto(['precio' => 10, 'stock' => 3]);
        $this->post('/ventas', ['cliente_nombre' => 'Luis 7', 'cliente_documento' => '55555', 'productos' => [['producto_id' => $p->id, 'cantidad' => 1]]])
            ->assertSessionHasErrors('cliente_nombre');
        $this->assertSame(0, \App\Models\Cliente::count());

        $this->post('/clientes', ['nombre' => "María-José D'Ávila Ñ. (Club T&O)"] + $base)->assertSessionHasNoErrors();
        // Un nombre antiguo con números no impide corregir otro dato.
        $viejo = $this->cliente(['nombre' => 'Grupo 7', 'documento' => '77777']);
        $this->put("/clientes/{$viejo->id}", ['nombre' => 'Grupo 7', 'documento' => '77777', 'telefono' => '72222222', 'email' => ''])->assertSessionHasNoErrors();
        $this->put("/clientes/{$viejo->id}", ['nombre' => 'Grupo 8', 'documento' => '77777', 'telefono' => '', 'email' => ''])->assertSessionHasErrors('nombre');
        $this->assertSame(['registro', 'telefono'], $viejo->cambios()->orderBy('id')->pluck('campo')->all());
        $this->get('/clientes')->assertSee(route('clientes.historial', $viejo), false)->assertSee('data-solo-texto', false);
        $this->get('/pedidos?registrar=definido')->assertSee('name="cliente_corregir"', false)->assertSee('<div hidden data-cliente-aviso>', false); // el recuadro va oculto
    }

    public function test_pedido_definido_valida_cada_linea_y_conserva_lo_escrito(): void
    {
        $a = $this->producto(['codigo' => 'L1', 'precio' => 10, 'stock' => 9]);
        $b = $this->producto(['codigo' => 'L2', 'precio' => 4, 'stock' => 9]);
        $base = ['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(2)->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 14];

        $this->post('/pedidos', $base)->assertSessionHasErrors('productos');
        $this->post('/pedidos', $base + ['productos' => [['producto_id' => '', 'cantidad' => 1]]])->assertSessionHasErrors('productos.0.producto_id');
        $this->post('/pedidos', $base + ['productos' => [['producto_id' => $a->id, 'cantidad' => 0]]])->assertSessionHasErrors('productos.0.cantidad');
        $this->assertSame(0, Pedido::count());

        $lineas = [['producto_id' => $a->id, 'cantidad' => 2], ['producto_id' => $b->id, 'cantidad' => 2]];
        $this->from('/pedidos?registrar=definido')->followingRedirects()->post('/pedidos', ['adelanto' => 1] + $base + ['productos' => $lineas])
            ->assertSee('name="productos[1][producto_id]"', false)->assertSee('El adelanto debe ser al menos el 50 %');
        $this->post('/pedidos', $base + ['productos' => $lineas])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $pedido = Pedido::with('items')->sole();
        $this->assertSame([28.0, 2], [$pedido->total_pedido, $pedido->items->count()]);
    }

    private function productoGenerico(array $extra = []): Producto
    {
        return $this->producto($extra + [
            'nombre' => 'Base genérica',
            'es_generico' => true,
        ]);
    }

    // ---------- Clientes ----------
    public function test_clientes_crud_y_documento_unico(): void
    {
        $this->post('/clientes', ['nombre' => ' Ana ', 'documento' => '123 456', 'telefono' => '7000 0001', 'email' => 'a@a.com'])
            ->assertRedirect(route('clientes.index'));
        $ana = Cliente::first();
        $this->assertSame('Ana', $ana->nombre);
        $this->assertSame('123456', $ana->documento);
        $this->assertSame('70000001', $ana->telefono);
        $this->get(route('clientes.index'))->assertOk()->assertSee('Ana');

        // Celular boliviano: 8 dígitos, de 50000000 a 79999999.
        foreach (['7000000', '49999999', '80000000', '7000000a', '700000011'] as $malo) {
            $this->post('/clientes', ['nombre' => 'X', 'documento' => '99999', 'telefono' => $malo])->assertSessionHasErrors('telefono');
        }
        $this->put("/clientes/{$ana->id}", ['nombre' => 'Ana', 'documento' => '123456', 'telefono' => '50000000'])->assertSessionHasNoErrors();
        $this->put("/clientes/{$ana->id}", ['nombre' => 'Ana', 'documento' => '123456', 'telefono' => '79999999'])->assertSessionHasNoErrors();

        // El mismo documento con espacios o guiones para otro cliente se rechaza.
        $this->post('/clientes', ['nombre' => 'Otra', 'documento' => '123- 456'])->assertSessionHasErrors('documento');
        $this->assertSame(1, Cliente::count());

        // Editar al mismo cliente conservando su documento: permitido.
        $this->put("/clientes/{$ana->id}", ['nombre' => 'Ana María', 'documento' => '123456'])->assertSessionHasNoErrors();
        $this->assertSame('Ana María', $ana->fresh()->nombre);

        $this->delete("/clientes/{$ana->id}")->assertSessionHas('ok');
        $this->assertSame(0, Cliente::count());
    }

    public function test_editar_cliente_se_muestra_en_una_ventana_flotante(): void
    {
        $cliente = $this->cliente(['nombre' => 'Ana Cliente', 'documento' => '123456']);
        $href = route('clientes.edit', ['cliente' => $cliente, 'buscar' => '', 'page' => 1]);

        $this->get(route('clientes.index'))
            ->assertOk()
            ->assertSee('href="' . e($href) . '"', false);

        $this->get($href)
            ->assertOk()
            ->assertSee('<dialog class="app-dialog cliente-modal" id="cliente-editar-modal"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('value="Ana Cliente"', false)
            ->assertSee('value="123456"', false)
            ->assertSee(route('clientes.update', $cliente), false);
    }

    public function test_busqueda_clientes_esta_en_la_barra_superior_sin_duplicarse(): void
    {
        $this->cliente(['nombre' => 'Ana Cliente']);
        $this->cliente(['nombre' => 'Beatriz Cliente']);

        $respuesta = $this->get(route('clientes.index', ['buscar' => 'Ana']))
            ->assertOk()
            ->assertSee('Ana Cliente')
            ->assertDontSee('Beatriz Cliente')
            ->assertSee('clientes-appbar-search', false)
            ->assertSee('data-live-search-form', false)
            ->assertSee('data-live-results="clientes"', false)
            ->assertSee('aria-controls="rail"', false);

        $this->assertSame(1, substr_count($respuesta->getContent(), 'name="buscar"'));
    }

    public function test_busquedas_del_catalogo_y_clientes_ignoran_mayusculas_tildes_y_usan_subcadenas(): void
    {
        $this->cliente(['nombre' => 'Ángela Campamento']);
        $this->producto(['nombre' => 'Café Acampar']);

        $this->get(route('clientes.index', ['buscar' => 'GELA CAMPA']))
            ->assertOk()
            ->assertSee('Ángela Campamento');
        $this->get(route('productos.index', ['buscar' => 'FE ACAM']))
            ->assertOk()
            ->assertSee('Café Acampar');
        $this->get(route('inventario.index', ['buscar' => 'fe acam']))
            ->assertOk()
            ->assertSee('Café Acampar');
        $this->get(route('buscar', ['q' => 'cafe acam']))
            ->assertOk()
            ->assertSee('Café Acampar');
    }

    public function test_sugerencias_globales_y_filtros_muestran_buscadores_en_vivo(): void
    {
        $this->cliente(['nombre' => 'Ángela Campamento']);
        $this->get(route('buscar.sugerencias', ['q' => 'angela camp']))
            ->assertOk()
            ->assertJsonPath('items.0.titulo', 'Ángela Campamento');

        $this->get(route('productos.index'))
            ->assertOk()
            ->assertSee('data-live-search-form', false)
            ->assertSee('data-live-results="productos"', false);
        $this->get(route('inventario.index'))
            ->assertOk()
            ->assertSee('data-live-search-form', false)
            ->assertSee('name="buscar"', false) // se busca en los filtros, por nombre o código; el buscador superior no se muestra
            ->assertDontSee('data-global-search', false)
            ->assertSee('data-live-results="inventario"', false);
        $this->actingAs($this->admin);
        $this->get(route('reportes.index'))
            ->assertOk()
            ->assertSee('data-filtro="reporte-cliente"', false)
            ->assertSee('data-filtro="reporte-producto"', false);
        $this->actingAs($this->vendedor);
        $this->get(route('ventas.index', ['modal_venta' => 'directa']))
            ->assertOk()
            ->assertSee('data-cliente-search', false)
            ->assertSee('data-venta-product-search', false);
    }

    public function test_modal_nuevo_cliente_se_abre_y_publica_al_endpoint_existente(): void
    {
        $respuesta = $this->get(route('clientes.index'))
            ->assertOk()
            ->assertSee('Nuevo Cliente')
            ->assertSee('data-cliente-modal-open', false)
            ->assertSee('data-cliente-modal-close', false)
            ->assertSee('id="cliente-modal"', false)
            ->assertSee('Nuevo cliente')
            ->assertSee('NOMBRE COMPLETO')
            ->assertSee('CARNET / NIT')
            ->assertSee('CELULAR')
            ->assertSee('EMAIL')
            ->assertSee('placeholder="50000000"', false)
            ->assertSee('Registrar cliente')
            ->assertSee('action="' . route('clientes.store') . '"', false);

        $this->assertSame(1, substr_count($respuesta->getContent(), 'name="nombre"'));
    }

    public function test_modal_nuevo_cliente_reabre_con_errores_de_validacion(): void
    {
        $this->from(route('clientes.index'))
            ->post(route('clientes.store'), [
                'nombre' => '',
                'documento' => '',
                'telefono' => '123',
                'email' => 'correo-invalido',
            ])
            ->assertRedirect(route('clientes.index'))
            ->assertSessionHasErrors(['nombre', 'documento', 'telefono', 'email']);

        $this->get(route('clientes.index'))
            ->assertOk()
            ->assertSee('id="cliente-modal"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('id="cliente-nombre-error"', false)
            ->assertSee('id="cliente-documento-error"', false)
            ->assertSee('id="cliente-telefono-error"', false)
            ->assertSee('id="cliente-email-error"', false)
            ->assertDontSee('data-feedback-modal', false);
    }

    public function test_no_se_elimina_cliente_con_ventas(): void
    {
        $c = $this->cliente();
        Venta::create(['cliente_id' => $c->id, 'usuario_id' => $this->admin->id, 'fecha' => today(), 'total' => 10]);

        $this->delete("/clientes/{$c->id}")->assertSessionHas('error');
        $this->assertSame(1, Cliente::count());
    }

    // ---------- Productos ----------
    public function test_productos_alta_con_imagen_codigo_unico_y_desactivar(): void
    {
        $this->actingAs($this->admin);
        Storage::fake('public');
        $datos = ['nombre' => 'Camisa', 'categoria' => 'Esp. Aventureros', 'color' => 'Azul', 'precio' => 15, 'stock' => 7, 'stock_minimo' => 3];

        $this->post('/productos', $datos + ['imagen' => UploadedFile::fake()->createWithContent('foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='))])->assertSessionHasNoErrors();
        $p = Producto::first();
        $this->assertSame('EAAZU001', $p->codigo);
        $this->assertSame(7, $p->stock);
        $this->assertSame(3, $p->stock_minimo);
        $this->assertEquals(15.0, $p->precio);
        $this->assertNotNull($p->imagen);
        Storage::disk('public')->assertExists('productos/' . $p->imagen);

        // Reemplazar la imagen borra la anterior.
        $vieja = $p->imagen;
        $this->put("/productos/{$p->id}", $datos + ['imagen' => UploadedFile::fake()->createWithContent('otra.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='))])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertNotSame($vieja, $p->imagen);
        Storage::disk('public')->assertMissing('productos/' . $vieja);
        Storage::disk('public')->assertExists('productos/' . $p->imagen);

        // Código consecutivo por categoría + color; no cambia al editar.
        $this->post('/productos', $datos)->assertSessionHasNoErrors();
        $this->assertTrue(Producto::where('codigo', 'EAAZU002')->exists());
        $this->post('/productos', ['categoria' => 'Emblema Aventureros', 'color' => 'cafe'] + $datos);
        $this->assertTrue(Producto::where('codigo', 'EMACAF001')->exists());
        $this->put("/productos/{$p->id}", ['nombre' => 'Camisa v2', 'color' => 'Rojo', 'codigo' => 'HACK'] + $datos)->assertSessionHasNoErrors();
        $this->assertSame('Camisa v2', $p->fresh()->nombre);
        $this->assertSame('EAAZU001', $p->fresh()->codigo);

        // El stock de un producto existente no se cambia desde el Catálogo (solo desde Inventario).
        $this->put("/productos/{$p->id}", ['stock' => 99] + $datos)->assertSessionHasNoErrors();
        $this->assertSame(7, $p->fresh()->stock);
        $this->get("/productos/{$p->id}/edit")->assertOk()->assertDontSee('name="stock"', false)->assertSee('Stock actual: <strong>7</strong>', false);

        // Sin precio o con precio cero no se crea; nombre muy corto o stock exagerado tampoco.
        $this->post('/productos', ['precio' => ''] + $datos)->assertSessionHasErrors('precio');
        $this->post('/productos', ['precio' => '0'] + $datos)->assertSessionHasErrors('precio');
        $this->post('/productos', ['nombre' => 'C'] + $datos)->assertSessionHasErrors('nombre');
        $this->post('/productos', ['stock' => 100001] + $datos)->assertSessionHasErrors('stock');

        $this->post('/productos', ['categoria' => 'Inventada'] + $datos)->assertSessionHasErrors('categoria');
        $this->post('/productos', ['imagen' => UploadedFile::fake()->create('virus.php', 5)] + $datos)->assertSessionHasErrors('imagen');

        $this->delete("/productos/{$p->id}");
        $this->assertFalse($p->fresh()->activo);
        $this->get('/productos')->assertDontSee('Camisa v2');
    }

    public function test_producto_nuevo_acepta_stock_minimo_cero_y_color_personalizado(): void
    {
        $this->actingAs($this->admin);
        $this->post('/productos', [
            'nombre' => 'Parche Turquesa',
            'categoria' => 'Esp. Aventureros',
            'color' => 'Otro',
            'otro_color' => ' Turquesa ',
            'precio' => 8,
            'stock' => 0,
            'stock_minimo' => 0,
        ])->assertSessionHasNoErrors();

        $producto = Producto::firstOrFail();
        $this->assertSame('Turquesa', $producto->color);
        $this->assertSame(0, $producto->stock_minimo);
        $this->assertSame('EATUR001', $producto->codigo);

        $this->put("/productos/{$producto->id}", [
            'nombre' => 'Parche Turquesa actualizado',
            'categoria' => 'Esp. Aventureros',
            'color' => 'Turquesa',
            'stock' => 0,
            'stock_minimo' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Turquesa', $producto->fresh()->color);

        // "Otro" sin escribir el color ya no se acepta.
        $this->post('/productos', ['nombre' => 'Parche sin color', 'categoria' => 'Esp. Aventureros', 'color' => 'Otro', 'otro_color' => '',
            'precio' => 8, 'stock' => 0, 'stock_minimo' => 0])->assertSessionHasErrors('otro_color');
        // Un producto antiguo que quedó como "Otro" se sigue pudiendo editar sin escribirlo.
        $antiguo = $this->producto(['codigo' => 'OTRO1', 'nombre' => 'Antiguo', 'color' => 'Otro']);
        $this->put("/productos/{$antiguo->id}", ['nombre' => 'Antiguo', 'categoria' => $antiguo->categoria, 'color' => 'Otro', 'stock_minimo' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Otro', $antiguo->fresh()->color);
    }

    public function test_producto_con_ventas_no_cambia_nombre_categoria_ni_color(): void
    {
        $p = $this->producto(['nombre' => 'Original', 'stock' => 10]);
        $this->post('/ventas', ['cliente_id' => $this->cliente()->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 1]]])->assertSessionMissing('error');
        $this->actingAs($this->admin);
        $datos = ['nombre' => 'Original', 'categoria' => $p->categoria, 'color' => $p->color, 'stock' => 9, 'stock_minimo' => 2];

        $this->put("/productos/{$p->id}", ['nombre' => 'Otro'] + $datos)->assertSessionHas('error');
        $this->put("/productos/{$p->id}", ['color' => 'Azul'] + $datos)->assertSessionHas('error');
        $this->assertSame('Original', $p->fresh()->nombre);

        // Sin los campos bloqueados (el formulario los envía deshabilitados) sí guarda el resto.
        $this->put("/productos/{$p->id}", ['stock' => 9, 'stock_minimo' => 2])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->assertSame(2, $p->fresh()->stock_minimo);
        $this->assertSame('Rojo', $p->fresh()->color);
    }

    public function test_filtros_de_catalogo_se_aplican(): void
    {
        $this->producto(['codigo' => 'R1', 'nombre' => 'Parche Rojo', 'color' => 'Rojo']);
        $this->producto(['codigo' => 'A1', 'nombre' => 'Parche Azul', 'color' => 'Azul']);
        $this->producto(['codigo' => 'G1', 'nombre' => 'Base genérica', 'es_generico' => true]);

        $this->get('/productos?color=Azul')->assertOk()->assertViewHas('productos', function ($productos) {
            $nombres = $productos->getCollection()->pluck('nombre');
            return $nombres->contains('Parche Azul') && !$nombres->contains('Parche Rojo');
        });
        // El buscador del catálogo (en los filtros, no el general del sistema) busca por código y por nombre.
        $this->get('/productos')->assertSee('placeholder="Nombre o código del producto…"', false)->assertSee('form="catalogo-filtros"', false)->assertSee('id="catalogo-filtros"', false)->assertDontSee('data-global-search', false);
        $this->get('/productos?buscar=R1')->assertOk()->assertViewHas('productos', function ($productos) {
            $nombres = $productos->getCollection()->pluck('nombre');
            return $nombres->contains('Parche Rojo') && !$nombres->contains('Parche Azul');
        })->assertSee('value="R1"', false);
        $this->get('/productos?buscar=parche%20azul&color=Azul')->assertOk()->assertViewHas('productos', function ($productos) {
            return $productos->getCollection()->pluck('nombre')->all() === ['Parche Azul'];
        });
        // El filtro "genérico" se retiró: un enlace antiguo muestra todos, incluidos los registros genéricos.
        $this->get('/productos?tipo=generico')->assertOk()->assertViewHas('tipoFiltro', '')->assertViewHas('productos', function ($productos) {
            $nombres = $productos->getCollection()->pluck('nombre');
            return $nombres->contains('Base genérica') && $nombres->contains('Parche Rojo');
        });
        $this->get('/productos')->assertOk()
            ->assertSee('<option value="catalogo" >Producto definido</option>', false)
            ->assertSee('<option value="personalizado" >Producto personalizado</option>', false)
            ->assertDontSee('<option value="generico"', false);
        $this->get('/productos?tipo[]=x')->assertOk()->assertViewHas('tipoFiltro', '');
        $this->get('/productos?tipo=regular')->assertOk()->assertViewHas('productos', function ($productos) {
            $nombres = $productos->getCollection()->pluck('nombre');
            return $nombres->contains('Parche Rojo') && !$nombres->contains('Base genérica');
        });
        $this->get('/inventario?color=Rojo')->assertOk()->assertViewHas('productos', function ($productos) {
            $nombres = $productos->getCollection()->pluck('nombre');
            return $nombres->contains('Parche Rojo') && !$nombres->contains('Parche Azul');
        });
    }

    public function test_catalogo_respeta_el_orden_alfabetico_seleccionado(): void
    {
        $this->producto(['nombre' => 'Zorro']);
        $this->producto(['nombre' => 'Aventurero']);

        $this->get('/productos?orden=asc')->assertViewHas('productos', fn ($productos) =>
            $productos->pluck('nombre')->values()->all() === ['Aventurero', 'Zorro']);
        $this->get('/productos?orden=desc')->assertViewHas('productos', fn ($productos) =>
            $productos->pluck('nombre')->values()->all() === ['Zorro', 'Aventurero']);
    }

    public function test_catalogo_no_muestra_cantidad_en_la_tabla(): void
    {
        $this->producto(['nombre' => 'Producto sin cantidad en tabla', 'stock' => 13]);

        $this->get('/productos')->assertOk()
            ->assertSee('Producto sin cantidad en tabla')
            ->assertDontSee('<th class="right">Stock</th>', false)
            ->assertDontSee('13 u.');
    }

    public function test_catalogo_muestra_precios_y_solo_el_administrador_los_cambia_con_registro(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-03 15:45'));
        $p = $this->producto(['nombre' => 'Parche Precio', 'precio' => 10]);

        // El vendedor ve el precio pero no puede cambiarlo.
        $this->get('/productos')->assertOk()->assertSee('<th class="right">Precio</th>', false)->assertSee('Bs 10.00')
            ->assertDontSee('data-abrir-dialogo="precio-modal"', false)->assertDontSee('id="precio-modal"', false);
        $this->post(route('productos.precio', $p), ['precio' => 1])->assertForbidden();
        $this->assertSame(10.0, $p->fresh()->precio);

        $this->actingAs($this->admin);
        // En la tabla ya no hay botón "Precio": se edita desde "Editar". La página de detalle conserva "Cambiar precio".
        $this->get('/productos')->assertDontSee('precio-modal', false)->assertDontSee('>Precio</button>', false);
        $this->get(route('productos.show', $p))->assertSee('data-accion="' . route('productos.precio', $p) . '"', false)->assertSee('id="precio-modal"', false);
        foreach (['', 'abc', 0, -5] as $malo) {
            $this->post(route('productos.precio', $p), ['precio' => $malo])->assertSessionHas('error');
        }
        $this->post(route('productos.precio', $p), ['precio' => 10])->assertSessionHas('error'); // mismo precio
        $this->assertDatabaseCount('precios_historial', 0);

        $this->post(route('productos.precio', $p), ['precio' => '12.50'])->assertSessionHas('ok');
        $this->assertSame(12.5, $p->fresh()->precio);
        $h = \App\Models\PrecioHistorial::sole();
        $this->assertSame([$p->id, $this->admin->id, 10.0, 12.5, '2026-12-03 15:45'],
            [$h->producto_id, $h->usuario_id, $h->precio_anterior, $h->precio_nuevo, $h->created_at->format('Y-m-d H:i')]);

        $this->get('/productos')->assertSee($this->admin->nombre)->assertSee('03/12/2026 15:45');
        $this->get(route('productos.show', $p))->assertOk()->assertSee('Historial de precios')->assertSee('03/12/2026 15:45')->assertSee('Bs 12.50');
        $this->actingAs($this->vendedor);
        $this->get(route('productos.show', $p))->assertOk()->assertSee('Bs 12.50')->assertDontSee('Historial de precios')->assertDontSee('Cambiar precio');
    }

    public function test_el_precio_se_edita_desde_el_formulario_del_producto(): void
    {
        $p = $this->producto(['nombre' => 'Parche Editar', 'precio' => 1.7, 'stock_minimo' => 5]);
        $datos = ['nombre' => $p->nombre, 'categoria' => $p->categoria, 'color' => $p->color, 'stock' => $p->stock, 'stock_minimo' => $p->stock_minimo];

        $this->put(route('productos.update', $p), $datos + ['precio' => 9])->assertForbidden(); // vendedor

        $this->actingAs($this->admin);
        $this->get(route('productos.edit', $p))
            ->assertOk()
            ->assertSee('name="precio" value="1.70"', false)
            ->assertSee('data-confirmar-cambio-tipo', false)
            ->assertSee('data-tipo-original="' . $p->tipo_clave . '"', false)
            ->assertSeeInOrder(['data-producto-tipo', '<label>Código</label>'], false);
        $this->get('/productos')->assertSee('name="precio"', false); // el alta también pide precio

        // Sin cambiarlo (mismo valor, vacío o ausente) se conserva y no se registra nada.
        foreach ([['precio' => '1.70'], ['precio' => ''], []] as $extra) {
            $this->put(route('productos.update', $p), $datos + $extra)->assertSessionHasNoErrors();
            $this->assertSame(1.7, $p->fresh()->precio);
        }
        foreach (['abc', -1, 0] as $malo) {
            $this->put(route('productos.update', $p), $datos + ['precio' => $malo])->assertSessionHasErrors('precio');
        }
        $this->assertDatabaseCount('precios_historial', 0);

        $this->put(route('productos.update', $p), $datos + ['precio' => '2.50'])->assertSessionHasNoErrors()->assertRedirect(route('productos.index'));
        $this->assertSame(2.5, $p->fresh()->precio);
        $h = \App\Models\PrecioHistorial::sole();
        $this->assertSame([$p->id, $this->admin->id, 1.7, 2.5], [$h->producto_id, $h->usuario_id, $h->precio_anterior, $h->precio_nuevo]);
        $this->get('/productos')->assertSee('Bs 2.50')->assertSee($this->admin->nombre);

        // Ningún producto puede quedar con precio cero; vacío conserva el actual.
        $this->put(route('productos.update', $p), $datos + ['precio' => '0.00'])->assertSessionHasErrors('precio');
        $this->put(route('productos.update', $p), $datos + ['precio' => ''])->assertSessionHasNoErrors();
        $this->assertSame(2.5, $p->fresh()->precio);
    }

    public function test_catalogo_pagina_resultados_y_conserva_filtros(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            $this->producto([
                'codigo' => 'CAT' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'nombre' => 'Catalogo ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'categoria' => 'Parches Personalizados',
                'color' => 'Rojo',
            ]);
        }

        $url = '/productos?categoria=' . urlencode('Parches Personalizados') . '&color=Rojo&orden=desc';
        $this->get($url)
            ->assertOk()
            ->assertViewHas('productos', function ($productos) {
                $this->assertSame(26, $productos->total());
                $this->assertSame(15, $productos->count());
                $this->assertTrue(str_contains($productos->nextPageUrl(), 'categoria='));
                $this->assertTrue(str_contains($productos->nextPageUrl(), 'color=Rojo'));
                $this->assertTrue(str_contains($productos->nextPageUrl(), 'orden=desc'));
                return true;
            })
            ->assertSee('Siguiente');

        $this->get($url . '&page=2')
            ->assertOk()
            ->assertViewHas('productos', fn ($productos) => $productos->currentPage() === 2
                && $productos->total() === 26
                && $productos->count() === 11);
    }

    public function test_listados_de_pedidos_clientes_y_usuarios_paginan_de_15_en_15(): void
    {
        $cliente = $this->cliente();
        for ($i = 1; $i <= 16; $i++) {
            Pedido::create([
                'cliente_id' => $cliente->id,
                'diseno' => 'Pedido de prueba',
                'fecha_entrega' => today()->addDays(3),
                'adelanto' => 0,
                'total_pedido' => 0,
                'estado' => 'Pendiente',
                'tipo_pedido' => 'definido',
            ]);
        }

        $this->get(route('pedidos.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Página 2 de 2')
            ->assertViewHas('pedidos', fn ($pedidos) => $pedidos->total() === 16
                && $pedidos->perPage() === 15
                && $pedidos->count() === 1);

        for ($i = 1; $i <= 16; $i++) {
            Cliente::create([
                'nombre' => 'Cliente paginado ' . $i,
                'documento' => 'DOC-PAG-' . $i,
            ]);
        }

        $this->get(route('clientes.index', ['buscar' => 'paginado']))
            ->assertOk()
            ->assertSee('Siguiente')
            ->assertViewHas('clientes', fn ($clientes) => $clientes->total() === 16
                && $clientes->perPage() === 15
                && $clientes->count() === 15
                && str_contains($clientes->nextPageUrl(), 'buscar=paginado'));

        for ($i = 1; $i <= 14; $i++) {
            Usuario::create([
                'nombre' => 'Usuario de prueba ' . $i,
                'usuario' => 'usuario_prueba_' . $i,
                'password' => 'password123',
                'rol' => 'Vendedor',
                'estado' => 'Activo',
            ]);
        }

        $this->actingAs($this->admin)
            ->get(route('usuarios.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Página 2 de 2')
            ->assertViewHas('usuarios', fn ($usuarios) => $usuarios->total() === 16
                && $usuarios->perPage() === 15
                && $usuarios->count() === 1);
    }

    // ---------- Inventario ----------
    public function test_admin_modifica_stock_y_precio_sin_negativos(): void
    {
        $this->actingAs($this->admin);
        $p = $this->producto(['stock' => 3, 'precio' => 10]);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 8, 'precio' => '12.50'])->assertSessionHasNoErrors();
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 8, 'precio' => '12.5'])->assertSessionHasNoErrors(); // mismo precio: no se registra
        $this->assertSame(1, \App\Models\PrecioHistorial::count());
        $h = \App\Models\PrecioHistorial::first();
        $this->assertEquals([10.0, 12.5, $this->admin->id], [$h->precio_anterior, $h->precio_nuevo, $h->usuario_id]);
        $this->get('/inventario')->assertOk()->assertSee('Historial de precios');
        $this->assertSame(8, $p->fresh()->stock);
        $this->assertEquals(12.5, $p->fresh()->precio);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => -1, 'precio' => -5])->assertSessionHasErrors(['stock', 'precio']);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 'abc', 'precio' => 1])->assertSessionHasErrors('stock');
        $this->assertSame(8, $p->fresh()->stock);

        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 0, 'precio' => 12.5]);
        $this->get('/inventario')->assertSee('Sin stock');
    }

    public function test_ingreso_multiple_actualiza_stock_y_registra_al_usuario_autenticado(): void
    {
        $this->actingAs($this->admin);
        $primero = $this->producto(['codigo' => 'ING1', 'nombre' => 'Parche Primero', 'stock' => 3]);
        $segundo = $this->producto(['codigo' => 'ING2', 'nombre' => 'Parche Segundo', 'stock' => 8]);

        $this->get('/inventario')->assertOk()
            ->assertSee('Ingresar productos')
            ->assertSee('Parche Primero')
            ->assertSee('Registrado por');

        $this->post('/inventario/ingresos', [
            'usuario_id' => 999,
            'entradas' => [
                ['producto_id' => $primero->id, 'cantidad' => 4],
                ['producto_id' => $segundo->id, 'cantidad' => 2],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(7, $primero->fresh()->stock);
        $this->assertSame(10, $segundo->fresh()->stock);
        $this->assertSame(2, InventarioIngreso::count());
        $this->assertDatabaseHas('inventario_ingresos', [
            'producto_id' => $primero->id,
            'usuario_id' => $this->admin->id,
            'cantidad' => 4,
        ]);
        $this->assertDatabaseHas('inventario_ingresos', [
            'producto_id' => $segundo->id,
            'usuario_id' => $this->admin->id,
            'cantidad' => 2,
        ]);
    }

    public function test_ingreso_multiple_no_aplica_parcialmente_si_supera_stock_maximo(): void
    {
        $this->actingAs($this->admin);
        $primero = $this->producto(['stock' => 5]);
        $segundo = $this->producto(['stock' => 99999]);

        $this->post('/inventario/ingresos', [
            'entradas' => [
                ['producto_id' => $primero->id, 'cantidad' => 3],
                ['producto_id' => $segundo->id, 'cantidad' => 2],
            ],
        ])->assertSessionHasErrors('entradas.1.cantidad');

        $this->assertSame(5, $primero->fresh()->stock);
        $this->assertSame(99999, $segundo->fresh()->stock);
        $this->assertSame(0, InventarioIngreso::count());
    }

    public function test_filtro_estado_inventario_considera_stock_cero_o_negativo_sin_stock(): void
    {
        $this->producto(['codigo' => 'OK1', 'nombre' => 'Disponible', 'stock' => 1]);
        $this->producto(['codigo' => 'S0', 'nombre' => 'Agotado', 'stock' => 0]);
        $this->producto(['codigo' => 'SN', 'nombre' => 'Stock negativo', 'stock' => -1]);

        $this->get('/inventario?estado=ok')
            ->assertOk()
            ->assertViewHas('productos', function ($productos) {
                $nombres = $productos->getCollection()->pluck('nombre');
                return $nombres->contains('Disponible')
                    && !$nombres->contains('Agotado')
                    && !$nombres->contains('Stock negativo');
            });

        $this->get('/inventario?estado=sin%20stock')
            ->assertOk()
            ->assertViewHas('productos', function ($productos) {
                $nombres = $productos->getCollection()->pluck('nombre');
                return $nombres->contains('Agotado')
                    && $nombres->contains('Stock negativo')
                    && !$nombres->contains('Disponible');
            });

        $this->get('/inventario?estado=desconocido')
            ->assertOk()
            ->assertViewHas('productos', function ($productos) {
                $nombres = $productos->getCollection()->pluck('nombre');
                return $nombres->contains('Disponible')
                    && $nombres->contains('Agotado')
                    && $nombres->contains('Stock negativo');
            });
    }

    // ---------- Ventas ----------
    public function test_venta_directa_descuenta_stock_y_genera_factura(): void
    {
        $c = $this->cliente();
        $a = $this->producto(['codigo' => 'A', 'precio' => 10, 'stock' => 10]);
        $b = $this->producto(['codigo' => 'B', 'precio' => 5, 'stock' => 4]);

        // El mismo producto en dos líneas suma: 2+3 > 4 en stock.
        $this->post('/ventas', ['cliente_id' => $c->id, 'productos' => [['producto_id' => $b->id, 'cantidad' => 2], ['producto_id' => $b->id, 'cantidad' => 3]]])
            ->assertSessionHas('error');
        $this->assertSame(0, Venta::count());

        $r = $this->post('/ventas', ['cliente_id' => $c->id, 'productos' => [['producto_id' => $a->id, 'cantidad' => 3], ['producto_id' => $b->id, 'cantidad' => 2]]]);
        $venta = Venta::with('detalles')->firstOrFail();
        $r->assertRedirect(route('facturas.show', $venta));

        $this->assertEquals(40.0, $venta->total);
        $this->assertCount(2, $venta->detalles);
        $this->assertSame(7, $a->fresh()->stock);
        $this->assertSame(2, $b->fresh()->stock);
        $this->assertSame($this->vendedor->id, $venta->usuario_id);

        // Sin productos no hay venta.
        $this->post('/ventas', ['cliente_id' => $c->id])->assertSessionHasErrors('productos');
        $this->assertSame(1, Venta::count());
    }

    public function test_factura_de_venta_directa_cierra_el_modal_y_muestra_solo_imprimir_y_descargar(): void
    {
        $cliente = $this->cliente();
        $producto = $this->producto(['stock' => 2]);

        $respuesta = $this->post('/ventas?modal_venta=directa', [
            'cliente_id' => $cliente->id,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ]);
        $venta = Venta::firstOrFail();
        $respuesta->assertRedirect(route('facturas.show', ['venta' => $venta, 'venta_directa' => 1]));

        $this->get(route('facturas.show', ['venta' => $venta, 'venta_directa' => 1]))
            ->assertOk()
            ->assertSee('data-venta-modal-completada', false)
            ->assertSee('Imprimir')
            ->assertSee('Descargar PDF')
            ->assertDontSee('Volver a ventas');

        $this->get(route('facturas.show', $venta))
            ->assertOk()
            ->assertDontSee('data-venta-modal-completada', false)
            ->assertSee('Imprimir')
            ->assertSee('Descargar PDF')
            ->assertDontSee('Volver a ventas');
    }

    public function test_venta_directa_reutiliza_ci_existente_o_crea_cliente_nuevo(): void
    {
        $existente = $this->cliente(['nombre' => 'Cliente Existente', 'documento' => '12-345 678']);
        $productoExistente = $this->producto(['stock' => 3]);
        $this->post('/ventas?modal_venta=directa', [
            'cliente_nombre' => 'Nombre ingresado distinto',
            'cliente_documento' => '12345678',
            'productos' => [['producto_id' => $productoExistente->id, 'cantidad' => 1]],
        ])->assertSessionHasNoErrors();

        $ventaExistente = Venta::firstOrFail();
        $this->assertSame($existente->id, $ventaExistente->cliente_id);
        $this->assertSame(1, Cliente::count());

        $productoNuevo = $this->producto(['stock' => 2]);
        $this->post('/ventas?modal_venta=directa', [
            'cliente_nombre' => 'Cliente Nuevo Venta',
            'cliente_documento' => '98-76 543',
            'cliente_telefono' => '7000-0000',
            'cliente_email' => 'nuevo@example.com',
            'productos' => [['producto_id' => $productoNuevo->id, 'cantidad' => 1]],
        ])->assertSessionHasNoErrors();

        $clienteNuevo = Cliente::where('documento', '9876543')->firstOrFail();
        $ventaNueva = Venta::latest('id')->firstOrFail();
        $this->assertSame($clienteNuevo->id, $ventaNueva->cliente_id);
        $this->assertSame('70000000', $clienteNuevo->telefono);
        $this->assertSame(2, Cliente::count());
        $this->get(route('clientes.index'))->assertSee('Cliente Nuevo Venta');
    }

    public function test_venta_directa_reabre_modal_y_muestra_errores_de_cliente(): void
    {
        $producto = $this->producto(['stock' => 2]);
        $url = route('ventas.index', ['modal_venta' => 'directa']);

        $this->from($url)->followingRedirects()->post('/ventas?modal_venta=directa', [
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]],
        ])->assertOk()
            ->assertSee('id="venta-directa-modal"', false)
            ->assertSee('Ingresa el apellido o el nombre completo del cliente.')
            ->assertSee('Ingresa el CI/NIT del cliente.')
            ->assertDontSee('data-feedback-modal', false);

        $this->assertSame(0, Cliente::count());
        $this->assertSame(0, Venta::count());
        $this->assertSame(2, $producto->fresh()->stock);
    }

    public function test_venta_directa_desde_modal_registra_varios_productos_y_muestra_nit(): void
    {
        $cliente = $this->cliente(['nombre' => 'Cliente Modal', 'documento' => '987654321']);
        $primero = $this->producto(['codigo' => 'MOD1', 'nombre' => 'Parche Modal Uno', 'stock' => 6]);
        $segundo = $this->producto(['codigo' => 'MOD2', 'nombre' => 'Parche Modal Dos', 'stock' => 4]);

        $this->get('/ventas?modal_venta=directa')->assertOk()
            ->assertSee('data-cliente-opcion-documento="987654321"', false)
            ->assertSee('Parche Modal Uno');

        $this->post('/ventas?modal_venta=directa', [
            'cliente_id' => $cliente->id,
            'productos' => [
                ['producto_id' => $primero->id, 'cantidad' => 2],
                ['producto_id' => $segundo->id, 'cantidad' => 3],
            ],
        ])->assertSessionHasNoErrors();

        $venta = Venta::with('detalles')->firstOrFail();
        $this->assertSame([4, 1], [$primero->fresh()->stock, $segundo->fresh()->stock]);
        $this->assertCount(2, $venta->detalles);
        $this->get(route('facturas.show', $venta))->assertOk()->assertSee('NIT: 987654321');
        $this->get(route('facturas.pdf', $venta))->assertOk();
    }

    public function test_modal_de_pedido_listo_no_permite_editar_cantidad_y_factura_la_cantidad_original(): void
    {
        $cliente = $this->cliente(['nombre' => 'Cliente Pedido Modal', 'documento' => '123456789']);
        $producto = $this->producto(['stock' => 10, 'precio' => 10]);
        $pedido = $this->crearPedido($cliente, $producto, 2, 10, 'Listo');
        $item = $pedido->items->firstOrFail();

        $this->get('/ventas?modal_venta=pedido')->assertOk()
            ->assertSee('Pedido Nº ' . $pedido->id)
            ->assertSee('NIT / documento: 123456789')
            ->assertSee(route('ventas.index', [
                'modal_venta' => 'pedido',
                'editar_pedido_id' => $pedido->id,
            ]));

        $this->get(route('ventas.index', [
            'modal_venta' => 'pedido',
            'editar_pedido_id' => $pedido->id,
        ]))->assertOk()
            ->assertDontSee('cantidades[' . $item->id . ']', false)
            ->assertDontSee('Guardar cambios')
            ->assertDontSee('Agregar producto')
            ->assertSee('Emitir comprobante');

        $cliente->update(['nombre' => 'Cliente Actualizado']);
        $this->post("/ventas/pedido/{$pedido->id}", [
            'cantidades' => [$item->id => 1],
        ])->assertSessionHas('error', 'Las cantidades de un pedido Listo no se pueden editar.');
        $this->assertSame(2, $item->fresh()->cantidad);
        $this->assertSame(0, Venta::count());

        $respuesta = $this->post(route('ventas.pedido', [
            'pedido' => $pedido,
            'modal_venta' => 'pedido',
            'editar_pedido_id' => $pedido->id,
        ]), ['saldo_cobrado' => 1]);
        $venta = Venta::firstOrFail();
        $respuesta->assertRedirect(route('facturas.show', ['venta' => $venta, 'venta_pedido' => 1]));
        $this->assertSame(8, $producto->fresh()->stock);
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $this->assertEquals(20.0, $venta->total);
        $this->assertSame('Cliente Actualizado', $venta->nombre_cliente);
        $this->get(route('facturas.show', ['venta' => $venta, 'venta_pedido' => 1]))
            ->assertOk()
            ->assertSee('data-venta-modal-completada', false);
    }

    public function test_pedido_personalizado_muestra_el_detalle_guardado_en_pedidos_y_ventas(): void
    {
        $cliente = $this->cliente(['nombre' => 'Cliente Diseño Guardado']);
        $base = $this->productoGenerico(['nombre' => 'Base genérica']);
        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Parche personalizado',
            'color' => 'Azul',
            'catalogo' => '1',
            'descripcion' => 'Flores bordadas',
            'cantidad' => 2,
            'tamano' => 'Mediano',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 10,
            'forma_pago_adelanto' => 'Transferencia',
        ])->assertSessionHasNoErrors()->assertRedirect(route('pedidos.index') . '#pedidos-registrados');

        $pedido = Pedido::with(['productoBase', 'items.producto'])->latest('id')->firstOrFail();
        $producto = $pedido->items->firstOrFail()->producto;
        $this->assertSame('Transferencia', $pedido->forma_pago_adelanto);
        $this->assertSame($base->id, $pedido->producto_base_id);
        $this->assertFalse($producto->es_generico);
        $this->assertTrue($producto->activo);
        $this->assertTrue($base->tieneMovimientos());
        $this->actingAs($this->admin);
        $this->put("/productos/{$base->id}", ['nombre' => 'Base renombrada'])->assertSessionHas('error');
        $this->assertSame('Base genérica', $base->fresh()->nombre);
        $this->actingAs($this->vendedor);

        $this->get(route('pedidos.index'))->assertOk()
            ->assertSee('Parche personalizado')
            ->assertSee('Base genérica: Base genérica')
            ->assertSee('Flores bordadas')
            ->assertSee('Transferencia');

        $this->get(route('ventas.index', ['modal_venta' => 'pedido']))->assertOk()
            ->assertSee('Pedido Nº ' . $pedido->id)
            ->assertSee('2x Parche personalizado')
            ->assertSee('Flores bordadas')
            ->assertSee('Aún no está listo')
            ->assertDontSee(route('ventas.index', [
                'modal_venta' => 'pedido',
                'editar_pedido_id' => $pedido->id,
            ]), false);

        $producto->update(['stock' => 2]);
        $pedido->update(['estado' => 'Listo']);

        $this->get(route('ventas.index', ['modal_venta' => 'pedido']))->assertOk()
            ->assertSee(route('ventas.index', [
                'modal_venta' => 'pedido',
                'editar_pedido_id' => $pedido->id,
            ]));

        $this->get(route('ventas.index', [
            'modal_venta' => 'pedido',
            'editar_pedido_id' => $pedido->id,
        ]))->assertOk()
            ->assertSee('Base genérica: Base genérica')
            ->assertSee('Flores bordadas')
            ->assertSee('Mediano · Color principal: Azul')
            ->assertSee('Parche personalizado');

        $this->actingAs($this->admin);
        $this->get('/reportes?tipo=pedidos')->assertOk()
            ->assertSee('Base genérica: Base genérica');
        $this->actingAs($this->vendedor);

        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();

        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $this->assertSame('Parche personalizado', Venta::firstOrFail()->detalles()->firstOrFail()->producto->nombre);
    }

    public function test_modal_de_pedido_rechaza_edicion_de_cantidad_en_pedido_listo(): void
    {
        $cliente = $this->cliente();
        $producto = $this->producto(['stock' => 10, 'precio' => 10]);
        $pedido = $this->crearPedido($cliente, $producto, 2, 10, 'Listo');
        $item = $pedido->items->firstOrFail();

        $this->post("/ventas/pedido/{$pedido->id}", [
            'accion' => 'guardar',
            'cantidades' => [$item->id => 1],
        ])->assertSessionHas('error', 'Las cantidades de un pedido Listo no se pueden editar.');

        $this->assertSame('Listo', $pedido->fresh()->estado);
        $this->assertSame(2, $pedido->items()->firstOrFail()->cantidad);
        $this->assertEquals(20.0, $pedido->fresh()->total_pedido);
        $this->assertSame(0, Venta::count());
        $this->assertSame(10, $producto->fresh()->stock);
    }

    public function test_venta_cobra_el_precio_vigente_al_confirmar(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $p->update(['precio' => 12]); // cambió después de abrir la ventana de venta

        $this->post('/ventas', ['cliente_id' => $this->cliente()->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 2]]]);
        $venta = Venta::with('detalles')->firstOrFail();
        $this->assertEquals(24.0, $venta->total);
        $this->assertEquals(12.0, $venta->detalles->first()->precio_unitario);
    }

    public function test_error_de_base_en_venta_no_se_muestra_al_usuario(): void
    {
        $p = $this->producto(['stock' => 5]);
        Schema::drop('venta_detalle');

        $this->post('/ventas', ['cliente_id' => $this->cliente()->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 2]]])->assertStatus(500)->assertSessionMissing('error');
        $this->assertSame(0, Venta::count());
        $this->assertSame(5, $p->fresh()->stock);
    }

    public function test_venta_con_descuento_en_bs(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $c = $this->cliente();
        $base = ['cliente_id' => $c->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 3]]];

        $this->post('/ventas', $base + ['descuento' => 31])->assertSessionHas('error');
        $this->post('/ventas', $base + ['descuento' => -1])->assertSessionHasErrors('descuento');
        $this->assertSame(0, Venta::count());
        $this->assertSame(5, $p->fresh()->stock);

        $this->post('/ventas', $base + ['descuento' => '4.50'])->assertSessionMissing('error');
        $venta = Venta::firstOrFail();
        $this->assertEquals([25.5, 4.5], [$venta->total, $venta->descuento]);
        $this->get(route('facturas.show', $venta))->assertSee('Descuento');
        $this->get(route('facturas.pdf', $venta))->assertOk();
    }

    public function test_venta_valida_datos_del_cliente_y_que_tenga_productos(): void
    {
        $this->post('/ventas', [])->assertSessionHasErrors(['cliente_nombre', 'cliente_documento', 'productos']);
        $this->post('/ventas', ['cliente_id' => $this->cliente()->id, 'productos' => []])->assertSessionHasErrors('productos');
    }

    public function test_venta_no_permite_productos_inactivos_ni_cantidades_invalidas(): void
    {
        $c = $this->cliente();
        $p = $this->producto(['activo' => false]);
        $this->post('/ventas', ['cliente_id' => $c->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 1]]])->assertSessionHas('error');
        $ok = $this->producto();
        $this->post('/ventas', ['cliente_id' => $c->id, 'productos' => [['producto_id' => $ok->id, 'cantidad' => 0]]])->assertSessionHasErrors('productos.0.cantidad');
        $this->post('/ventas', ['cliente_id' => $c->id, 'productos' => [['producto_id' => $ok->id, 'cantidad' => 100001]]])->assertSessionHasErrors('productos.0.cantidad');
        $this->assertSame(0, Venta::count());
    }

    public function test_pedidos_muestra_botones_y_solo_el_formulario_seleccionado(): void
    {
        $this->get('/pedidos')->assertOk()
            ->assertSee('<span>Producto definido</span>', false)
            ->assertSee('<span>Producto personalizado</span>', false)
            ->assertDontSee('Confirmar pedido de producto definido')
            ->assertDontSee('Confirmar pedido de producto personalizado');

        $this->get(route('pedidos.index', ['registrar' => 'definido']))
            ->assertSee('<dialog class="app-dialog" id="pedido-modal"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('Pedido de producto definido')
            ->assertSee('name="forma_pago_adelanto"', false)
            ->assertSee('value="Transferencia"', false)
            ->assertDontSee('Marcar como prioritario')
            ->assertSeeInOrder([
                'data-cliente-search',
                'name="cliente_nombre"',
                'name="cliente_documento"',
                'name="cliente_telefono"',
                'name="cliente_email"',
                'name="productos[0][producto_id]"',
                'name="productos[0][cantidad]"',
                'Agregar otro producto',
                'Total del pedido',
            ], false)
            ->assertSeeInOrder([
                'name="fecha_entrega"',
                'name="adelanto"',
                'name="forma_pago_adelanto"',
            ], false)
            ->assertSee('Confirmar pedido de producto definido')
            ->assertDontSee('Confirmar pedido de producto personalizado');

        $personalizado = $this->get(route('pedidos.index', ['registrar' => 'personalizado']))
            ->assertSee('<dialog class="app-dialog" id="pedido-modal"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('Pedido de producto personalizado')
            ->assertSee('name="forma_pago_adelanto"', false)
            ->assertSee('value="QR"', false)
            ->assertDontSee('Guardar también como producto nuevo en el catálogo')
            ->assertSee('Confirmar pedido de producto personalizado')
            ->assertDontSee('Confirmar pedido de producto definido');
    }

    public function test_nuevo_usuario_se_crea_desde_una_ventana_que_se_reabre_si_hay_errores(): void
    {
        $this->actingAs($this->admin);
        $this->get('/usuarios')->assertOk()
            ->assertSee('+ Nuevo usuario')
            ->assertSee('data-abrir-dialogo="usuario-modal"', false)
            ->assertSee('id="usuario-modal"', false)
            ->assertDontSee('data-open-on-load', false)
            ->assertDontSee('class="modal-form"', false);

        $datos = ['_formulario' => 'nuevo-usuario', 'nombre' => 'Ana Repetida', 'usuario' => $this->admin->usuario, 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1', 'rol' => 'Vendedor'];
        $this->from('/usuarios')->followingRedirects()->post('/usuarios', $datos)
            ->assertSee('Ya existe ese nombre de usuario.')
            ->assertSee('data-open-on-load', false)
            ->assertSee('value="Ana Repetida"', false)
            ->assertSee('<option value="Vendedor" selected>', false);

        $this->from('/usuarios')->followingRedirects()->post('/usuarios', ['usuario' => 'ana.vendedor'] + $datos)
            ->assertSee('Usuario creado correctamente.')
            ->assertSee('ana.vendedor');
    }

    public function test_alta_de_usuario_exige_nombre_con_apellido_y_confirmacion(): void
    {
        $this->actingAs($this->admin);
        $this->get('/usuarios')->assertOk()
            ->assertSee('Confirmar contraseña')
            ->assertSee('data-ver-clave="nuevo-password"', false)
            ->assertSee('data-ver-clave="nuevo-password-confirmacion"', false);

        $datos = ['nombre' => 'Mery Condori Mamani', 'usuario' => 'mery.condori', 'password' => 'condori.2026', 'password_confirmation' => 'condori.2026', 'rol' => 'Vendedor'];
        foreach (['', 'Mery', 'Mery  Condori', '   '] as $nombre) {
            $this->post('/usuarios', ['nombre' => $nombre] + $datos)->assertSessionHasErrors('nombre');
        }
        $this->post('/usuarios', ['password_confirmation' => 'otra-distinta'] + $datos)->assertSessionHasErrors('password');
        $this->post('/usuarios', ['password_confirmation' => ''] + $datos)->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('usuarios', ['usuario' => 'mery.condori']);

        $this->post('/usuarios', $datos)->assertSessionHasNoErrors();
        $this->assertTrue(\Hash::check('condori.2026', Usuario::where('usuario', 'mery.condori')->value('password')));
    }

    public function test_ventas_por_pedido_agrupa_listos_y_faltantes_por_fecha_de_entrega(): void
    {
        $cliente = $this->cliente();
        $producto = $this->producto(['precio' => 10, 'stock' => 50]);
        $crear = function (string $estado, int $dias) use ($cliente, $producto) {
            $p = $this->crearPedido($cliente, $producto, 1);
            $p->update(['estado' => $estado, 'fecha_entrega' => today()->addDays($dias)]);
            return $p->id;
        };
        $pendienteLejano = $crear('Pendiente', 20);
        $listoLejano = $crear('Listo', 15);
        $enProceso = $crear('EnProceso', 5);
        $listoAtrasado = $crear('Listo', -3);
        $pendienteAtrasado = $crear('Pendiente', -1);
        $crear('Cancelado', -10); // cerrado: no figura

        $r = $this->get('/ventas?modal_venta=pedido')->assertOk()
            ->assertSeeInOrder(['Listos para vender', 'Aún no están listos'])
            ->assertSee('venta-pedido-card venta-pedido-Listo', false)
            ->assertSee('venta-pedido-card venta-pedido-Pendiente', false)
            ->assertSee('venta-pedido-card venta-pedido-EnProceso', false)
            ->assertSee('· atrasado')->assertSee('Aún no está listo');
        $this->assertSame([$listoAtrasado, $listoLejano, $pendienteAtrasado, $enProceso, $pendienteLejano], $r->viewData('pedidos')->pluck('id')->all());
        // "Vender" solo en los listos.
        foreach ([$listoAtrasado => true, $listoLejano => true, $pendienteAtrasado => false, $enProceso => false] as $id => $vende) {
            $enlace = e(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $id]));
            $vende ? $r->assertSee('href="' . $enlace . '"', false) : $r->assertDontSee('href="' . $enlace . '"', false);
        }
    }

    public function test_ventas_directa_y_por_pedido_abren_sus_modales_en_la_pestana_actual_y_factura_en_otra(): void
    {
        $pedido = $this->crearPedido($this->cliente(), $this->producto(['precio' => 10, 'stock' => 5]), 1, null, 'Listo');
        $html = $this->get('/ventas?modal_venta=pedido')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<a [^>]*href="[^"]*modal_venta=directa"(?![^>]*target="_blank")/', $html);
        $enlacePedido = 'editar_pedido_id=' . $pedido->id;
        $this->assertMatchesRegularExpression('/<a [^>]*href="[^"]*' . $enlacePedido . '"(?![^>]*target="_blank")/', $html, $enlacePedido);

        $htmlDirecta = $this->get('/ventas?modal_venta=directa')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<form method="POST" action="[^"]*modal_venta=directa" target="_blank">/', $htmlDirecta);
        $htmlPedido = $this->get('/ventas?modal_venta=pedido&editar_pedido_id=' . $pedido->id)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<form method="POST" action="[^"]*modal_venta=pedido[^"]*" target="_blank">/', $htmlPedido);
        $this->assertMatchesRegularExpression('/<a class="btn btn-outline btn-small" href="[^"]*modal_venta=pedido">/', $html);

        $venta = Venta::create([
            'cliente_id' => $pedido->cliente_id,
            'usuario_id' => $this->vendedor->id,
            'fecha' => today(),
            'total' => 10,
            'descuento' => 0,
            'forma_pago' => 'Efectivo',
        ]);
        $htmlHistorial = $this->get('/ventas')->assertOk()->getContent();
        $comprobante = e(route('facturas.show', $venta));
        $this->assertStringContainsString('href="' . $comprobante . '" target="_blank" rel="noopener noreferrer"', $htmlHistorial);
    }

    /** Envía un pedido personalizado de un solo producto escrito en plano (como un único bloque del formulario). */
    private function postPersonalizado(array $datos): \Illuminate\Testing\TestResponse
    {
        $campos = ['nombre_producto' => 'nombre', 'color' => 'color', 'color_fondo' => 'color_fondo', 'color_fondo_otro' => 'color_fondo_otro',
            'descripcion' => 'descripcion', 'cantidad' => 'cantidad', 'tamano' => 'tamano', 'imagen' => 'imagen', 'catalogo' => 'catalogo'];
        $producto = ['color_borde' => 'Dorado'];
        foreach ($campos as $plano => $campo) {
            if (array_key_exists($plano, $datos)) {
                $producto[$campo] = $datos[$plano];
                unset($datos[$plano]);
            }
        }

        return $this->post(route('pedidos.personalizado.store'), $datos + ['productos' => [$producto]]);
    }

    public function test_un_pedido_personalizado_admite_varios_productos_con_sus_tres_colores(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==');
        $linea = fn (array $x) => $x + ['catalogo' => '1', 'cantidad' => 1, 'color' => 'Rojo', 'color_fondo' => 'Blanco', 'color_borde' => 'Dorado', 'descripcion' => 'd', 'tamano' => 'Pequeño'];
        $productos = [
            $linea(['nombre' => 'Escudo Norte', 'cantidad' => 4, 'tamano' => 'Mediano', 'descripcion' => 'Escudo con pino']),
            $linea(['nombre' => 'Banderín Sur', 'cantidad' => 2, 'color' => 'Azul Marino', 'color_fondo' => 'Otro', 'color_fondo_otro' => '#26c6da', 'color_borde' => 'Naranja', 'descripcion' => 'Banderín triangular',
                'imagen' => UploadedFile::fake()->createWithContent('sur.png', $png)]),
            $linea(['nombre' => 'Parche Este', 'tamano' => 'Super Grande', 'color' => 'Otro', 'color_otro' => '#00897B', 'color_borde' => 'Otro', 'color_borde_otro' => '#B0BEC5']),
        ];
        $base = ['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(5)->toDateString(), 'estado' => 'Pendiente', 'productos' => $productos];
        // Total 4×10 + 2×7 + 25 = 79 → adelanto mínimo 39,50.
        $this->post(route('pedidos.personalizado.store'), $base + ['adelanto' => 39])->assertSessionHas('error');
        $this->assertSame(0, Pedido::count());
        $this->post(route('pedidos.personalizado.store'), $base + ['adelanto' => 39.5])->assertSessionHasNoErrors();

        $pedido = Pedido::with('items.producto')->sole();
        $this->assertSame([79.0, null, null], [$pedido->total_pedido, $pedido->colores, $pedido->tamano]);
        $this->assertSame([
            ['Escudo Norte', 4, 10.0, 'Rojo', 'Blanco', 'Dorado'],
            ['Banderín Sur', 2, 7.0, 'Azul Marino', '#26C6DA', 'Naranja'],
            ['Parche Este', 1, 25.0, '#00897B', 'Blanco', '#B0BEC5'],
        ], $pedido->items->map(fn ($i) => [$i->producto_nombre, $i->cantidad, $i->precio_unitario, $i->color, $i->color_fondo, $i->color_borde])->all());
        $this->assertSame(['Rojo', 'Azul Marino', '#00897B'], $pedido->items->map(fn ($i) => $i->producto->color)->all());
        $this->assertSame('PPOTR001', $pedido->items[2]->producto->codigo);
        $this->assertSame([false, true, false], $pedido->items->map(fn ($i) => (bool) $i->producto->imagen)->all());
        $this->assertTrue($pedido->items->every(fn ($i) => $i->producto->es_personalizado && $i->producto->activo && $i->producto->stock === 0));

        // Se ven todos: lista de pedidos, ventas, reporte y detalle del producto.
        $this->get('/pedidos')->assertSeeText('Color principal: Rojo')->assertSeeText('Fondo: #26C6DA')->assertSeeText('Borde: #B0BEC5')->assertSee('Banderín triangular')
            ->assertSee('<span class="color-dot color-hex" style="background:#26C6DA"></span>#26C6DA', false);
        $this->get('/ventas?modal_venta=pedido')->assertSee('Productos personalizados')->assertSee('Borde: Dorado')->assertSee('Parche Este:');
        $segundo = $pedido->items[1];
        $this->get(route('productos.show', $segundo->producto))->assertSee('#26C6DA')->assertSee('Banderín triangular')->assertDontSee('Escudo con pino');
        $this->actingAs($this->admin);
        $this->get('/reportes?tipo=pedidos')->assertSeeText('Fondo: #26C6DA')->assertSeeText('Borde: Dorado');
        $this->get('/reportes?tipo=pedidos&export=excel')->assertOk();

        // En el catálogo cada producto del pedido es una opción de origen y se completa el elegido.
        $this->get('/productos')->assertSee('data-item="' . $segundo->id . '"', false)->assertSee('Pedido Nº ' . $pedido->id . ' · Parche Este');
        $segundo->producto->update(['activo' => false]);
        $this->post('/productos', ['tipo' => 'personalizado', 'pedido_origen_id' => $pedido->id, 'pedido_item_origen_id' => $segundo->id, 'precio' => '5.00'])->assertSessionHasNoErrors();
        $this->assertTrue($segundo->producto->fresh()->activo);
    }

    public function test_cada_producto_del_pedido_personalizado_se_valida_por_separado(): void
    {
        $form = $this->get('/pedidos?registrar=personalizado')->assertOk()
            ->assertSee('name="productos[0][color_borde]"', false)->assertSee('name="productos[__i__][nombre]"', false)
            ->assertSee('+ Agregar otro producto')->assertSee('<option value="Naranja" data-tono="#FB8C00"', false);
        $html = $form->getContent();
        $this->assertSame(6, substr_count($html, '<option value="Naranja" data-tono="#FB8C00"'));
        $this->assertStringNotContainsString('<option value="Sin borde"', $html);
        $ok = ['nombre' => 'Ab', 'cantidad' => 1, 'color' => 'Rojo', 'color_fondo' => 'Blanco', 'color_borde' => 'Naranja', 'descripcion' => 'd', 'tamano' => 'Pequeño'];
        $base = ['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(5)->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 5];
        $enviar = fn (array $productos) => $this->post(route('pedidos.personalizado.store'), $base + ['productos' => $productos]);

        $enviar([])->assertSessionHasErrors('productos');
        $enviar(array_fill(0, Pedido::MAXIMO_PRODUCTOS + 1, $ok))->assertSessionHasErrors('productos');
        $enviar(['texto suelto'])->assertSessionHasErrors('productos.0');
        $enviar([$ok, ['color_borde' => ''] + $ok])->assertSessionHasErrors(['productos.1.color_borde' => 'Producto 2: elige el color de borde.']);
        $enviar([$ok, ['color_borde' => 'Sin borde'] + $ok])->assertSessionHasErrors('productos.1.color_borde');
        $enviar([$ok, ['color' => 'Otro', 'color_otro' => '  '] + $ok])->assertSessionHasErrors('productos.1.color_otro');
        $enviar([$ok, ['color_borde' => 'Otro'] + $ok])->assertSessionHasErrors('productos.1.color_borde_otro');
        foreach (['naranja', '#FB8C0', '#GG8C00', 'FB8C00', '#FB8C00AA'] as $malo) {
            $enviar([$ok, ['color' => 'Otro', 'color_otro' => $malo] + $ok])
                ->assertSessionHasErrors(['productos.1.color_otro' => 'Producto 2: el color principal debe ser un código como #FB8C00.']);
        }
        $enviar([$ok, ['color_fondo' => 'Sin borde'] + $ok])->assertSessionHasErrors('productos.1.color_fondo');
        $enviar([$ok, ['tamano' => 'Otro'] + $ok])->assertSessionHasErrors('productos.1.tamano');
        $this->assertSame(0, Pedido::count());
        $enviar([['color' => '', 'color_fondo' => ''] + $ok])->assertSessionHasNoErrors();
        $item = Pedido::sole()->items()->sole();
        $this->assertSame([null, null, 'Naranja'], [$item->color, $item->color_fondo, $item->color_borde]);
        $this->assertSame('Otro', $item->producto->color);

        // Tras un error se conservan todos los bloques escritos.
        $this->from('/pedidos?registrar=personalizado')->followingRedirects()
            ->post(route('pedidos.personalizado.store'), $base + ['productos' => [['nombre' => 'Primero guardado'] + $ok, ['nombre' => 'Segundo guardado', 'descripcion' => ''] + $ok]])
            ->assertSee('value="Primero guardado"', false)->assertSee('value="Segundo guardado"', false)->assertSee('Producto 2: escribe la descripción.');
    }

    public function test_la_migracion_copia_el_diseno_de_los_pedidos_anteriores_a_sus_productos(): void
    {
        $this->postPersonalizado(['cliente_id' => $this->cliente()->id, 'nombre_producto' => 'Antiguo', 'color' => 'Azul', 'color_fondo' => 'Negro', 'descripcion' => 'Diseño previo',
            'cantidad' => 1, 'tamano' => 'Grande', 'fecha_entrega' => today()->addDay()->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 7.5])->assertSessionHasNoErrors();
        $migracion = require database_path('migrations/2026_12_08_000001_varios_productos_personalizados.php');
        $migracion->down(); // como estaba antes: el diseño solo en el pedido
        $migracion->up();

        $item = Pedido::sole()->items()->sole();
        $this->assertSame(['Azul', 'Negro', null, 'Grande', 'Diseño previo'], [$item->color, $item->color_fondo, $item->color_borde, $item->tamano, $item->diseno]);
    }

    public function test_el_pedido_personalizado_no_publica_el_producto_y_aun_asi_se_factura(): void
    {
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Parche Reservado', 'adelanto' => 3.5]);
        $producto = $pedido->items->first()->producto;
        $this->assertFalse($producto->activo); // guardado con el pedido, fuera del Catálogo
        $this->get('/productos?buscar=Parche%20Reservado')->assertViewHas('productos', fn ($l) => $l->isEmpty());
        $this->get('/pedidos')->assertSee('Parche Reservado');

        $this->aprobarYEntregar($pedido);
        $this->get('/ventas?modal_venta=pedido')->assertSee(e(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id])), false);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $venta = Venta::firstOrFail();
        $this->get(route('facturas.show', $venta))->assertOk()->assertSee('Parche Reservado');
        $this->assertFalse($producto->fresh()->activo);

        // El Administrador puede publicarlo después, aunque el pedido ya esté entregado.
        $this->actingAs($this->admin);
        $this->get('/productos')->assertSee('data-item="' . $pedido->items->first()->id . '"', false)->assertSee('Aún no está en el catálogo');
        $this->post('/productos', ['tipo' => 'personalizado', 'pedido_origen_id' => $pedido->id, 'precio' => '5.00'])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->assertTrue($producto->fresh()->activo);
        $this->get('/productos')->assertDontSee('data-item="' . $pedido->items->first()->id . '"', false); // ya no queda nada por publicar
    }

    public function test_la_casilla_publica_el_producto_y_un_rechazado_no_se_ofrece(): void
    {
        $this->get('/pedidos?registrar=personalizado')->assertSee('name="productos[0][catalogo]"', false)->assertSee('Guardar también en el Catálogo');
        $oculto = $this->pedidoPersonalizado(['nombre_producto' => 'Sin Casilla']);
        $mismo = $this->pedidoPersonalizado(['nombre_producto' => 'Sin Casilla']);
        $this->assertSame($oculto->items->first()->producto_id, $mismo->items->first()->producto_id);
        $this->assertFalse($mismo->items->first()->producto->fresh()->activo);
        $publicado = $this->pedidoPersonalizado(['nombre_producto' => 'Sin Casilla', 'catalogo' => '1']);
        $this->assertTrue($publicado->items->first()->producto->fresh()->activo);

        $rechazado = $this->pedidoPersonalizado(['nombre_producto' => 'No Va']);
        $this->actingAs($this->admin)->post(route('pedidos.rechazar', $rechazado), ['motivo' => 'x']);
        $this->post('/productos', ['tipo' => 'personalizado', 'pedido_origen_id' => $rechazado->id, 'precio' => '5.00'])->assertSessionHasErrors('pedido_origen_id');
    }

    public function test_el_pedido_recien_guardado_se_muestra_arriba_una_sola_vez(): void
    {
        $pronto = $this->pedidoPersonalizado(['nombre_producto' => 'Entrega Pronto', 'fecha_entrega' => today()->addDay()->toDateString()]);
        $lejano = $this->pedidoPersonalizado(['nombre_producto' => 'Entrega Lejana', 'fecha_entrega' => today()->addDays(60)->toDateString()]);

        $this->get('/pedidos')->assertViewHas('pedidos', fn ($l) => $l->first()->id === $lejano->id)
            ->assertSee('class="pedido-nuevo"', false)->assertSee('<span class="pedido-nuevo-marca">Nuevo</span>', false);
        // Al volver a entrar, manda otra vez la fecha de entrega.
        $this->get('/pedidos')->assertViewHas('pedidos', fn ($l) => $l->first()->id === $pronto->id)->assertDontSee('pedido-nuevo', false);

        $definido = $this->crearPedido($this->cliente(['documento' => '55555']), $this->producto(['stock' => 5]), 1);
        $this->get('/pedidos')->assertViewHas('pedidos', fn ($l) => $l->first()->id === $definido->id);
    }

    public function test_pedidos_registrados_no_muestran_la_columna_prioridad(): void
    {
        $this->crearPedido($this->cliente(), $this->producto(['precio' => 10]), 1);
        $this->get('/pedidos')->assertOk()
            ->assertSee('<th hidden>Prioridad</th>', false)
            ->assertSee('<td hidden>', false);
    }

    public function test_pedidos_se_ordenan_por_fecha_de_entrega_y_los_cerrados_al_final(): void
    {
        $cliente = $this->cliente();
        $producto = $this->producto(['precio' => 10]);
        $crear = function (string $entrega, array $extra = []) use ($cliente, $producto) {
            $p = $this->crearPedido($cliente, $producto, 1);
            $p->update(['fecha_entrega' => $entrega] + $extra);
            return $p->id;
        };
        $lejano = $crear('2026-03-20');
        $cancelado = $crear('2026-01-05', ['estado' => 'Cancelado']); // fecha más próxima, pero cerrado
        $proximo = $crear('2026-02-01');
        $mismoDiaNormal = $crear('2026-02-10');
        $mismoDiaPrioritario = $crear('2026-02-10', ['priorizado' => true]);

        $this->get('/pedidos'); // la primera visita muestra arriba el recién guardado; las siguientes, por entrega

        $this->get('/pedidos')
            ->assertViewHas('pedidos', fn ($pedidos) => $pedidos->pluck('id')->all()
                === [$proximo, $mismoDiaPrioritario, $mismoDiaNormal, $lejano, $cancelado]);
    }

    /** Adelanto por defecto: el mínimo (50 %). */
    /** Como Administrador: aprueba (si está Pendiente) y entrega; devuelve la respuesta de «Entregar» y vuelve al Vendedor. */
    private function entregarComoAdmin(Pedido $pedido): \Illuminate\Testing\TestResponse
    {
        $this->actingAs($this->admin);
        if ($pedido->fresh()->estado === 'Pendiente') {
            $this->post(route('pedidos.aprobar', $pedido));
        }
        $respuesta = $this->post(route('pedidos.entregar', $pedido));
        $this->actingAs($this->vendedor);

        return $respuesta;
    }

    /** @var array<int, array{producto_id: int, cantidad: int}> líneas que irán en el próximo pedido definido */
    private array $lineas = [];

    private function linea(int $productoId, int $cantidad): void
    {
        $this->lineas[] = ['producto_id' => $productoId, 'cantidad' => $cantidad];
    }

    /** Envía el pedido definido con las líneas anotadas; si se registra, se empieza de cero. */
    private function registrarPedido(array $datos): \Illuminate\Testing\TestResponse
    {
        $respuesta = $this->post('/pedidos', $datos + ['productos' => $this->lineas]);
        if (!session()->has('error') && !session()->has('errors')) {
            $this->lineas = [];
        }

        return $respuesta;
    }

    private function crearPedido(Cliente $c, Producto $p, int $cant, ?float $adelanto = null, string $estado = 'Pendiente'): Pedido
    {
        $this->linea($p->id, $cant);
        $this->registrarPedido([
            'cliente_id' => $c->id, 'fecha_pedido' => '2026-01-10', 'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => $estado, 'adelanto' => $adelanto ?? Pedido::adelantoMinimo($p->precio * $cant),
        ])->assertSessionHasNoErrors()->assertRedirect(route('pedidos.index') . '#pedidos-registrados');

        return Pedido::with('items')->latest('id')->first();
    }

    public function test_pedido_se_registra_con_items_y_total(): void
    {
        $p = $this->producto(['precio' => 12, 'stock' => 1]); // el pedido no reserva stock
        $pedido = $this->crearPedido($this->cliente(), $p, 5, 30);

        $this->assertEquals(60.0, $pedido->total_pedido);
        $this->assertEquals(30.0, $pedido->saldo);
        $this->assertSame('Efectivo', $pedido->forma_pago_adelanto);
        $this->assertSame('definido', $pedido->tipo_pedido);
        $this->assertFalse($pedido->priorizado);
        $this->assertCount(1, $pedido->items);
        $this->assertSame('2026-01-10', $pedido->created_at->toDateString());
        $this->assertSame(1, $p->fresh()->stock);

        $nombreProducto = $pedido->items->firstOrFail()->producto_nombre;
        $this->get(route('pedidos.index'))->assertOk()
            ->assertDontSee('id="pedido-modal"', false)
            ->assertSee('data-feedback-modal', false)
            ->assertSee('Pedido registrado correctamente.')
            ->assertSee($nombreProducto);
        $this->get(route('ventas.index', ['modal_venta' => 'pedido']))->assertOk()
            ->assertSee('Pedido Nº ' . $pedido->id)
            ->assertSee('5x ' . $nombreProducto)
            ->assertSee('Aún no está listo');
    }

    public function test_pedido_definido_acepta_stock_cero_y_marca_prioridad(): void
    {
        $cliente = $this->cliente();
        $producto = $this->producto(['precio' => 10, 'stock' => 0]);
        $normal = $this->crearPedido($cliente, $producto, 1);
        $this->linea($producto->id, 2);
        $this->registrarPedido([
            'cliente_id' => $cliente->id,
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 10,
            'forma_pago_adelanto' => 'Cheque',
        ])->assertSessionHasErrors('forma_pago_adelanto');
        $this->registrarPedido([
            'cliente_id' => $cliente->id,
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 10,
            'forma_pago_adelanto' => 'QR',
            'priorizado' => '1',
        ])->assertSessionHasNoErrors();

        $prioritario = Pedido::latest('id')->firstOrFail();
        $this->assertSame('definido', $prioritario->tipo_pedido);
        $this->assertSame('QR', $prioritario->forma_pago_adelanto);
        $this->assertTrue($prioritario->priorizado);
        $this->assertSame(0, $producto->fresh()->stock);
        $this->get('/pedidos')->assertViewHas('pedidos', fn ($pedidos) => $pedidos->first()->id === $prioritario->id
            && $pedidos->first()->id !== $normal->id)->assertSee('QR');
    }

    public function test_pedido_definido_se_marca_listo_solo_si_hay_stock_disponible(): void
    {
        $producto = $this->producto(['precio' => 10, 'stock' => 3]);
        $cliente = $this->cliente();
        $primero = $this->crearPedido($cliente, $producto, 3);
        $segundo = $this->crearPedido($cliente, $producto, 1);

        $this->assertSame('Listo', $primero->fresh()->estado);
        $this->assertSame('Pendiente', $segundo->fresh()->estado);
        $this->get(route('ventas.index', ['modal_venta' => 'pedido']))
            ->assertSee(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $primero->id]))
            ->assertDontSee(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $segundo->id]));

        $producto->update(['stock' => 4]);
        $this->entregarComoAdmin($segundo)->assertSessionHas('ok');
        $this->get(route('ventas.index', ['modal_venta' => 'pedido']))
            ->assertSee(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $segundo->id]));

        $this->post("/ventas/pedido/{$primero->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->post("/ventas/pedido/{$segundo->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, Venta::count());
        $this->assertSame(0, $producto->fresh()->stock);
    }

    public function test_pedido_definido_crea_cliente_nuevo_y_lo_muestra_en_clientes(): void
    {
        $producto = $this->producto(['precio' => 10, 'stock' => 0]);
        $this->linea($producto->id, 1);

        $this->registrarPedido([
            'cliente_nombre' => 'María Nueva',
            'cliente_documento' => '12-34 567',
            'cliente_telefono' => '7000-0000',
            'cliente_email' => 'maria@example.com',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 5,
        ])->assertSessionHasNoErrors();

        $cliente = Cliente::where('documento', '1234567')->firstOrFail();
        $pedido = Pedido::latest('id')->firstOrFail();
        $this->assertSame($cliente->id, $pedido->cliente_id);
        $this->assertSame('María Nueva', $cliente->nombre);
        $this->assertSame('70000000', $cliente->telefono);
        $this->get(route('clientes.index'))->assertSee('María Nueva');
    }

    public function test_pedido_personalizado_reutiliza_cliente_por_ci_normalizado(): void
    {
        $cliente = $this->cliente(['nombre' => 'Cliente Existente', 'documento' => '12-34 567']);
        $base = $this->productoGenerico();

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_nombre' => 'Otro nombre',
            'cliente_documento' => '1234567',
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Parche personalizado',
            'color' => 'Azul',
            'descripcion' => 'Flores bordadas',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 3.5,
        ])->assertSessionHasNoErrors();

        $pedido = Pedido::latest('id')->firstOrFail();
        $this->assertSame($cliente->id, $pedido->cliente_id);
        $this->assertSame(1, Cliente::count());
        $this->assertSame('Cliente Existente', $cliente->fresh()->nombre);

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_nombre' => 'Cliente Nuevo Personalizado',
            'cliente_documento' => '98-76 543',
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Otro parche personalizado',
            'color' => 'Rojo',
            'descripcion' => 'Diseño nuevo',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 3.5,
        ])->assertSessionHasNoErrors();

        $clienteNuevo = Cliente::where('documento', '9876543')->firstOrFail();
        $pedidoNuevo = Pedido::latest('id')->firstOrFail();
        $this->assertSame($clienteNuevo->id, $pedidoNuevo->cliente_id);
        $this->assertSame(2, Cliente::count());
        $this->get(route('clientes.index'))->assertSee('Cliente Nuevo Personalizado');
    }

    public function test_pedido_personalizado_se_guarda_sin_base_y_muestra_ninguna_en_detalles_y_reportes(): void
    {
        $cliente = $this->cliente();
        $this->get(route('pedidos.index', ['registrar' => 'personalizado']))
            ->assertOk()
            ->assertSee('<option value="ninguna" data-producto-base-ninguna data-filtro-siempre', false)
            ->assertSee('>Ninguna</option>', false);

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => 'ninguna',
            'nombre_producto' => 'Parche sin base',
            'color' => 'Azul',
            'descripcion' => 'Diseño sin base genérica',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 3.5,
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('pedidos.index') . '#pedidos-registrados');

        $pedido = Pedido::with('items.producto')->latest('id')->firstOrFail();
        $this->assertNull($pedido->producto_base_id);
        $this->get('/pedidos')->assertOk()->assertSee('Base genérica: Ninguna');
        $this->actingAs($this->admin);
        $this->get('/reportes?tipo=pedidos')->assertOk()->assertSee('Base genérica: Ninguna');
        $this->get('/reportes?tipo=pedidos&export=excel')
            ->assertOk()->assertSee('Base genérica: Ninguna');
        $this->actingAs($this->vendedor);

        $this->aprobarYEntregar($pedido);
        $this->get(route('ventas.index', [
            'modal_venta' => 'pedido',
            'editar_pedido_id' => $pedido->id,
        ]))->assertOk()->assertSee('Base genérica: Ninguna');
    }

    public function test_pedido_personalizado_crea_producto_activo_en_catalogo_y_se_vende_al_aprobarse(): void
    {
        $cliente = $this->cliente();
        $base = $this->productoGenerico();

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => $base->id,
            'catalogo' => '1',
            'nombre_producto' => 'Parche Integrado',
            'color' => 'Azul',
            'descripcion' => 'Diseño integrado con inventario',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 3.5,
        ])->assertSessionHasNoErrors();

        $pedido = Pedido::with('items.producto')->latest('id')->firstOrFail();
        $producto = $pedido->items->firstOrFail()->producto;
        $this->assertTrue($producto->activo);
        $this->assertSame(0, $producto->stock);
        $this->assertSame('pendiente', $pedido->aprobacion);
        $this->get('/productos?buscar=Parche%20Integrado')->assertOk()->assertSee('Parche Integrado');

        $this->aprobarYEntregar($pedido);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();

        $venta = Venta::with('detalles')->firstOrFail();
        $this->assertSame($producto->id, $venta->detalles->firstOrFail()->producto_id);
        $this->assertSame(0, $producto->fresh()->stock); // se fabrica a pedido: no usa stock
    }

    public function test_el_personalizado_va_solo_al_catalogo_sin_stock_ni_cantidades(): void
    {
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Parche Registrado', 'color' => 'Rojo', 'tamano' => 'Mediano', 'adelanto' => 20,
            'cantidad' => 4, 'color_fondo' => 'Negro', 'descripcion' => 'Escudo con estrellas', 'catalogo' => '1']);
        $producto = $pedido->items->firstOrFail()->producto;
        $this->assertSame([true, true, 0, 0, 10.0, 'Parches Personalizados', 'Rojo'],
            [$producto->activo, $producto->es_personalizado, $producto->stock, $producto->stock_minimo, $producto->precio, $producto->categoria, $producto->color]);

        // En el catálogo figura con los datos del pedido, sin stock.
        $this->get('/productos?buscar=Parche%20Registrado')->assertOk()->assertSee('Parche Registrado')->assertSee('Bs 10.00');
        $this->get(route('productos.show', $producto))->assertOk()
            ->assertSee('Escudo con estrellas')->assertSee('Negro')->assertSee('Mediano')->assertSee('Pedido Nº ' . $pedido->id)
            ->assertDontSee('<label>Stock</label>', false)->assertDontSee('unidades');

        // Ni inventario, ni ventas directas, ni pedidos de producto definido, ni alertas de stock.
        $this->get('/inventario?buscar=Parche%20Registrado')->assertViewHas('productos', fn ($x) => $x->isEmpty())
            ->assertViewHas('productosParaIngreso', fn ($x) => !$x->contains('id', $producto->id));
        $this->get('/ventas?modal_venta=directa')->assertViewHas('productos', fn ($x) => !$x->contains('id', $producto->id));
        $this->get('/pedidos?registrar=definido')->assertViewHas('productos', fn ($x) => !$x->contains('id', $producto->id));
        $this->post('/ventas', ['cliente_id' => $pedido->cliente_id, 'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]]])->assertSessionHas('error');
        $this->registrarPedido(['cliente_id' => $pedido->cliente_id, 'fecha_entrega' => today()->addDay()->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 100,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 1]]])->assertSessionHas('error', fn ($m) => str_contains($m, 'Ya no está disponible'));
        $this->assertSame(0, Producto::activos()->conStock()->whereKey($producto->id)->count());

        $this->actingAs($this->admin);
        $this->post('/inventario/ingresos', ['entradas' => [['producto_id' => $producto->id, 'cantidad' => 3]]])->assertSessionHasErrors('entradas.0.producto_id');
        $this->post("/inventario/{$producto->id}/ingresos", ['cantidad' => 3])->assertNotFound();
        $this->post("/inventario/{$producto->id}/ajustar", ['stock' => 5, 'precio' => 7])->assertSessionHas('error');
        $this->assertSame(0, $producto->fresh()->stock);
        $this->assertDatabaseCount('inventario_ingresos', 0);

        // Alta y edición desde el catálogo: lo que llegue de stock se ignora.
        $this->post('/productos', ['tipo' => 'personalizado', 'nombre' => 'Suelto', 'categoria' => 'Parches Personalizados', 'color' => 'Azul', 'precio' => 5, 'stock' => 50, 'stock_minimo' => 9])->assertSessionHasNoErrors();
        $suelto = Producto::where('nombre', 'Suelto')->sole();
        $this->assertSame([0, 0], [$suelto->stock, $suelto->stock_minimo]);
        $this->put(route('productos.update', $suelto), ['tipo' => 'personalizado', 'nombre' => 'Suelto', 'categoria' => 'Parches Personalizados', 'color' => 'Azul', 'precio' => 6])->assertSessionHasNoErrors();
        $this->assertSame([0, 6.0], [$suelto->fresh()->stock, $suelto->fresh()->precio]);
        // Un producto definido sigue exigiendo su stock.
        $this->post('/productos', ['tipo' => 'catalogo', 'nombre' => 'Definido', 'categoria' => 'Esp. Aventureros', 'color' => 'Azul', 'precio' => 5])->assertSessionHasErrors(['stock', 'stock_minimo']);
    }

    public function test_la_migracion_publica_en_catalogo_los_personalizados_con_pedido_abierto(): void
    {
        $abierto = $this->pedidoPersonalizado(['nombre_producto' => 'Quedó interno'])->items->first()->producto;
        $suelto = $this->producto(['codigo' => 'PPX1', 'nombre' => 'Retirado', 'es_personalizado' => true, 'activo' => false]);
        $abierto->update(['activo' => false]);

        (require database_path('migrations/2026_12_07_000001_publicar_personalizados_en_catalogo.php'))->up();

        $this->assertTrue($abierto->fresh()->activo);
        $this->assertFalse($suelto->fresh()->activo);
    }

    public function test_pedido_personalizado_reutiliza_producto_identico_sin_duplicarlo(): void
    {
        $cliente = $this->cliente();
        $existente = $this->producto([
            'nombre' => 'Parche Águila',
            'categoria' => 'Parches Personalizados',
            'color' => 'Azul',
            'precio' => Pedido::PRECIOS_TAMANOS['Pequeño'],
            'stock' => 0,
            'activo' => false,
        ]);

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => 'ninguna',
            'catalogo' => '1',
            'nombre_producto' => 'parche aguila',
            'color' => 'Azul',
            'descripcion' => 'Mismo producto, nueva orden',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 3.5,
        ])->assertSessionHasNoErrors();

        $pedido = Pedido::with('items')->latest('id')->firstOrFail();
        $this->assertSame($existente->id, $pedido->items->firstOrFail()->producto_id);
        $this->assertSame(1, Producto::count());
        $this->assertTrue($existente->fresh()->activo);
    }

    public function test_pedido_personalizado_usa_precios_fijos_y_la_imagen_es_opcional(): void
    {
        $cliente = $this->cliente();
        $base = $this->productoGenerico();
        $formulario = $this->get('/pedidos?registrar=personalizado')->assertOk();
        foreach (Pedido::PRECIOS_TAMANOS as $tamano => $precio) {
            $formulario->assertSee('<option value="' . $tamano . '" data-precio="' . $precio . '"', false);
        }
        $formulario->assertDontSee('value="Otro" data-precio=', false)->assertDontSee('Precio manual (Bs)');

        foreach (Pedido::PRECIOS_TAMANOS as $tamano => $precio) {
            $cantidad = 2;
            $total = $cantidad * $precio;
            $this->postPersonalizado([
                'color_fondo' => 'Blanco',
                'cliente_id' => $cliente->id,
                'producto_base_id' => $base->id,
                'nombre_producto' => 'Parche ' . $tamano,
                'color' => 'Azul',
                'descripcion' => 'Diseño de prueba ' . $tamano,
                'cantidad' => $cantidad,
                'tamano' => $tamano,
                'fecha_entrega' => today()->addDays(3)->toDateString(),
                'estado' => 'Pendiente',
                'adelanto' => $total / 2,
            ])->assertSessionHasNoErrors();

            $pedido = Pedido::with('items.producto')->latest('id')->firstOrFail();
            $producto = $pedido->items->first()->producto;
            $this->assertSame('personalizado', $pedido->tipo_pedido);
            $this->assertEquals((float) $precio, $producto->precio);
            $this->assertSame(0, $producto->stock);
            $this->assertNull($producto->imagen);
            $this->assertEquals((float) $total, $pedido->total_pedido);
        }

        $this->get('/pedidos')->assertOk()
            ->assertSee('Producto personalizado')
            ->assertSee('Diseño de prueba Pequeño');
        $this->actingAs($this->admin);
        $this->get('/reportes?tipo=pedidos')->assertOk()
            ->assertSee('Prioridad')
            ->assertSee('Normal')
            ->assertSee('Producto personalizado');
    }

    public function test_pedido_personalizado_super_grande_usa_precio_fijo_y_acepta_imagen(): void
    {
        Storage::fake('public');
        $cliente = $this->cliente();
        $base = $this->productoGenerico();
        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Parche especial',
            'color' => 'Rojo',
            'descripcion' => 'Diseño especial',
            'cantidad' => 2,
            'tamano' => 'Super Grande',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => '25',
            'imagen' => UploadedFile::fake()->createWithContent(
                'referencia.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==')
            ),
        ])->assertSessionHasNoErrors();

        $pedido = Pedido::with('items.producto')->latest('id')->firstOrFail();
        $producto = $pedido->items->first()->producto;
        $this->assertEquals(25.0, $producto->precio);
        $this->assertEquals(50.0, $pedido->total_pedido);
        $this->assertNotNull($producto->imagen);
        Storage::disk('public')->assertExists('productos/' . $producto->imagen);

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Tamaño inválido',
            'color' => 'Rojo',
            'descripcion' => 'Diseño',
            'cantidad' => 1,
            'tamano' => 'Otro',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 1,
        ])->assertSessionHasErrors('productos.0.tamano');
        $this->assertSame(1, Pedido::count());

        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => $base->id,
            'nombre_producto' => 'No listo sin stock',
            'color' => 'Rojo',
            'descripcion' => 'Diseño',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Listo',
            'adelanto' => 3.5,
        ])->assertSessionHas('error');
        $this->assertSame(1, Pedido::count());
    }

    public function test_pedido_personalizado_solo_queda_listo_al_aprobarse_y_no_usa_stock(): void
    {
        $cliente = $this->cliente();
        $base = $this->productoGenerico();
        $this->postPersonalizado([
            'color_fondo' => 'Blanco',
            'cliente_id' => $cliente->id,
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Parche de encargo',
            'color' => 'Verde',
            'descripcion' => 'Diseño bajo pedido',
            'cantidad' => 2,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 7,
        ])->assertSessionHasNoErrors();
        $pedido = Pedido::with('items')->latest('id')->firstOrFail();
        $producto = Producto::findOrFail($pedido->items->first()->producto_id);

        // El vendedor no puede marcarlo Listo ni venderlo antes de la aprobación, aunque haya stock.
        $producto->update(['stock' => 5]);
        $this->actingAs($this->admin)->post(route('pedidos.entregar', $pedido))->assertSessionHas('error');
        $this->actingAs($this->vendedor);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');
        $this->assertSame('Pendiente', $pedido->fresh()->estado);

        $this->aprobarYEntregar($pedido);
        $this->assertSame('Listo', $pedido->fresh()->estado);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $this->assertSame(5, $producto->fresh()->stock); // no descuenta stock
    }

    public function test_adelanto_mayor_al_total_se_rechaza(): void
    {
        $p = $this->producto(['precio' => 10]);
        $this->linea($p->id, 1);
        $this->registrarPedido(['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(5)->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 99])
            ->assertSessionHas('error');
        $this->assertSame(0, Pedido::count());
    }

    public function test_adelanto_menor_al_50_por_ciento_se_rechaza(): void
    {
        $p = $this->producto(['precio' => 10.25]);
        $this->linea($p->id, 1);
        $datos = ['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(5)->toDateString(), 'estado' => 'Pendiente'];
        $this->get(route('pedidos.index', ['registrar' => 'definido']))
            ->assertOk()->assertSee('data-precio="10.25"', false)->assertSee('data-pedido-minimo', false); // el mínimo lo muestra app.js

        $this->registrarPedido($datos + ['adelanto' => '5.12'])->assertSessionHas('error'); // 50 % de 10.25 = 5.125 → 5.13
        $this->registrarPedido($datos)->assertSessionHas('error');
        $this->assertSame(0, Pedido::count());
        $this->registrarPedido($datos + ['adelanto' => '5.13'])->assertSessionMissing('error');
        $this->assertSame(1, Pedido::count());
    }

    public function test_pedido_no_se_crea_entregado_ni_listo_sin_stock(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 3]);
        $this->linea($p->id, 5);
        $datos = ['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(5)->toDateString(), 'adelanto' => 25];

        $this->registrarPedido($datos + ['estado' => 'Entregado'])->assertSessionHasErrors('estado');
        $this->registrarPedido($datos + ['estado' => 'Listo'])->assertSessionHas('error');
        $this->assertSame(0, Pedido::count());
    }

    public function test_listo_requiere_stock_contando_otros_pedidos_listos(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $primero = $this->crearPedido($this->cliente(), $p, 3, null, 'Listo');
        $segundo = $this->crearPedido(Cliente::first(), $p, 3);

        // Hay 5 en stock, pero 3 ya esperan en el primer pedido Listo: quedan 2.
        $this->entregarComoAdmin($segundo)->assertSessionHas('error');
        $this->assertSame('EnProceso', $segundo->fresh()->estado); // quedó aprobado, sin entregar

        $p->update(['stock' => 6]);
        $this->entregarComoAdmin($segundo)->assertSessionHas('ok');
        $this->assertSame('Listo', $segundo->fresh()->estado);
        $this->assertSame('Listo', $primero->fresh()->estado);

    }

    public function test_adelanto_igual_al_total_con_centavos_se_acepta(): void
    {
        // 0.7 + 0.1 en coma flotante da 0.7999…; sin redondeo, un adelanto de 0.80 parecía mayor al total.
        $this->linea($this->producto(['precio' => 0.7])->id, 1);
        $this->linea($this->producto(['precio' => 0.1])->id, 1);
        $this->registrarPedido(['cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->toDateString(), 'estado' => 'Pendiente', 'adelanto' => '0.80'])
            ->assertSessionMissing('error');
        $this->assertEquals(0.0, Pedido::firstOrFail()->saldo);
    }

    public function test_fecha_de_entrega_desde_hoy_y_fecha_del_pedido_hasta_hoy(): void
    {
        $this->linea($this->producto()->id, 1);
        $datos = ['cliente_id' => $this->cliente()->id, 'estado' => 'Pendiente', 'adelanto' => 5];
        $this->registrarPedido($datos + ['fecha_entrega' => today()->subDay()->toDateString()])->assertSessionHasErrors('fecha_entrega');
        $this->registrarPedido($datos + ['fecha_entrega' => today()->addDay()->toDateString(), 'fecha_pedido' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors('fecha_pedido');
        $this->assertSame(0, Pedido::count());
        $this->registrarPedido($datos + ['fecha_entrega' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(1, Pedido::count());
    }

    public function test_carnet_solo_numeros_y_correo_con_formato_valido(): void
    {
        $base = ['nombre' => 'Ana Ruiz', 'telefono' => ''];
        foreach (['1234', '1234567890123456', '12A456', 'ABC-123'] as $malo) {
            $this->post('/clientes', $base + ['documento' => $malo])->assertSessionHasErrors('documento');
        }
        foreach (['anagmail.com', 'ana@gmail', 'ana @gmail.com', 'ana..x@gmail.com', '.ana@gmail.com', 'ana@gmail.c', 'ana@@gmail.com'] as $malo) {
            $this->post('/clientes', $base + ['documento' => '5555501', 'email' => $malo])->assertSessionHasErrors('email');
        }
        $this->assertSame(0, Cliente::count());
        $this->post('/clientes', $base + ['documento' => '55-555 01', 'email' => ' Ana.Ruiz@Gmail.com.bo '])->assertSessionHasNoErrors();
        $this->assertSame(['5555501', 'ana.ruiz@gmail.com.bo'], [Cliente::sole()->documento, Cliente::sole()->email]);

        // El selector de ventas y pedidos aplica las mismas reglas.
        $p = $this->producto(['stock' => 5]);
        $venta = ['cliente_nombre' => 'Luis Mamani', 'productos' => [['producto_id' => $p->id, 'cantidad' => 1]]];
        $this->post('/ventas', $venta + ['cliente_documento' => '123'])->assertSessionHasErrors('cliente_documento');
        $this->post('/ventas', $venta + ['cliente_documento' => '1234567', 'cliente_email' => 'luis@correo'])->assertSessionHasErrors('cliente_email');
        $this->assertSame(0, Venta::count());
    }

    public function test_inventario_no_deja_el_precio_en_cero(): void
    {
        $this->actingAs($this->admin);
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 5, 'precio' => 0])->assertSessionHasErrors('precio');
        $this->assertSame(10.0, $p->fresh()->precio);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 100001, 'precio' => 10])->assertSessionHasErrors('stock');
    }

    public function test_fecha_de_entrega_no_puede_ser_anterior_al_pedido(): void
    {
        $this->linea($this->producto()->id, 1);
        $this->registrarPedido(['cliente_id' => $this->cliente()->id, 'fecha_pedido' => '2026-03-10', 'fecha_entrega' => '2026-03-09', 'estado' => 'Pendiente'])
            ->assertSessionHasErrors('fecha_entrega');
        $this->assertSame(0, Pedido::count());
    }

    public function test_pedido_se_convierte_en_venta_una_sola_vez(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, null, 'Listo');
        $item = $pedido->items->first();

        $this->post("/ventas/pedido/{$pedido->id}", ['cantidades' => [$item->id => 3]])
            ->assertSessionHas('error', 'Las cantidades de un pedido Listo no se pueden editar.');
        $this->assertSame(0, Venta::count());
        $this->assertSame(4, $item->fresh()->cantidad);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $venta = Venta::with('detalles')->firstOrFail();
        $this->assertEquals(40.0, $venta->total);
        $this->assertSame(6, $p->fresh()->stock);
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $this->assertEquals(40.0, $pedido->fresh()->total_pedido);
        $this->assertSame($venta->id, $pedido->fresh()->venta_id);
        $this->get('/pedidos')->assertSee('✓ Comprobante emitido');

        // Intentar venderlo otra vez no duplica la venta ni el descuento de stock.
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');
        $this->assertSame(1, Venta::count());
        $this->assertSame(6, $p->fresh()->stock);
    }

    public function test_pedido_sin_stock_suficiente_no_se_vende_y_no_modifica_nada(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 5, null, 'Listo');
        $p->update(['stock' => 2]);

        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');
        $this->assertSame(0, Venta::count());
        $this->assertSame(2, $p->fresh()->stock);
        $this->assertSame('Listo', $pedido->fresh()->estado);
    }

    public function test_solo_se_venden_pedidos_listos(): void
    {
        $p = $this->producto(['stock' => 1]);
        $pedido = $this->crearPedido($this->cliente(), $p, 2);

        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');
        $this->assertSame(0, Venta::count());
        $this->get('/ventas?modo_venta=pedido')
            ->assertViewHas('pedidos', fn ($l) => $l->contains('id', $pedido->id))
            ->assertDontSee(route('ventas.index', [
                'modal_venta' => 'pedido',
                'editar_pedido_id' => $pedido->id,
            ]));

        $p->update(['stock' => 2]);
        $this->entregarComoAdmin($pedido);
        $this->get('/ventas?modo_venta=pedido')->assertViewHas('pedidos', fn ($l) => $l->count() === 1);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, Venta::count());
    }

    public function test_no_se_pueden_quitar_items_de_un_pedido_listo(): void
    {
        $p = $this->producto(['stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 2, null, 'Pendiente');

        $this->post("/ventas/pedido/{$pedido->id}", ['eliminar' => [$pedido->items->first()->id]])->assertSessionHas('error');
        $this->assertCount(1, $pedido->fresh()->items); // la transacción se revirtió
    }

    public function test_solo_el_vendedor_cambia_el_estado_del_pedido(): void
    {
        $pedido = $this->crearPedido($this->cliente(), $this->producto(), 1);
        $this->entregarComoAdmin($pedido);
        $this->assertSame('Listo', $pedido->fresh()->estado);

        // El Administrador solo consulta los pedidos.
        $this->actingAs($this->admin);
        $this->patch("/pedidos/{$pedido->id}/cancelar")->assertForbidden();
        $this->assertSame('Listo', $pedido->fresh()->estado);
    }

    public function test_pedido_entregado_o_cancelado_no_se_reabre(): void
    {
        $p = $this->producto(['stock' => 10]);
        $entregado = $this->crearPedido($this->cliente(), $p, 2, null, 'Listo');
        $this->post("/ventas/pedido/{$entregado->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();

        // Reabrirlo permitiría venderlo y descontar stock otra vez.
        $this->entregarComoAdmin($entregado)->assertSessionHas('error');
        $this->assertSame('Entregado', $entregado->fresh()->estado);
        $this->post("/ventas/pedido/{$entregado->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');
        $this->assertSame(1, Venta::count());
        $this->assertSame(8, $p->fresh()->stock);

        $cancelado = $this->crearPedido(Cliente::first(), $p, 1);
        $this->patch("/pedidos/{$cancelado->id}/cancelar")->assertSessionHas('ok');
        $this->entregarComoAdmin($cancelado)->assertSessionHas('error');
        $this->assertSame('Cancelado', $cancelado->fresh()->estado);
    }

    public function test_pedido_entregado_tarde_muestra_el_retraso(): void
    {
        $p = $this->producto(['stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 1, null, 'Listo');
        $pedido->update(['fecha_entrega' => today()->subDays(3)]);

        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(3, $pedido->fresh()->dias_retraso);
        $this->get('/pedidos')->assertSee('con retraso (3 días)');

        $aTiempo = $this->crearPedido(Cliente::first(), $p, 1, null, 'Listo');
        $aTiempo->update(['fecha_entrega' => today()->addDay()]);
        $this->post("/ventas/pedido/{$aTiempo->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $aTiempo->fresh()->dias_retraso);
        $this->assertNotNull($aTiempo->fresh()->entregado_at);
    }

    // ---------- Reportes ----------
    public function test_reportes_no_duplican_importes_en_ventas_con_varias_lineas(): void
    {
        $c = $this->cliente();
        $a = $this->producto(['codigo' => 'A', 'precio' => 10, 'stock' => 100, 'categoria' => 'Emblema Aventureros', 'color' => 'Rojo']);
        $b = $this->producto(['codigo' => 'B', 'precio' => 5, 'stock' => 100, 'categoria' => 'Esp. Aventureros', 'color' => 'Azul']);

        foreach ([[$a, 3, $b, 2], [$a, 1, $b, 1]] as [$p1, $q1, $p2, $q2]) {
            $this->post('/ventas', ['cliente_id' => $c->id, 'productos' => [['producto_id' => $p1->id, 'cantidad' => $q1], ['producto_id' => $p2->id, 'cantidad' => $q2]]]);
        }
        $this->assertSame(2, Venta::count()); // totales: 40 y 15 = 55

        $this->actingAs($this->admin);
        $r = $this->get('/reportes')->assertOk()
            ->assertSee('Reporte de ventas')
            ->assertDontSee('Ventas por producto')
            ->assertDontSee('Top clientes')
            ->assertDontSee('name="periodo"', false)
            ->assertSee('class="card card-flush report-print-table"', false);
        $d = $r->viewData('ingresos');
        $this->assertEquals(55.0, $d);
        $this->assertSame(2, $r->viewData('numVentas'));
        $cantidades = $r->viewData('detalle')->groupBy('producto_id')
            ->map(fn ($lineas) => $lineas->sum('cantidad'))->sortDesc()->values()->all();
        $this->assertSame([4, 3], $cantidades); // A=3+1, B=2+1

        // Filtros por color / producto.
        $r = $this->get('/reportes?color=Azul')->assertOk();
        $this->assertSame(3, $r->viewData('detalle')->sum('cantidad'));
        $this->assertSame(['Azul'], $r->viewData('detalle')->pluck('producto.color')->unique()->all());
        $r = $this->get('/reportes?producto=' . $a->id)->assertOk();
        $this->assertSame(4, $r->viewData('detalle')->sum('cantidad'));
        $this->assertSame([$a->id], $r->viewData('detalle')->pluck('producto_id')->unique()->values()->all());
        $this->assertSame(4, $r->viewData('detalle')->sum('cantidad'));

        // Fuera de rango: sin ventas.
        $r = $this->get('/reportes?desde=2000-01-01&hasta=2000-12-31')->assertOk();
        $this->assertSame(0, $r->viewData('numVentas'));
        // Rango invertido: se corrige en vez de dejar el reporte vacío.
        $r = $this->get('/reportes?desde=2099-12-31&hasta=2000-01-01')->assertOk();
        $this->assertSame(2, $r->viewData('numVentas'));
        // Fechas inválidas se ignoran sin error.
        $this->get('/reportes?desde=basura&hasta=2026-99-99')->assertOk();
    }

    public function test_reporte_de_pedidos(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 50]);
        $c = $this->cliente();
        $this->crearPedido($c, $p, 4, 20);           // total 40, saldo 20
        $cancelado = $this->crearPedido($c, $p, 2);
        $this->patch("/pedidos/{$cancelado->id}/cancelar");

        $this->actingAs($this->admin);
        $r = $this->get('/reportes?tipo=pedidos&desde=2026-01-01&hasta=2026-01-31')->assertOk()
            ->assertSee('Detalle de pedidos')
            ->assertSee('<header class="report-print-head"', false)
            ->assertSee('Reporte de pedidos')
            ->assertSee('Bordados T&amp;O', false)
            ->assertDontSee('Pedidos por estado')
            ->assertSee(fechaCorta('2026-01-01'))
            ->assertSee(fechaCorta('2026-01-31'))
            ->assertSee('class="card card-flush report-print-table"', false)
            ->assertSee('Totales del reporte');
        $this->assertCount(2, $r->viewData('pedidos'));
        $this->assertEquals([40.0, 20.0, 20.0], [$r->viewData('totalPedidos'), $r->viewData('adelantos'), $r->viewData('saldoPendiente')]);

        $excel = $this->get('/reportes?tipo=pedidos&desde=2026-01-01&hasta=2026-01-31&export=excel')->assertOk();
        $this->assertStringContainsString('Reporte mensual mes de enero', $excel->getContent());
        $this->assertStringContainsString('Bordados T&amp;O', $excel->getContent());
        $this->assertStringContainsString('Pedido', $excel->getContent());
        $this->assertStringContainsString('<v>40</v>', $excel->getContent());
        $pdf = $this->get('/reportes?tipo=pedidos&desde=2026-01-01&hasta=2026-01-31&export=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        $this->assertStringContainsString('Reporte mensual mes de enero', $pdf->getContent());
        $this->assertStringContainsString('Bordados T&O', $pdf->getContent());
        $this->assertStringContainsString('0.09 0.42 0.30 RG', $pdf->getContent());

        $r = $this->get('/reportes?tipo=pedidos&desde=2025-01-01&hasta=2025-12-31')->assertOk();
        $this->assertCount(0, $r->viewData('pedidos'));
    }

    public function test_titulo_dinamico_de_reportes_segun_el_rango(): void
    {
        $this->actingAs($this->admin);
        $this->get('/reportes')->assertViewHas('tituloReporte', 'Reporte General')
            ->assertSee('Reporte de ventas')
            ->assertSee('Todos los registros');
        $this->get('/reportes?desde=2026-01-01&hasta=2026-12-31')
            ->assertViewHas('tituloReporte', 'Reporte Anual 2026');
        $this->get('/reportes?desde=2026-11-01&hasta=2026-11-30')
            ->assertViewHas('tituloReporte', 'Reporte mensual mes de noviembre');
        $this->get('/reportes?desde=2026-11-01&hasta=2026-11-07')
            ->assertViewHas('tituloReporte', 'Reporte semanal: semana 1 de noviembre 2026 (01/11/2026 al 07/11/2026)');
    }

    public function test_exportaciones_de_ventas_respetan_filtros_y_conservan_titulo_y_totales(): void
    {
        $cliente = $this->cliente();
        $incluido = $this->producto([
            'codigo' => 'EXPA', 'nombre' => 'Producto exportado', 'categoria' => 'Esp. Aventureros',
            'color' => 'Rojo', 'precio' => 10, 'stock' => 10,
        ]);
        $excluido = $this->producto([
            'codigo' => 'EXPB', 'nombre' => 'Producto no filtrado', 'categoria' => 'Emblema Aventureros',
            'color' => 'Azul', 'precio' => 5, 'stock' => 10,
        ]);
        $this->post('/ventas', ['cliente_id' => $cliente->id, 'productos' => [['producto_id' => $incluido->id, 'cantidad' => 2], ['producto_id' => $excluido->id, 'cantidad' => 1]]]);

        $query = http_build_query([
            'desde' => today()->toDateString(),
            'hasta' => today()->toDateString(),
            'categoria' => 'Esp. Aventureros',
            'color' => 'Rojo',
        ]);
        $this->actingAs($this->admin);
        $preview = $this->get('/reportes?' . $query)->assertOk()
            ->assertSee('Exportar a PDF')
            ->assertSee('Exportar a Excel')
            ->assertSee('Producto exportado');
        $this->assertSame(2, $preview->viewData('detalle')->sum('cantidad'));
        $this->assertSame([$incluido->id], $preview->viewData('detalle')->pluck('producto_id')->unique()->values()->all());
        parse_str(parse_url($preview->viewData('excelLink'), PHP_URL_QUERY), $parametrosExportacion);
        $this->assertSame('Esp. Aventureros', $parametrosExportacion['categoria']);
        $this->assertSame('Rojo', $parametrosExportacion['color']);
        $this->assertSame('excel', $parametrosExportacion['export']);

        $excel = $this->get('/reportes?' . $query . '&export=excel')->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $excel->headers->get('Content-Type'));
        $this->assertStringContainsString('Reporte semanal', $excel->getContent());
        $this->assertStringContainsString('Producto exportado', $excel->getContent());
        $this->assertStringNotContainsString('Producto no filtrado', $excel->getContent());
        $this->assertStringContainsString('<v>20</v>', $excel->getContent());

        $pdf = $this->get('/reportes?' . $query . '&export=pdf')->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        $this->assertStringContainsString('Reporte semanal', $pdf->getContent());
        $this->assertStringContainsString('Bordados T&O', $pdf->getContent());
    }

    // ---------- Usuarios ----------
    public function test_usuarios_alta_cifrada_y_activacion(): void
    {
        $this->actingAs($this->admin);
        $this->post('/usuarios', ['nombre' => 'Nuevo Prueba', 'usuario' => 'nuevo', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Vendedor'])
            ->assertSessionHasNoErrors();
        $u = Usuario::where('usuario', 'nuevo')->first();
        $this->assertNotSame('clave-larga-1', $u->getAuthPassword());
        $this->assertTrue(\Hash::check('clave-larga-1', $u->getAuthPassword()));

        $this->post('/usuarios', ['nombre' => 'Dup Prueba', 'usuario' => 'nuevo', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Vendedor'])->assertSessionHasErrors('usuario');
        $this->post('/usuarios', ['nombre' => 'Corta Prueba', 'usuario' => 'corta', 'password' => '123', 'password_confirmation' => '123', 'rol' => 'Vendedor'])->assertSessionHasErrors('password');
        $this->post('/usuarios', ['nombre' => 'Rol Prueba', 'usuario' => 'rolx', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Dios'])->assertSessionHasErrors('rol');
        // El rol Almacenero está retirado: no se puede asignar.
        $this->post('/usuarios', ['nombre' => 'Almacén Prueba', 'usuario' => 'almacen', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Almacenero'])
            ->assertSessionHasErrors('rol');
        $this->assertNull(Usuario::where('usuario', 'almacen')->first());
        $this->post('/usuarios', ['nombre' => 'Esp Prueba', 'usuario' => 'con espacio', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Vendedor'])->assertSessionHasErrors('usuario');
        $this->post('/usuarios', ['nombre' => 'May Prueba', 'usuario' => 'NUEVO', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Vendedor'])->assertSessionHasErrors('usuario'); // se guarda en minúsculas

        $this->patch("/usuarios/{$u->id}/estado");
        $this->assertSame('Inactivo', $u->fresh()->estado);
        $this->patch("/usuarios/{$this->admin->id}/estado")->assertSessionHas('error'); // no se puede desactivar a sí mismo
        $this->assertSame('Activo', $this->admin->fresh()->estado);

        $this->patch("/usuarios/{$u->id}/rol")->assertSessionHas('error'); // sin correo no puede ser administrador
        $u->update(['correo_recuperacion' => 'nuevo@example.com']);
        $this->patch("/usuarios/{$u->id}/rol")->assertSessionHas('ok');
        $this->assertSame('Administrador', $u->fresh()->rol);
        $this->patch("/usuarios/{$u->id}/rol");
        $this->assertSame('Vendedor', $u->fresh()->rol);
        $this->patch("/usuarios/{$u->id}/rol", ['rol' => 'Almacenero'])->assertSessionHasErrors('rol');
        $this->patch("/usuarios/{$u->id}/rol", ['rol' => 'Dios'])->assertSessionHasErrors('rol');
        $this->assertSame('Vendedor', $u->fresh()->rol);
        $this->patch("/usuarios/{$this->admin->id}/rol")->assertSessionHas('error'); // no se puede cambiar su propio rol
        $this->assertSame('Administrador', $this->admin->fresh()->rol);
    }

    // ---------- Búsqueda ----------
    public function test_busqueda_global(): void
    {
        $c = $this->cliente(['nombre' => 'Zulema Quispe']);
        $p = $this->producto(['nombre' => 'Zapato bordado', 'codigo' => 'ZZ1']);
        $v = Venta::create(['cliente_id' => $c->id, 'usuario_id' => $this->admin->id, 'fecha' => today(), 'total' => 5]);

        $this->get('/buscar?q=Zulema')->assertSee('Zulema Quispe')->assertDontSee('Zapato bordado');
        $this->get('/buscar?q=ZZ1')->assertSee('Zapato bordado');
        $this->get('/buscar?q=' . $v->id)->assertOk();
        $this->get('/buscar?q=%25')->assertOk(); // comodín: no rompe
        $this->get('/buscar?q=' . urlencode("'; DROP TABLE clientes;--"))->assertOk();
        $this->assertSame(1, Cliente::count());
    }

    public function test_html_se_escapa_en_las_vistas(): void
    {
        $this->cliente(['nombre' => '<script>alert(1)</script>', 'documento' => '9']);
        $this->get('/clientes')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    // ---------- Críticos de la auditoría ----------
    public function test_factura_de_pedido_muestra_adelanto_y_saldo_a_cobrar(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, 25, 'Listo'); // total 40, adelanto 25
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $venta = Venta::firstOrFail();

        $this->get(route('facturas.show', $venta))->assertOk()
            ->assertSee('Adelanto recibido (pedido Nº ' . $pedido->id . ')')
            ->assertSee('Saldo cobrado')
            ->assertSee('Bs 15.00');
        $this->assertStringContainsString('Saldo cobrado: Bs 15.00', $this->get(route('facturas.pdf', $venta))->getContent());
    }

    public function test_descuento_no_puede_dejar_el_total_bajo_el_adelanto_del_pedido(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, 25, 'Listo'); // total 40, adelanto 25

        $this->post("/ventas/pedido/{$pedido->id}", ['descuento' => 20])->assertSessionHas('error');
        $this->assertSame(0, Venta::count());
        $this->assertSame('Listo', $pedido->fresh()->estado);
        $this->assertSame(10, $p->fresh()->stock);

        $this->post("/ventas/pedido/{$pedido->id}", ['descuento' => 15])->assertSessionHasNoErrors();
        $this->assertEquals(25.0, Venta::firstOrFail()->total);
    }

    public function test_anular_venta_de_pedido_devuelve_stock_reabre_pedido_y_sale_de_reportes(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, null, 'Listo');
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $venta = Venta::firstOrFail();
        $this->assertSame(6, $p->fresh()->stock);

        $this->anularConAprobacion($venta);

        $venta->refresh();
        $this->assertTrue($venta->anulada);
        $this->assertSame($this->admin->id, (int) $venta->anulada_por);
        $this->assertSame($this->vendedor->id, (int) $venta->anulacion_solicitada_por);
        $this->assertSame(10, $p->fresh()->stock);
        $pedido->refresh();
        $this->assertSame('Listo', $pedido->estado);
        $this->assertNull($pedido->venta_id);
        $this->assertNull($pedido->entregado_at);
        $this->get('/ventas')->assertSee('Anulada');
        $this->actingAs($this->admin);
        $this->get('/reportes')->assertOk()->assertSee('Ingresos del rango')->assertDontSee('Bs 40.00');
        $this->actingAs($this->vendedor);

        // No se anula dos veces (no devuelve el stock otra vez) y el pedido puede volver a facturarse.
        $this->post(route('ventas.anulacion.solicitar', $venta), ['motivo' => 'otra vez'])->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('ventas.anular', $venta))->assertSessionHas('error');
        $this->actingAs($this->vendedor);
        $this->assertSame(10, $p->fresh()->stock);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(6, $p->fresh()->stock);
        $this->assertSame('Entregado', $pedido->fresh()->estado);
    }

    public function test_anular_venta_directa_devuelve_el_stock_de_todas_sus_lineas(): void
    {
        $a = $this->producto(['precio' => 10, 'stock' => 5]);
        $b = $this->producto(['precio' => 4, 'stock' => 5]);
        $this->post('/ventas', [
            'cliente_id' => $this->cliente()->id,
            'productos' => [['producto_id' => $a->id, 'cantidad' => 2], ['producto_id' => $b->id, 'cantidad' => 3]],
        ])->assertSessionHasNoErrors();
        $venta = Venta::firstOrFail();

        $this->anularConAprobacion($venta);
        $this->assertSame(5, $a->fresh()->stock);
        $this->assertSame(5, $b->fresh()->stock);
    }

    public function test_el_vendedor_solo_solicita_la_anulacion_y_el_administrador_la_aprueba_o_rechaza(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $this->post('/ventas', [
            'cliente_id' => $this->cliente()->id,
            'productos' => [['producto_id' => $p->id, 'cantidad' => 1]],
        ]);
        $venta = Venta::firstOrFail();

        // El vendedor no puede anular directamente.
        $this->post(route('ventas.anular', $venta))->assertForbidden();
        $this->post(route('ventas.anulacion.rechazar', $venta))->assertForbidden();
        // Y el administrador no puede anular sin una solicitud ni solicitarla él mismo.
        $this->actingAs($this->admin);
        $this->post(route('ventas.anular', $venta))->assertSessionHas('error');
        $this->post(route('ventas.anulacion.solicitar', $venta), ['motivo' => 'x'])->assertForbidden();
        $this->assertFalse($venta->fresh()->anulada);

        // El motivo ya no está en la fila: el botón abre el modal con la ruta de esta venta.
        $this->get('/ventas')->assertDontSee('id="anulacion-modal"', false); // el administrador no solicita
        $this->actingAs($this->vendedor);
        $this->get('/ventas')->assertOk()
            ->assertSee('data-abrir-dialogo="anulacion-modal"', false)
            ->assertSee('data-accion="' . route('ventas.anulacion.solicitar', $venta) . '"', false)
            ->assertSee('id="anulacion-modal"', false)
            ->assertSee('Confirmar anulación')
            ->assertDontSee('placeholder="Motivo de la anulación"', false);

        // Solicitud con motivo obligatorio.
        $this->post(route('ventas.anulacion.solicitar', $venta), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post(route('ventas.anulacion.solicitar', $venta), ['motivo' => 'Cliente devolvió el parche'])->assertSessionHas('ok');
        $this->post(route('ventas.anulacion.solicitar', $venta), ['motivo' => 'de nuevo'])->assertSessionHas('error');
        $this->assertTrue($venta->fresh()->anulacion_pendiente);
        $this->assertSame(4, $p->fresh()->stock); // pedirla no toca el stock
        $this->get('/ventas')->assertSee('Anulación solicitada')->assertDontSee('>Aprobar<', false);

        // El administrador ve la solicitud y el aviso, y la rechaza: la venta sigue vigente.
        $this->actingAs($this->admin);
        $this->get('/ventas')->assertSee('Motivo: Cliente devolvió el parche')->assertSee('Aprobar')->assertSee('rail-dot', false);
        $this->post(route('ventas.anulacion.rechazar', $venta))->assertSessionHas('ok');
        $venta->refresh();
        $this->assertFalse($venta->anulada);
        $this->assertFalse($venta->anulacion_pendiente);
        $this->assertSame(4, $p->fresh()->stock);
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'anulacion_rechazada']);

        // Nueva solicitud y aprobación: se anula y vuelve el stock.
        $this->anularConAprobacion($venta);
        $this->assertTrue($venta->fresh()->anulada);
        $this->assertSame(5, $p->fresh()->stock);
    }

    /** El vendedor solicita la anulación y el administrador la aprueba; vuelve a dejar activo al vendedor. */
    private function anularConAprobacion(Venta $venta): void
    {
        $this->actingAs($this->vendedor)
            ->post(route('ventas.anulacion.solicitar', $venta), ['motivo' => 'Error al registrar'])->assertSessionHas('ok');
        $this->actingAs($this->admin)->post(route('ventas.anular', $venta))->assertSessionHas('ok');
        $this->actingAs($this->vendedor);
    }

    public function test_no_se_desactiva_un_producto_que_esta_en_pedidos_abiertos(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 2, null, 'Listo');

        $this->actingAs($this->admin);
        $this->delete(route('productos.destroy', $p))->assertSessionHas('error');
        $this->assertTrue($p->fresh()->activo);

        $this->actingAs($this->vendedor);
        $this->patch(route('pedidos.cancelar', $pedido));
        $this->actingAs($this->admin);
        $this->delete(route('productos.destroy', $p))->assertSessionHas('ok');
        $this->assertFalse($p->fresh()->activo);
    }

    // ---------- Medios de la auditoría ----------
    private function pedidoPersonalizado(array $extra = []): Pedido
    {
        $this->postPersonalizado($extra + [
            'color_fondo' => 'Blanco',
            'cliente_id' => $this->cliente()->id,
            'producto_base_id' => 'ninguna',
            'guardar_en_catalogo' => '0',
            'nombre_producto' => 'Parche Interno',
            'color' => 'Azul',
            'descripcion' => 'Diseño propio',
            'cantidad' => 1,
            'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 3.5,
        ])->assertSessionHasNoErrors();

        return Pedido::with('items.producto')->latest('id')->firstOrFail();
    }

    public function test_un_personalizado_de_un_pedido_definido_anterior_aun_admite_ingreso(): void
    {
        // Datos anteriores a la regla: un personalizado quedó dentro de un pedido de producto definido y necesita stock.
        $p = $this->producto(['precio' => 10, 'stock' => 0]);
        $this->crearPedido($this->cliente(), $p, 2);
        $p->update(['es_personalizado' => true]);

        $this->actingAs($this->admin);
        $this->post("/inventario/{$p->id}/ingresos", ['cantidad' => 2])->assertSessionHasNoErrors();
        $this->assertSame(2, $p->fresh()->stock);
    }

    public function test_cancelar_un_personalizado_retira_su_producto_sin_uso(): void
    {
        $pedido = $this->pedidoPersonalizado(['catalogo' => '1']);
        $producto = $pedido->items->firstOrFail()->producto;
        $this->assertTrue($producto->activo);

        $this->patch("/pedidos/{$pedido->id}/cancelar")->assertSessionHas('ok');
        $this->assertFalse($producto->fresh()->activo);
    }

    public function test_cancelar_un_personalizado_conserva_el_producto_si_otro_pedido_lo_usa(): void
    {
        $primero = $this->pedidoPersonalizado(['catalogo' => '1']);
        $segundo = $this->pedidoPersonalizado(['catalogo' => '1']); // mismo nombre/color/precio: reutiliza
        $this->assertSame($primero->items->first()->producto_id, $segundo->items->first()->producto_id);

        $this->patch("/pedidos/{$primero->id}/cancelar");
        $this->assertTrue($primero->items->first()->producto->fresh()->activo);
    }

    public function test_personalizado_sin_base_generica_queda_como_ninguna(): void
    {
        // La base genérica está oculta en el formulario: vacía o ausente se guarda como "Ninguna".
        $this->get('/pedidos?registrar=personalizado')->assertOk()
            ->assertSee('name="producto_base_id" data-producto-base', false);
        $base = ['cliente_id' => $this->cliente()->id, 'color_fondo' => 'Blanco',
            'nombre_producto' => 'Xa', 'color' => 'Azul', 'descripcion' => 'd', 'cantidad' => 1, 'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDay()->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 3.5];
        $this->postPersonalizado($base + ['producto_base_id' => ''])->assertSessionHasNoErrors();
        $this->postPersonalizado($base)->assertSessionHasNoErrors();
        $this->assertSame(2, Pedido::whereNull('producto_base_id')->count());
        $this->postPersonalizado($base + ['producto_base_id' => 'abc'])->assertSessionHasErrors('producto_base_id');
    }

    public function test_personalizado_guarda_y_muestra_el_color_de_fondo(): void
    {
        $form = $this->get('/pedidos?registrar=personalizado')->assertOk()
            ->assertSee('Color de borde (obligatorio)')->assertSee('Color de fondo (opcional)')->assertSee('Color principal (opcional)')
            ->assertSee('placeholder="#RRGGBB"', false)->assertSee('data-hex="#FB8C00"', false)->assertSee('Naranja')
            ->assertSee('type="color"', false)->assertDontSee('Especificar color');
        $html = $form->getContent();
        $this->assertLessThan(strpos($html, 'Color de fondo (opcional)'), strpos($html, 'Color de borde (obligatorio)'));
        $this->assertLessThan(strpos($html, 'Color principal (opcional)'), strpos($html, 'Color de fondo (opcional)'));
        $this->assertMatchesRegularExpression('/name="productos\[0\]\[color_borde\]"\s+required/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="productos\[0\]\[color_fondo\]"\s+required/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="productos\[0\]\[color\]"\s+required/', $html);
        foreach (['Blanco', 'Negro', 'Rojo', 'Naranja', 'Azul Marino', 'Celeste', 'Verde', 'Dorado', 'Otro'] as $opcion) {
            $form->assertSee('<option value="' . $opcion . '"', false);
        }

        $base = ['cliente_id' => $this->cliente()->id, 'nombre_producto' => 'Parche fondo', 'color' => 'Azul',
            'descripcion' => 'd', 'cantidad' => 1, 'tamano' => 'Pequeño',
            'fecha_entrega' => today()->addDay()->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 3.5];
        $this->postPersonalizado($base)->assertSessionHasNoErrors();
        $this->postPersonalizado($base + ['color_fondo' => 'Fucsia'])->assertSessionHasErrors('productos.0.color_fondo');
        $this->postPersonalizado($base + ['color_fondo' => 'Otro'])->assertSessionHasErrors('productos.0.color_fondo_otro');
        $this->postPersonalizado($base + ['color_fondo' => 'Otro', 'color_fondo_otro' => '   '])->assertSessionHasErrors('productos.0.color_fondo_otro');
        $this->assertSame(1, Pedido::count());

        $this->postPersonalizado($base + ['color_fondo' => 'Azul Marino'])->assertSessionHasNoErrors();
        $this->postPersonalizado($base + ['color_fondo' => 'Otro', 'color_fondo_otro' => ' #fb8c00 '])->assertSessionHasNoErrors();
        // Con un color de la lista, un código que llegue de sobra se ignora.
        $this->postPersonalizado($base + ['color_fondo' => 'Blanco', 'color_fondo_otro' => 'basura'])->assertSessionHasNoErrors();
        $sinPrincipal = $base;
        unset($sinPrincipal['color']);
        $this->postPersonalizado($sinPrincipal)->assertSessionHasNoErrors();
        $this->assertSame([null, 'Azul Marino', '#FB8C00', 'Blanco', null], Pedido::orderBy('id')->pluck('color_fondo')->all());
        $sinPrincipalItem = Pedido::orderByDesc('id')->first()->items()->sole();
        $this->assertNull($sinPrincipalItem->color);
        $this->assertSame('Otro', $sinPrincipalItem->producto->color);

        $this->get('/pedidos')->assertSeeText('Fondo: Azul Marino')->assertSeeText('Fondo: #FB8C00');
        $this->actingAs($this->admin);
        $this->get('/reportes?tipo=pedidos')->assertSeeText('Fondo: #FB8C00');
    }

    public function test_pedido_definido_rechaza_un_producto_desactivado_despues_de_agregarlo_al_carrito(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $this->linea($p->id, 1);
        $p->update(['activo' => false]);

        $this->registrarPedido([
            'cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDay()->toDateString(),
            'estado' => 'Pendiente', 'adelanto' => 5,
        ])->assertSessionHas('error');
        $this->assertSame(0, Pedido::count());
    }

    public function test_pedido_listo_sin_recoger_figura_atrasado_y_por_vencer(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $pedido = $this->crearPedido($this->cliente(), $p, 1, null, 'Listo');
        $this->assertFalse($pedido->fresh()->atrasado);

        $pedido->update(['fecha_entrega' => today()->subDays(2)]);
        $this->assertTrue($pedido->fresh()->atrasado);
        $this->get('/')->assertOk()->assertSee('1 pedido vence esta semana');
    }

    public function test_ajustar_stock_no_baja_de_lo_prometido_a_pedidos_listo_y_deja_bitacora(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $this->crearPedido($this->cliente(), $p, 4, null, 'Listo');

        $this->actingAs($this->admin);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 3, 'precio' => 10])->assertSessionHasErrors('stock');
        $this->assertSame(10, $p->fresh()->stock);

        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 6, 'precio' => 10])->assertSessionHasNoErrors();
        $this->assertSame(6, $p->fresh()->stock);
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'ajuste_stock']);
    }

    public function test_reporte_de_pedidos_no_cuenta_saldo_de_entregados_ni_cancelados_y_filtra_por_producto(): void
    {
        $a = $this->producto(['precio' => 10, 'stock' => 10, 'color' => 'Rojo']);
        $b = $this->producto(['precio' => 10, 'stock' => 10, 'color' => 'Azul']);
        $entregado = $this->crearPedido($this->cliente(), $a, 4, 20, 'Listo'); // total 40, adelanto 20
        $this->post("/ventas/pedido/{$entregado->id}", ['saldo_cobrado' => 1]);
        $cancelado = $this->crearPedido($this->cliente(['documento' => '77777']), $a, 2, 10);
        $this->patch("/pedidos/{$cancelado->id}/cancelar");
        $abierto = $this->crearPedido($this->cliente(['documento' => '88888']), $b, 2, 10); // total 20, saldo 10

        $this->actingAs($this->admin);
        $r = $this->get('/reportes?tipo=pedidos');
        $r->assertOk();
        $this->assertEquals(60.0, $r->viewData('totalPedidos'));   // 40 + 20, sin el cancelado
        $this->assertEquals(10.0, $r->viewData('saldoPendiente')); // solo el abierto

        $this->assertStringContainsString('TOTAL (sin cancelados)', $this->get('/reportes?tipo=pedidos&export=excel')->getContent());

        $filtrado = $this->get('/reportes?tipo=pedidos&color=Azul');
        $this->assertSame([$abierto->id], $filtrado->viewData('pedidos')->pluck('id')->all());
    }

    public function test_reporte_de_ventas_muestra_ingreso_neto_y_descuentos(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $this->post('/ventas', [
            'cliente_id' => $this->cliente()->id, 'descuento' => 5,
            'productos' => [['producto_id' => $p->id, 'cantidad' => 3]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin);
        $r = $this->get('/reportes');
        $this->assertEquals(25.0, $r->viewData('ingresos'));
        $this->assertEquals(5.0, $r->viewData('descuentos'));
        $r->assertSee('Ya descontados')->assertSee('antes de descuentos');

        $conFiltro = $this->get('/reportes?producto=' . $p->id);
        $this->assertNull($conFiltro->viewData('descuentos'));
        $this->assertEquals(30.0, $conFiltro->viewData('ingresos'));
    }

    public function test_reporte_de_ventas_filtra_por_vendedor(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $vender = fn (int $cant) => $this->post('/ventas', [
            'cliente_id' => $this->cliente()->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => $cant]],
        ])->assertSessionHasNoErrors();
        $vender(1);
        $otro = $this->vendedor(['nombre' => 'Otra Vendedora', 'usuario' => 'otra.vendedora']);
        $this->actingAs($otro);
        $vender(3);

        $this->actingAs($this->admin);
        $todos = $this->get('/reportes')->assertSee('Todos los vendedores')->assertSee('Otra Vendedora (otra.vendedora)');
        $this->assertEquals(40.0, $todos->viewData('ingresos'));
        $filtrado = $this->get('/reportes?vendedor=' . $otro->id);
        $this->assertEquals(30.0, $filtrado->viewData('ingresos'));
        $this->assertSame(1, $filtrado->viewData('numVentas'));
        $this->get('/reportes?vendedor=' . $otro->id . '&export=excel')->assertOk();

        // Los pedidos no guardan vendedor: el filtro no se ofrece ni se aplica.
        $this->get('/reportes?tipo=pedidos&vendedor=' . $otro->id)->assertOk()
            ->assertViewHas('vendedorId', 0)->assertDontSee('Todos los vendedores');
    }

    public function test_reportes_agrupados_por_producto_categoria_y_vendedor(): void
    {
        $a = $this->producto(['codigo' => 'AGA', 'nombre' => 'Parche A', 'categoria' => 'Esp. Aventureros', 'precio' => 10, 'stock' => 50]);
        $b = $this->producto(['codigo' => 'AGB', 'nombre' => 'Parche B', 'categoria' => 'Emblema Aventureros', 'precio' => 5, 'stock' => 50]);
        $vender = fn (array $lineas) => $this->post('/ventas', [
            'cliente_id' => $this->cliente()->id,
            'productos' => array_map(fn ($l) => ['producto_id' => $l[0]->id, 'cantidad' => $l[1]], $lineas),
        ])->assertSessionHasNoErrors();
        $vender([[$a, 3], [$b, 2]]); // vendedor de prueba: 30 + 10
        $otra = $this->vendedor(['nombre' => 'Otra Vendedora', 'usuario' => 'otra.vendedora']);
        $this->actingAs($otra);
        $vender([[$a, 1]]); // 10

        $this->actingAs($this->admin);
        $this->get('/reportes')->assertSee('<div class="report-agrupados" hidden>', false) // tarjetas ocultas a pedido
            ->assertSee('Por producto')
            ->assertSee('Por categoría')->assertSee('Por vendedor')->assertSee('Agrupar por');

        $p = $this->get('/reportes?agrupar=producto')->assertOk()->assertSee('Ventas por producto');
        $this->assertSame([
            ['Parche A', 'Esp. Aventureros', 4, 2, 40.0, '80,0 %'],
            ['Parche B', 'Emblema Aventureros', 2, 1, 10.0, '20,0 %'],
        ], $p->viewData('agrupado')['filas']);
        $this->assertSame(['TOTAL', '', 6, 2, 50.0, '100,0 %'], $p->viewData('agrupado')['totales']);
        $this->assertStringStartsWith('Ventas por producto — ', $p->viewData('tituloReporte'));

        $c = $this->get('/reportes?agrupar=categoria')->viewData('agrupado');
        $this->assertSame(['Esp. Aventureros', 1, 4, 2, 40.0, '80,0 %'], $c['filas'][0]);

        $v = $this->get('/reportes?agrupar=vendedor')->viewData('agrupado');
        $this->assertSame(['Vendedor Prueba (vend)', 1, 5, 40.0, 40.0, '80,0 %'], $v['filas'][0]);
        $this->assertSame(['Otra Vendedora (otra.vendedora)', 1, 1, 10.0, 10.0, '20,0 %'], $v['filas'][1]);

        // Se combina con los demás filtros y con las tarjetas de periodo; exporta PDF y Excel con gráficos.
        $filtrada = $this->get('/reportes?agrupar=vendedor&producto=' . $b->id)->viewData('agrupado');
        $this->assertCount(1, $filtrada['filas']);
        $this->get('/reportes?agrupar=producto&rango=mes')->assertOk()->assertViewHas('desde', today()->startOfMonth()->toDateString());
        $pdf = $this->get('/reportes?agrupar=categoria&export=pdf')->assertOk();
        $this->assertStringContainsString('reporte_ventas_por_categoria_', $pdf->headers->get('Content-Disposition'));
        $excel = $this->get('/reportes?agrupar=vendedor&rango=anio&export=excel')->assertOk()->getContent();
        $this->assertStringContainsString('Ventas por vendedor', $excel);
        $this->assertStringContainsString('Ingresos por vendedor (Bs)', $excel);
        // En pedidos no aplica: se muestra el reporte normal.
        $this->get('/reportes?tipo=pedidos&agrupar=producto')->assertOk()->assertViewHas('agrupar', '');
    }

    public function test_reportes_por_semana_del_mes_mes_trimestre_y_anio(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-30 10:00'));
        $this->actingAs($this->admin);

        $r = $this->get('/reportes?tipo=pedidos')->assertOk()
            ->assertSee('Reporte semanal')->assertSee('Reporte mensual')->assertSee('Reporte trimestral')->assertSee('Reporte anual')
            ->assertSee('Semana 5 (29/11 al 30/11)')->assertSee('T4 · octubre a diciembre')
            ->assertSee('Reporte personalizado')->assertSee('Más filtros');
        // Por defecto: semana del mes de hoy (30 → semana 5), mes, trimestre y año actuales.
        $this->assertSame(['mes' => '2026-11', 'semana' => 5, 'anio' => 2026, 'trimestre' => 4], $r->viewData('seleccion'));
        $this->assertArrayHasKey('2026-11', $r->viewData('opcionesPeriodo')['meses']);
        $this->assertCount(4, \App\Http\Controllers\ReporteController::etiquetasSemanas('2026-02')); // febrero 2026: 4 semanas
        $this->assertCount(5, \App\Http\Controllers\ReporteController::etiquetasSemanas('2024-02')); // bisiesto: semana 5 = 29/02

        $casos = [
            'rango=semana&mes=2026-11&semana=2' => ['2026-11-08', '2026-11-14', 'Reporte semanal: semana 2 de noviembre 2026 (08/11/2026 al 14/11/2026)'],
            'rango=semana&mes=2026-11&semana=5' => ['2026-11-29', '2026-11-30', 'Reporte semanal: semana 5 de noviembre 2026 (29/11/2026 al 30/11/2026)'],
            'rango=semana&mes=2026-02&semana=9' => ['2026-02-22', '2026-02-28', 'Reporte semanal: semana 4 de febrero 2026 (22/02/2026 al 28/02/2026)'],
            'rango=mes&mes=2026-10' => ['2026-10-01', '2026-10-31', 'Reporte mensual mes de octubre'],
            'rango=trimestre&anio=2026&trimestre=2' => ['2026-04-01', '2026-06-30', 'Reporte trimestral T2 2026 (abril a junio)'],
            'rango=anio&anio=2025' => ['2025-01-01', '2025-12-31', 'Reporte Anual 2025'],
        ];
        foreach ($casos as $query => [$desde, $hasta, $titulo]) {
            $v = $this->get('/reportes?tipo=ventas&' . $query)->assertOk();
            $this->assertSame([$desde, $hasta, $titulo], [$v->viewData('desde'), $v->viewData('hasta'), $v->viewData('tituloReporte')], $query);
            // Los enlaces de exportación del panel quedan con el rango ya resuelto.
            $this->assertStringContainsString("desde=$desde&hasta=$hasta", $v->viewData('pdfLink'));
        }

        $pdf = $this->get('/reportes?tipo=pedidos&rango=trimestre&anio=2026&trimestre=4&export=pdf')->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $excel = $this->get('/reportes?tipo=ventas&rango=semana&mes=2026-11&semana=1&export=excel')->assertOk();
        $this->assertStringContainsString('semana 1 de noviembre 2026', $excel->getContent());
        $this->get('/reportes?desde=2026-11-03&hasta=2026-11-20')->assertViewHas('tituloReporte', 'Reporte del 03/11/2026 al 20/11/2026');
    }

    public function test_un_error_en_el_modal_de_venta_muestra_un_solo_dialogo_de_observacion(): void
    {
        $html = $this->withSession(['error' => 'Algo falló'])->get('/ventas?modal_venta=directa')->getContent();
        $this->assertSame(1, substr_count($html, 'data-feedback-modal'));
    }

    // ---------- Tipos de producto: catálogo / genérico / personalizado ----------
    public function test_formulario_ofrece_definido_y_personalizado_con_el_pedido_de_origen(): void
    {
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Parche Cumpleaños', 'descripcion' => 'Globos y estrellas']);

        $this->actingAs($this->admin);
        $this->get('/productos')->assertOk()
            ->assertSee('Producto definido')->assertDontSee('Producto de catálogo')
            ->assertSee('Producto personalizado')
            ->assertSee('<option value="catalogo" selected>Producto definido</option>', false)
            ->assertDontSee('Genérico: base adaptable')
            ->assertSee('name="precio"', false)->assertSee('data-precio="', false)
            ->assertDontSee('El precio se asigna después')
            ->assertDontSee('>Regular<', false)
            ->assertSee('name="pedido_origen_id"', false)
            ->assertSee('Pedido Nº ' . $pedido->id . ' · Parche Cumpleaños')
            ->assertSee('Globos y estrellas');
    }

    public function test_alta_de_producto_guarda_el_tipo_elegido(): void
    {
        $this->actingAs($this->admin);
        $this->get('/productos?nuevo=1')->assertOk()->assertSeeInOrder([
            'data-producto-tipo',
            '<label>Código</label>',
            'name="nombre"',
            'name="categoria"',
        ], false);
        $base = ['categoria' => 'Esp. Aventureros', 'color' => 'Azul', 'precio' => 5, 'stock' => 0, 'stock_minimo' => 1];

        $this->producto(['codigo' => 'GEN1', 'nombre' => 'Tipo generico', 'es_generico' => true]); // registro anterior
        $this->post('/productos', $base + ['nombre' => 'Tipo retirado', 'tipo' => 'generico'])->assertSessionHasErrors('tipo');
        foreach (['catalogo' => [false, false], 'personalizado' => [false, true]] as $tipo => [$generico, $personalizado]) {
            $this->post('/productos', $base + ['nombre' => "Tipo {$tipo}", 'tipo' => $tipo])->assertSessionHasNoErrors();
            $p = Producto::where('nombre', "Tipo {$tipo}")->firstOrFail();
            $this->assertSame([$generico, $personalizado], [$p->es_generico, $p->es_personalizado]);
            $this->assertSame($tipo, $p->tipo_clave);
        }
        $this->post('/productos', $base + ['nombre' => 'Tipo raro', 'tipo' => 'otro'])->assertSessionHasErrors('tipo');

        $this->get('/productos?tipo=personalizado')->assertOk()->assertSee('Tipo personalizado')->assertDontSee('Tipo generico')->assertDontSee('Tipo catalogo');
        $this->get('/productos?tipo=generico')->assertOk()->assertSee('Tipo generico')->assertSee('Tipo personalizado'); // ya no filtra
        $this->get('/productos?tipo=regular')->assertOk()->assertSee('Tipo catalogo')->assertDontSee('Tipo generico'); // nombre anterior del filtro
    }

    public function test_nuevo_producto_guarda_el_precio_y_lo_muestra_en_la_tabla(): void
    {
        $this->actingAs($this->admin);
        $base = ['categoria' => 'Esp. Aventureros', 'color' => 'Azul', 'stock' => 0, 'stock_minimo' => 1, 'tipo' => 'catalogo'];

        foreach (['-1', 'abc'] as $malo) {
            $this->post('/productos', $base + ['nombre' => 'Mal precio', 'precio' => $malo])->assertSessionHasErrors('precio');
        }
        $this->assertDatabaseMissing('productos', ['nombre' => 'Mal precio']);

        $this->post('/productos', $base + ['nombre' => 'Con precio', 'precio' => '4.75'])->assertSessionHasNoErrors()->assertRedirect(route('productos.index'));
        $p = Producto::where('nombre', 'Con precio')->sole();
        $this->assertSame(4.75, $p->precio);
        $h = \App\Models\PrecioHistorial::sole();
        $this->assertSame([$p->id, $this->admin->id, 0.0, 4.75], [$h->producto_id, $h->usuario_id, $h->precio_anterior, $h->precio_nuevo]);
        $this->get('/productos')->assertSee('Bs 4.75');

        // Sin precio o en cero no se registra.
        $this->post('/productos', $base + ['nombre' => 'Gratis', 'precio' => '0'])->assertSessionHasErrors('precio');
        $this->post('/productos', $base + ['nombre' => 'Sin precio'])->assertSessionHasErrors('precio');
        $this->assertDatabaseCount('precios_historial', 1);
    }

    public function test_completar_desde_un_pedido_conserva_sus_datos_aunque_no_se_envien(): void
    {
        Storage::fake('public');
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Parche Halcón', 'color' => 'Azul', 'tamano' => 'Mediano', 'adelanto' => 10, 'cantidad' => 2,
            'imagen' => UploadedFile::fake()->createWithContent('halcon.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='))]);
        $p = $pedido->items->first()->producto;
        $this->actingAs($this->admin);

        $this->get('/productos')->assertOk()
            ->assertSee('data-categoria-personalizada="Parches Personalizados"', false)
            ->assertSee('data-color="Azul"', false)->assertSee('data-precio="10.00"', false)
            ->assertSee('data-imagen="' . $p->imagen_url . '"', false);

        // El navegador no envía los campos bloqueados; el archivo tampoco si no se elige uno.
        $envio = ['tipo' => 'personalizado', 'pedido_origen_id' => $pedido->id, 'stock' => 0, 'stock_minimo' => 5, 'precio' => '10.00'];
        $this->post('/productos', $envio)->assertSessionHasNoErrors();
        $this->post('/productos', ['precio' => '', 'color' => 'Rojo', 'categoria' => 'Esp. Aventureros', 'nombre' => 'Otro'] + $envio)->assertSessionHasNoErrors();
        $this->post('/productos', ['precio' => '0'] + $envio)->assertSessionHasErrors('precio');

        $despues = $p->fresh();
        $this->assertSame(['Parche Halcón', 'Parches Personalizados', 'Azul', 10.0, $p->imagen],
            [$despues->nombre, $despues->categoria, $despues->color, $despues->precio, $despues->imagen]);
        $this->assertSame(1, Producto::where('nombre', 'Parche Halcón')->count()); // no duplica
        $this->assertDatabaseCount('precios_historial', 0);
    }

    public function test_un_producto_generico_anterior_conserva_su_tipo_al_editarlo(): void
    {
        $this->actingAs($this->admin);
        $g = $this->producto(['codigo' => 'GEN2', 'nombre' => 'Base antigua', 'es_generico' => true, 'categoria' => 'Esp. Aventureros', 'stock_minimo' => 1]);
        $this->get(route('productos.edit', $g))->assertSee('<option value="generico" selected>Producto genérico (actual)</option>', false);
        $datos = ['nombre' => $g->nombre, 'categoria' => $g->categoria, 'color' => $g->color, 'stock' => $g->stock, 'stock_minimo' => 1];
        $this->put(route('productos.update', $g), $datos + ['tipo' => 'generico'])->assertSessionHasNoErrors();
        $this->assertTrue($g->fresh()->es_generico);

        // Un producto que no era genérico ya no puede pasar a serlo.
        $n = $this->producto(['codigo' => 'NOG1', 'nombre' => 'Normal', 'categoria' => 'Esp. Aventureros', 'stock_minimo' => 1]);
        $this->put(route('productos.update', $n), ['nombre' => 'Normal', 'tipo' => 'generico'] + $datos)->assertSessionHasErrors('tipo');
    }

    public function test_producto_de_un_pedido_personalizado_nace_como_personalizado(): void
    {
        $producto = $this->pedidoPersonalizado()->items->firstOrFail()->producto;

        $this->assertTrue($producto->es_personalizado);
        $this->assertSame('Producto personalizado', $producto->tipo_producto);
    }

    public function test_completar_producto_personalizado_desde_un_pedido_no_duplica_el_producto(): void
    {
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Parche Original', 'color' => 'Azul']);
        $producto = $pedido->items->firstOrFail()->producto;
        $producto->update(['activo' => false]); // retirado del catálogo antes de completarlo
        $total = Producto::count();

        $this->actingAs($this->admin);
        $this->post('/productos', [
            'tipo' => 'personalizado', 'pedido_origen_id' => $pedido->id,
            'nombre' => 'Intento de renombrar', 'categoria' => 'Esp. Aventureros', 'color' => 'Rojo', // se ignoran: son los del pedido
            'stock' => 9, 'stock_minimo' => 4, // un personalizado no maneja stock: se ignoran
        ])->assertSessionHasNoErrors()->assertSessionHas('ok');

        $this->assertSame($total, Producto::count());
        $producto->refresh();
        $this->assertTrue($producto->activo);
        $this->assertSame([0, 0], [$producto->stock, $producto->stock_minimo]);
        $this->assertSame(['Parche Original', 'Parches Personalizados', 'Azul'], [$producto->nombre, $producto->categoria, $producto->color]);
        $this->assertTrue($producto->es_personalizado);
        $this->get('/productos?buscar=Parche%20Original')->assertOk()->assertSee('Parche Original');
    }

    public function test_pedido_de_origen_solo_para_personalizados_y_pedidos_abiertos(): void
    {
        $abierto = $this->pedidoPersonalizado();
        $datos = ['nombre' => 'X', 'categoria' => 'Esp. Aventureros', 'color' => 'Azul', 'stock' => 0, 'stock_minimo' => 1];

        $this->actingAs($this->admin);
        $this->post('/productos', $datos + ['tipo' => 'catalogo', 'pedido_origen_id' => $abierto->id])
            ->assertSessionHasErrors('pedido_origen_id');

        $this->actingAs($this->vendedor);
        $this->patch("/pedidos/{$abierto->id}/cancelar")->assertSessionHas('ok');

        $this->actingAs($this->admin);
        $this->post('/productos', $datos + ['tipo' => 'personalizado', 'pedido_origen_id' => $abierto->id])
            ->assertSessionHasErrors('pedido_origen_id');
        $this->get('/productos')->assertOk()->assertDontSee('Pedido Nº ' . $abierto->id . ' ·');
    }

    public function test_el_vendedor_no_ve_el_selector_de_pedidos_ni_puede_crear_productos(): void
    {
        $this->pedidoPersonalizado();

        $this->get('/productos')->assertOk()->assertDontSee('pedido_origen_id')->assertDontSee('Nuevo producto');
        $this->post('/productos', ['nombre' => 'X', 'tipo' => 'personalizado'])->assertForbidden();
    }

    // ---------- Pedido pasa solo a Listo cuando el stock alcanza ----------
    public function test_pedido_sin_stock_pasa_solo_a_listo_al_registrar_el_ingreso(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 1]);
        $pedido = $this->crearPedido($this->cliente(), $p, 3);
        $this->assertSame('Pendiente', $pedido->estado);

        $this->actingAs($this->admin);
        $this->post("/inventario/{$p->id}/ingresos", ['cantidad' => 1])->assertSessionHasNoErrors(); // 2 de 3: todavía no
        $this->assertSame('Pendiente', $pedido->fresh()->estado);

        $this->post('/inventario/ingresos', ['entradas' => [['producto_id' => $p->id, 'cantidad' => 1]]])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Pasaron a Listo') && str_contains($m, (string) $pedido->id));
        $this->assertSame('Listo', $pedido->fresh()->estado);

        // Ya Listo, el vendedor puede facturarlo y el stock baja.
        $this->actingAs($this->vendedor);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $this->assertSame(0, $p->fresh()->stock);
    }

    public function test_ingreso_de_stock_no_aprueba_un_pedido_personalizado(): void
    {
        $pedido = $this->pedidoPersonalizado(['cantidad' => 2, 'adelanto' => 7]);
        $producto = $pedido->items->firstOrFail()->producto;

        $this->actingAs($this->admin);
        $this->post('/inventario/ingresos', ['entradas' => [['producto_id' => $producto->id, 'cantidad' => 5]]]);
        $this->assertSame('Pendiente', $pedido->fresh()->estado);
        $this->assertSame('pendiente', $pedido->fresh()->aprobacion);
    }

    public function test_pedido_en_proceso_tambien_pasa_solo_a_listo(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 0]);
        $pedido = $this->crearPedido($this->cliente(), $p, 1);
        $this->actingAs($this->admin)->post(route('pedidos.aprobar', $pedido))->assertSessionHas('ok');
        $this->actingAs($this->vendedor);

        $this->actingAs($this->admin);
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 1, 'precio' => 10])->assertSessionHasNoErrors();
        $this->assertSame('Listo', $pedido->fresh()->estado);
    }

    public function test_el_stock_nuevo_se_reparte_primero_al_pedido_prioritario_y_mas_antiguo(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 0]);
        $viejo = $this->crearPedido($this->cliente(), $p, 2);
        $nuevo = $this->crearPedido($this->cliente(['documento' => '55555']), $p, 2);
        $viejo->forceFill(['created_at' => '2026-01-01'])->save();
        $nuevo->forceFill(['created_at' => '2026-02-01'])->save();

        $this->actingAs($this->admin);
        $this->post("/inventario/{$p->id}/ingresos", ['cantidad' => 3]); // alcanza para uno solo
        $this->assertSame('Listo', $viejo->fresh()->estado);
        $this->assertSame('Pendiente', $nuevo->fresh()->estado);

        $nuevo->forceFill(['priorizado' => true])->save();
        $this->post("/inventario/{$p->id}/ingresos", ['cantidad' => 1]); // 4 u., 2 comprometidas: el segundo ya cabe
        $this->assertSame('Listo', $nuevo->fresh()->estado);
    }

    public function test_pedido_con_dos_productos_espera_a_tener_todas_las_cantidades(): void
    {
        $a = $this->producto(['precio' => 10, 'stock' => 5]);
        $b = $this->producto(['precio' => 5, 'stock' => 0]);
        $this->linea($a->id, 2);
        $this->linea($b->id, 2);
        $this->registrarPedido([
            'cliente_id' => $this->cliente()->id, 'fecha_entrega' => today()->addDays(2)->toDateString(),
            'estado' => 'Pendiente', 'adelanto' => 15,
        ])->assertSessionHasNoErrors();
        $pedido = Pedido::latest('id')->firstOrFail();
        $this->assertSame('Pendiente', $pedido->estado);

        $this->actingAs($this->admin);
        $this->post("/inventario/{$a->id}/ingresos", ['cantidad' => 1]); // A sobra, B sigue en cero
        $this->assertSame('Pendiente', $pedido->fresh()->estado);
        $this->post("/inventario/{$b->id}/ingresos", ['cantidad' => 2]);
        $this->assertSame('Listo', $pedido->fresh()->estado);
    }

    public function test_pedidos_cancelados_o_entregados_no_se_promueven(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 0]);
        $cancelado = $this->crearPedido($this->cliente(), $p, 1);
        $this->patch("/pedidos/{$cancelado->id}/cancelar");

        $this->actingAs($this->admin);
        $this->post("/inventario/{$p->id}/ingresos", ['cantidad' => 5]);
        $this->assertSame('Cancelado', $cancelado->fresh()->estado);
    }

    public function test_completar_un_personalizado_no_aprueba_su_pedido(): void
    {
        $pedido = $this->pedidoPersonalizado(['cantidad' => 2, 'adelanto' => 7]);

        $this->actingAs($this->admin);
        $this->post('/productos', [
            'tipo' => 'personalizado', 'pedido_origen_id' => $pedido->id,
            'stock' => 2, 'stock_minimo' => 1,
        ])->assertSessionHas('ok');
        $this->assertSame('Pendiente', $pedido->fresh()->estado); // lo deja Listo la aprobación, no el stock
    }

    public function test_pedido_personalizado_nace_esperando_aprobacion_aunque_haya_stock(): void
    {
        $primero = $this->pedidoPersonalizado(['catalogo' => '1']);
        $primero->items->firstOrFail()->producto->update(['stock' => 3]);

        $segundo = $this->pedidoPersonalizado(['catalogo' => '1', 'cantidad' => 1]); // reutiliza el producto
        $this->assertSame('Pendiente', $segundo->fresh()->estado);
        $this->assertSame('pendiente', $segundo->fresh()->aprobacion);
    }

    public function test_anular_una_venta_libera_stock_para_otro_pedido_en_espera(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 2]);
        $primero = $this->crearPedido($this->cliente(), $p, 2, null, 'Listo');
        $this->post("/ventas/pedido/{$primero->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors(); // stock 0
        $esperando = $this->crearPedido($this->cliente(['documento' => '77777']), $p, 2);
        $this->assertSame('Pendiente', $esperando->estado);

        $venta = Venta::firstOrFail();
        $this->anularConAprobacion($venta);

        // El pedido anulado vuelve a Listo y compromete las 2 u., así que el otro sigue esperando.
        $this->assertSame('Listo', $primero->fresh()->estado);
        $this->assertSame('Pendiente', $esperando->fresh()->estado);
    }

    // ---------- Buscador del catálogo ----------
    public function test_buscador_del_catalogo_acepta_varias_palabras_y_busca_en_categoria_y_color(): void
    {
        $this->producto(['codigo' => 'ECADR001', 'nombre' => 'Alivio del Hambre', 'categoria' => 'Esp. Conquistadores', 'color' => 'Rojo']);
        $this->producto(['codigo' => 'EAAZU001', 'nombre' => 'Nudos básicos', 'categoria' => 'Esp. Aventureros', 'color' => 'Azul']);
        $this->producto(['codigo' => 'EAROJ001', 'nombre' => 'Mascotas', 'categoria' => 'Esp. Aventureros', 'color' => 'Rojo']);

        $nombres = fn (string $q) => $this->get('/productos?buscar=' . urlencode($q))->assertOk()
            ->viewData('productos')->pluck('nombre')->sort()->values()->all();

        $this->assertSame(['Mascotas'], $nombres('esp aventureros rojo'));      // palabras en cualquier campo
        $this->assertSame(['Mascotas', 'Nudos básicos'], $nombres('aventureros')); // categoría
        $this->assertSame(['Alivio del Hambre', 'Mascotas'], $nombres('ROJO'));  // color, sin importar mayúsculas
        $this->assertSame(['Nudos básicos'], $nombres('basicos azul'));          // sin tildes
        $this->assertSame(['Alivio del Hambre'], $nombres('hambre  alivio'));    // orden y espacios dobles
        $this->assertSame([], $nombres('aventureros conquistadores'));
        $this->assertCount(3, $this->get('/productos?buscar=')->viewData('productos'));
    }

    public function test_buscador_en_vivo_responde_lo_mismo_con_una_respuesta_mas_ligera(): void
    {
        $this->actingAs($this->admin);
        $this->producto(['nombre' => 'Parche Nube', 'color' => 'Azul']);
        $this->pedidoPersonalizadoComoVendedor();

        $normal = $this->get('/productos?buscar=nube');
        $vivo = $this->get('/productos?buscar=nube', ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertSame(
            $normal->viewData('productos')->pluck('id')->all(),
            $vivo->viewData('productos')->pluck('id')->all()
        );
        $vivo->assertSee('data-live-results="productos"', false)->assertSee('Parche Nube');
        $this->assertTrue($vivo->viewData('pedidosPersonalizados')->isEmpty());
        $this->assertTrue($normal->viewData('pedidosPersonalizados')->isNotEmpty());
    }

    private function pedidoPersonalizadoComoVendedor(): Pedido
    {
        $this->actingAs($this->vendedor);
        $pedido = $this->pedidoPersonalizado();
        $this->actingAs($this->admin);

        return $pedido;
    }

    // ---------- Cobro del saldo y forma de pago ----------
    public function test_pedido_con_saldo_no_se_factura_hasta_confirmar_el_cobro(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, 20, 'Listo'); // total 40, adelanto 20 → saldo 20

        $this->post("/ventas/pedido/{$pedido->id}", [])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'pago restante') && str_contains($m, 'Bs 20.00'));
        $this->assertSame(0, Venta::count());
        $this->assertSame(10, $p->fresh()->stock);
        $this->assertSame('Listo', $pedido->fresh()->estado);

        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1, 'forma_pago' => 'QR'])->assertSessionHasNoErrors();
        $this->assertSame('QR', Venta::firstOrFail()->forma_pago);
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $this->assertSame(6, $p->fresh()->stock);
    }

    public function test_el_descuento_puede_dejar_el_pedido_sin_saldo_y_no_exige_confirmar(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, 25, 'Listo'); // total 40, adelanto 25

        $this->post("/ventas/pedido/{$pedido->id}", [
            'descuento' => 15,
            'forma_pago' => 'QR-Efectivo',
        ])->assertSessionHasNoErrors(); // 40 - 15 - 25 = 0
        $this->assertSame('Entregado', $pedido->fresh()->estado);
        $venta = Venta::firstOrFail();
        $this->assertSame(0.0, $venta->monto_pago_digital);
        $this->assertSame(0.0, $venta->monto_pago_efectivo);
    }

    public function test_forma_de_pago_se_guarda_se_valida_y_se_muestra(): void
    {
        $a = $this->producto(['precio' => 10, 'stock' => 10]);
        $cliente = $this->cliente();
        $linea = [['producto_id' => $a->id, 'cantidad' => 1]];

        $this->post('/ventas', ['cliente_id' => $cliente->id, 'productos' => $linea, 'forma_pago' => 'Transferencia'])->assertSessionHasNoErrors();
        $this->post('/ventas', ['cliente_id' => $cliente->id, 'productos' => $linea])->assertSessionHasNoErrors(); // sin dato: Efectivo
        $this->post('/ventas', ['cliente_id' => $cliente->id, 'productos' => $linea, 'forma_pago' => 'Cheque'])->assertSessionHasErrors('forma_pago');

        $this->assertSame(['Transferencia', 'Efectivo'], Venta::orderBy('id')->pluck('forma_pago')->all());
        $primera = Venta::orderBy('id')->firstOrFail();
        $this->get(route('facturas.show', $primera))->assertSee('Forma de pago')->assertSee('Transferencia');
        $this->assertStringContainsString('Forma de pago: Transferencia', $this->get(route('facturas.pdf', $primera))->getContent());
        $this->get('/ventas')->assertOk()->assertSee('Transferencia')->assertSee('Efectivo');
    }

    public function test_los_dos_formularios_de_venta_ofrecen_efectivo_qr_y_transferencia(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, 20, 'Listo');

        $this->get('/ventas?modal_venta=directa')->assertOk()
            ->assertSee('name="forma_pago"', false)
            ->assertSee('Efectivo')->assertSee('QR')->assertSee('Transferencia')
            ->assertSee('QR-Efectivo')->assertSee('Transacción-Efectivo')
            ->assertSee('name="pago_digital"', false)
            ->assertSee('name="pago_efectivo"', false);

        $this->get(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id]))->assertOk()
            ->assertSee('name="forma_pago"', false)
            ->assertSee('Efectivo')->assertSee('QR')->assertSee('Transferencia')
            ->assertSee('QR-Efectivo')->assertSee('Transacción-Efectivo')
            ->assertSee('Total del pedido')->assertSee('Adelanto recibido')->assertSee('Saldo por cobrar')
            ->assertSee('name="saldo_cobrado"', false)
            ->assertSee('Recibí el pago restante');

        $this->get(route('pedidos.index', ['registrar' => 'definido']))->assertOk()
            ->assertSee('QR-Efectivo')->assertSee('Transacción-Efectivo')
            ->assertSee('name="adelanto_digital"', false)
            ->assertSee('name="adelanto_efectivo"', false);
        $this->get(route('pedidos.index', ['registrar' => 'personalizado']))->assertOk()
            ->assertSee('QR-Efectivo')->assertSee('Transacción-Efectivo')
            ->assertSee('name="adelanto_digital"', false)
            ->assertSee('name="adelanto_efectivo"', false);
    }

    public function test_pago_mixto_de_venta_y_adelanto_se_guarda_con_su_desglose(): void
    {
        $producto = $this->producto(['precio' => 10, 'stock' => 10]);
        $cliente = $this->cliente();
        $linea = [['producto_id' => $producto->id, 'cantidad' => 4]];

        $this->post('/ventas', [
            'cliente_id' => $cliente->id,
            'productos' => $linea,
            'forma_pago' => 'QR-Efectivo',
            'pago_digital' => 10,
            'pago_efectivo' => 29,
        ])->assertSessionHas('error');
        $this->assertSame(0, Venta::count());
        $this->assertSame(10, $producto->fresh()->stock);

        $this->post('/ventas', [
            'cliente_id' => $cliente->id,
            'productos' => $linea,
            'forma_pago' => 'QR-Efectivo',
            'pago_digital' => 10,
            'pago_efectivo' => 30,
        ])->assertSessionHasNoErrors();
        $ventaDirecta = Venta::firstOrFail();
        $this->assertSame('QR-Efectivo', $ventaDirecta->forma_pago);
        $this->assertEquals(10.0, $ventaDirecta->monto_pago_digital);
        $this->assertEquals(30.0, $ventaDirecta->monto_pago_efectivo);
        $this->get(route('facturas.show', $ventaDirecta))
            ->assertSee('QR + Efectivo')
            ->assertSee('QR: Bs 10.00 + Efectivo: Bs 30.00');
        $pdfDirecto = $this->get(route('facturas.pdf', $ventaDirecta))->assertOk()->getContent();
        $this->assertStringContainsString('QR + Efectivo', $pdfDirecto);
        $this->assertStringContainsString('QR Bs 10.00 + Efectivo Bs 30.00', $pdfDirecto);

        $this->linea($producto->id, 4);
        $this->registrarPedido([
            'cliente_id' => $cliente->id,
            'fecha_pedido' => today()->toDateString(),
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 20,
            'forma_pago_adelanto' => 'Transaccion-Efectivo',
            'adelanto_digital' => 5,
            'adelanto_efectivo' => 15,
        ])->assertSessionHasNoErrors();
        $pedido = Pedido::latest('id')->firstOrFail();
        $this->assertEquals(5.0, $pedido->monto_adelanto_digital);
        $this->assertEquals(15.0, $pedido->monto_adelanto_efectivo);
        $this->assertSame('Transacción + Efectivo (Transacción: Bs 5.00 + Efectivo: Bs 15.00)', $pedido->desglose_adelanto);

        $this->post("/ventas/pedido/{$pedido->id}", [
            'saldo_cobrado' => 1,
            'forma_pago' => 'QR-Efectivo',
            'pago_digital' => 7,
            'pago_efectivo' => 13,
        ])->assertSessionHasNoErrors();
        $ventaPedido = Venta::where('id', '>', $ventaDirecta->id)->firstOrFail();
        $this->assertEquals(7.0, $ventaPedido->monto_pago_digital);
        $this->assertEquals(13.0, $ventaPedido->monto_pago_efectivo);
    }

    public function test_adelanto_de_pedido_personalizado_guarda_pago_mixto(): void
    {
        $base = $this->productoGenerico();
        $this->postPersonalizado([
            'cliente_id' => $this->cliente()->id,
            'producto_base_id' => $base->id,
            'nombre_producto' => 'Parche combinado',
            'color' => 'Azul',
            'descripcion' => 'Diseño de prueba',
            'cantidad' => 1,
            'tamano' => 'Mediano',
            'fecha_entrega' => today()->addDays(3)->toDateString(),
            'estado' => 'Pendiente',
            'adelanto' => 10,
            'forma_pago_adelanto' => 'Transaccion-Efectivo',
            'adelanto_digital' => 4,
            'adelanto_efectivo' => 6,
        ])->assertSessionHasNoErrors();

        $pedido = Pedido::latest('id')->firstOrFail();
        $this->assertSame('Transaccion-Efectivo', $pedido->forma_pago_adelanto);
        $this->assertEquals(4.0, $pedido->monto_adelanto_digital);
        $this->assertEquals(6.0, $pedido->monto_adelanto_efectivo);
        $this->assertStringContainsString('Transacción: Bs 4.00', $pedido->desglose_adelanto);
    }

    // ---------- Reserva de stock por pedidos ----------
    public function test_pedido_muestra_en_reserva_lo_que_otros_pedidos_listo_tienen_apartado(): void
    {
        $p = $this->producto(['nombre' => 'Parche Reserva', 'precio' => 10, 'stock' => 10]);
        $apartado = $this->crearPedido($this->cliente(['nombre' => 'Ana Reserva']), $p, 3, null, 'Listo'); // 3 u. en reserva
        $this->get(route('pedidos.index', ['registrar' => 'definido']))->assertOk()
            ->assertSee('(stock 10 · en reserva 3)')
            ->assertSee('data-stock="10" data-reservado="3" data-detalle="Pedido Nº ' . $apartado->id . ' · Ana Reserva (3 u.)"', false);
    }

    public function test_pedido_avisa_cuando_falta_stock_y_no_reserva_nada(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 5]);
        $this->crearPedido($this->cliente(), $p, 3, null, 'Listo'); // quedan 2 disponibles
        $this->get(route('pedidos.index', ['registrar' => 'definido']))->assertSee('data-stock="5" data-reservado="3"', false);
        $this->linea($p->id, 4);

        $this->registrarPedido([
            'cliente_id' => $this->cliente(['documento' => '32100'])->id, 'fecha_entrega' => today()->addDays(2)->toDateString(),
            'estado' => 'Pendiente', 'adelanto' => 20,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Pendiente', Pedido::latest('id')->firstOrFail()->estado);
    }

    public function test_el_stock_no_baja_al_reservar_y_solo_baja_al_facturar(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, null);

        $this->assertSame('Listo', $pedido->estado);          // reservado
        $this->assertSame(10, $p->fresh()->stock);            // el stock sigue intacto
        $this->assertSame(4, Producto::reservadoPorProducto()[$p->id]);

        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(6, $p->fresh()->stock);             // baja al ejecutar la venta
        $this->assertSame([], Producto::reservadoPorProducto()->all()); // y la reserva termina
    }

    public function test_la_venta_directa_no_se_lleva_lo_reservado_por_pedidos_listo(): void
    {
        $p = $this->producto(['nombre' => 'Parche Apartado', 'precio' => 10, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(['nombre' => 'Ana Reserva']), $p, 4, null, 'Listo'); // 4 u. apartadas
        $cliente = $this->cliente(['nombre' => 'Luis Directo']);

        // El selector de la venta directa muestra lo que de verdad se puede vender.
        $this->get('/ventas?modal_venta=directa')->assertOk()->assertSee('6 disp. · 4 en reserva');

        // No deja vender 7: solo quedan 6 libres.
        $this->post('/ventas', ['cliente_id' => $cliente->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 7]]])
            ->assertSessionHas('error', 'Stock insuficiente para Parche Apartado. Disponible: 6 (4 en reserva para pedidos Listo).');
        $this->assertSame(0, Venta::count());
        $this->assertSame(10, $p->fresh()->stock);

        // Sí deja vender las 6 libres, y el pedido Listo se sigue pudiendo cobrar con sus 4.
        $this->post('/ventas', ['cliente_id' => $cliente->id, 'productos' => [['producto_id' => $p->id, 'cantidad' => 6]]])->assertSessionHasNoErrors();
        $this->assertSame(4, $p->fresh()->stock);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $p->fresh()->stock);
        $this->assertSame('Entregado', $pedido->fresh()->estado);
    }

    // ---------- Precio unitario y total a la vista al vender ----------
    public function test_venta_directa_muestra_precio_unitario_y_total_a_cobrar(): void
    {
        $this->producto(['nombre' => 'Parche Precio Visible', 'precio' => 7.5, 'stock' => 10]);

        $this->get('/ventas?modal_venta=directa')->assertOk()
            ->assertSee('data-precio="7.5"', false)        // el navegador calcula con el precio de cada producto
            ->assertSee('data-venta-linea', false)         // "Precio unitario Bs 7.50 × 2 = Bs 15.00"
            ->assertSee('data-venta-totales', false)
            ->assertSee('Subtotal')->assertSee('Total a cobrar');
    }

    public function test_venta_por_pedido_muestra_precio_unitario_y_subtotal_por_producto(): void
    {
        $p = $this->producto(['precio' => 12.5, 'stock' => 10]);
        $pedido = $this->crearPedido($this->cliente(), $p, 4, null, 'Listo');

        $this->get(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id]))->assertOk()
            ->assertSee('P. unit.')->assertSee('Subtotal')
            ->assertSee('Bs 12.50')   // precio unitario
            ->assertSee('Bs 50.00')   // 4 × 12.50
            ->assertSee('Total del pedido');
    }

    // ---------- Aprobación de pedidos personalizados ----------
    private function aprobarYEntregar(Pedido $pedido): void
    {
        $this->actingAs($this->admin)->post(route('pedidos.aprobar', $pedido))->assertSessionHas('ok');
        $this->post(route('pedidos.entregar', $pedido))->assertSessionHas('ok');
        $this->actingAs($this->vendedor);
    }

    public function test_flujo_pendiente_en_proceso_listo_habilita_facturar_solo_al_entregar(): void
    {
        $pedido = $this->pedidoPersonalizado();
        $facturar = route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id]);
        $this->get('/pedidos')->assertSee('estado-Pendiente">Pendiente<', false)->assertDontSee('>Emitir comprobante<', false)
            ->assertDontSee('>Aprobar<', false)->assertDontSee('>Entregar<', false)->assertDontSee('name="estado" data-autosubmit', false);

        // El vendedor no aprueba, ni rechaza, ni entrega, ni mueve el estado a mano.
        foreach (['aprobar', 'rechazar', 'entregar'] as $accion) {
            $this->post(route("pedidos.$accion", $pedido), ['motivo' => 'x'])->assertForbidden();
        }

        $this->actingAs($this->admin);
        $this->get('/pedidos')->assertSee('>Aprobar<', false)->assertSee('>No aprobar<', false)->assertSee('disabled>Entregar<', false)->assertSee('rail-dot', false);
        $this->post(route('pedidos.entregar', $pedido))->assertSessionHas('error'); // primero hay que aprobar
        $this->post(route('pedidos.aprobar', $pedido))->assertSessionHas('ok');
        $pedido->refresh();
        $this->assertSame(['EnProceso', 'aprobado', $this->admin->id], [$pedido->estado, $pedido->aprobacion, (int) $pedido->aprobado_por]);
        $this->get('/pedidos')->assertDontSee('class="estado-tag', false)->assertSee('>Entregar<', false)->assertSee('disabled>No aprobar<', false)->assertSee('✓ Aprobado')->assertSee('Aprobó Admin Prueba');
        $this->post(route('pedidos.aprobar', $pedido))->assertSessionHas('error'); // ya aprobado
        $this->post(route('pedidos.rechazar', $pedido), ['motivo' => 'tarde'])->assertSessionHas('error');

        $this->actingAs($this->vendedor);
        $this->get('/pedidos')->assertSee('estado-EnProceso">En proceso<', false)->assertDontSee('>Emitir comprobante<', false);
        $this->get('/ventas?modal_venta=pedido')->assertSee('falta que el administrador lo entregue')->assertDontSee($facturar);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');
        $this->assertSame(0, Venta::count());

        $this->actingAs($this->admin)->post(route('pedidos.entregar', $pedido))->assertSessionHas('ok');
        $this->post(route('pedidos.entregar', $pedido))->assertSessionHas('error');
        $this->assertSame($this->admin->id, (int) $pedido->fresh()->listo_por);
        $this->get('/pedidos')->assertSee('✓ Entregado')->assertSee('Entregó Admin Prueba');

        $this->actingAs($this->vendedor);
        $this->get('/pedidos')->assertSee('estado-Listo">Listo<', false)->assertDontSee('>Emitir comprobante<', false)->assertSee('>Cancelar<', false); // "Facturar" oculto en Pedidos
        $this->get('/ventas?modal_venta=pedido')->assertSee('href="' . e($facturar) . '"', false); // se vende desde Ventas
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Entregado', $pedido->fresh()->estado);
    }

    public function test_un_pedido_rechazado_queda_guardado_con_su_motivo_y_se_vuelve_a_hacer(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==');
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Parche Rechazable', 'color' => 'Rojo', 'color_fondo' => 'Otro', 'color_fondo_otro' => '#26C6DA',
            'tamano' => 'Super Grande', 'cantidad' => 3, 'adelanto' => 37.5, 'imagen' => UploadedFile::fake()->createWithContent('a.png', $png)]);
        $producto = $pedido->items->first()->producto;
        $rehacer = route('pedidos.index', ['registrar' => 'personalizado', 'rehacer' => $pedido->id]);
        $this->get($rehacer)->assertRedirect(route('pedidos.index'))->assertSessionHas('error'); // aún no está rechazado

        $this->actingAs($this->admin);
        $this->get('/pedidos')->assertSee('id="rechazar-modal"', false)->assertSee('data-accion="' . route('pedidos.rechazar', $pedido) . '"', false);
        $this->post(route('pedidos.rechazar', $pedido), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post(route('pedidos.rechazar', $pedido), ['motivo' => 'Falta confirmar el color'])->assertSessionHas('ok');
        $pedido->refresh();
        $this->assertSame(['Cancelado', 'rechazado', 'Falta confirmar el color', $this->admin->id], [$pedido->estado, $pedido->aprobacion, $pedido->aprobacion_motivo, (int) $pedido->aprobado_por]);
        $this->assertFalse($producto->fresh()->activo);
        $this->get('/pedidos')->assertDontSee('class="estado-tag', false)->assertSee('✓ Rechazado')->assertSee('Falta confirmar el color')->assertDontSee('Volver a hacer el pedido');
        $this->post(route('pedidos.aprobar', $pedido))->assertSessionHas('error', 'El pedido Nº ' . $pedido->id . ' ya fue rechazado.');
        $this->get('/reportes?tipo=pedidos')->assertSee('Rechazado')->assertViewHas('totalPedidos', 0.0);

        $this->actingAs($this->vendedor);
        $this->get('/pedidos')->assertSee('estado-Rechazado">Rechazado<', false)->assertSee('Falta confirmar el color')->assertSee('Volver a hacer el pedido')
            ->assertDontSee('<strong>Bs 37.50</strong>', false)->assertDontSee('>Cancelar<', false)->assertDontSee('>Emitir comprobante<', false); // sin saldo por cobrar ni acciones
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHas('error');

        // El formulario se abre con los datos del rechazado.
        $item = $pedido->items()->sole();
        $this->get($rehacer)->assertOk()->assertSee('corrige el rechazado Nº ' . $pedido->id)->assertSee('name="pedido_origen_id" value="' . $pedido->id . '"', false)
            ->assertSee('value="Parche Rechazable"', false)->assertSee('value="#26C6DA"', false)
            ->assertSee('<option value="Super Grande" data-precio="25" selected>Super Grande — 25 Bs</option>', false)
            ->assertSee('name="productos[0][origen_item]" value="' . $item->id . '"', false)->assertSee('value="' . $pedido->cliente_id . '" data-cliente-id', false);

        // Se envía corregido (otro nombre): pedido nuevo Pendiente, el anterior intacto y la imagen se copia.
        $nuevo = ['pedido_origen_id' => $pedido->id, 'cliente_id' => $pedido->cliente_id, 'fecha_entrega' => today()->addDays(4)->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 37.5,
            'productos' => [['origen_item' => $item->id, 'nombre' => 'Parche Corregido', 'cantidad' => 3, 'color' => 'Rojo', 'color_fondo' => 'Blanco', 'color_borde' => 'Naranja', 'descripcion' => 'corregido', 'tamano' => 'Super Grande']]];
        $this->post(route('pedidos.personalizado.store'), $nuevo)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $reemplazo = Pedido::latest('id')->first();
        $this->assertSame([$pedido->id, 'Pendiente', 'pendiente'], [(int) $reemplazo->pedido_origen_id, $reemplazo->estado, $reemplazo->aprobacion]);
        $this->assertSame(['Cancelado', 'rechazado', 'Falta confirmar el color'], [$pedido->fresh()->estado, $pedido->fresh()->aprobacion, $pedido->fresh()->aprobacion_motivo]);
        $copia = $reemplazo->items()->sole()->producto;
        $this->assertNotNull($copia->imagen);
        $this->assertNotSame($producto->fresh()->imagen, $copia->imagen);
        Storage::disk('public')->assertExists(['productos/' . $copia->imagen, 'productos/' . $producto->fresh()->imagen]);

        // Solo una vez.
        $this->get('/pedidos')->assertSee('Se volvió a hacer: pedido Nº ' . $reemplazo->id)->assertDontSee('Volver a hacer el pedido');
        $this->get($rehacer)->assertSessionHas('error');
        $this->post(route('pedidos.personalizado.store'), $nuevo)->assertSessionHas('error');
        $this->assertSame(2, Pedido::count());
    }

    public function test_al_rehacer_con_errores_se_conserva_lo_corregido(): void
    {
        $pedido = $this->pedidoPersonalizado(['nombre_producto' => 'Dato Viejo']);
        $this->actingAs($this->admin)->post(route('pedidos.rechazar', $pedido), ['motivo' => 'no']);
        $this->actingAs($this->vendedor);
        $rehacer = route('pedidos.index', ['registrar' => 'personalizado', 'rehacer' => $pedido->id]);

        $this->from($rehacer)->followingRedirects()->post(route('pedidos.personalizado.store'), [
            'pedido_origen_id' => $pedido->id, 'cliente_id' => $pedido->cliente_id, 'fecha_entrega' => today()->addDays(4)->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 3.5,
            'productos' => [['nombre' => 'Dato Nuevo', 'cantidad' => 1, 'color' => 'Rojo', 'color_fondo' => 'Blanco', 'color_borde' => 'Naranja', 'descripcion' => '', 'tamano' => 'Pequeño']],
        ])->assertSee('value="Dato Nuevo"', false)->assertDontSee('value="Dato Viejo"', false)->assertSee('name="pedido_origen_id" value="' . $pedido->id . '"', false);
    }

    public function test_la_migracion_del_flujo_convierte_los_pedidos_anteriores(): void
    {
        $espera = $this->pedidoPersonalizado();
        $observado = $this->pedidoPersonalizado();
        $migracion = require database_path('migrations/2026_12_09_000001_flujo_aprobacion_pedidos.php');
        $migracion->down();
        $espera->update(['estado' => 'EnProceso']);
        $observado->update(['aprobacion' => 'observado', 'aprobacion_motivo' => 'm']);
        $migracion->up();

        $this->assertSame(['Pendiente', 'pendiente'], [$espera->fresh()->estado, $espera->fresh()->aprobacion]);
        $this->assertSame(['Cancelado', 'rechazado', 'm'], [$observado->fresh()->estado, $observado->fresh()->aprobacion, $observado->fresh()->aprobacion_motivo]);
    }

    public function test_en_un_definido_el_estado_lo_maneja_el_administrador_y_el_vendedor_solo_lo_ve(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 0]);
        $pedido = $this->crearPedido($this->cliente(), $p, 2);
        $facturar = e(route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id]));
        $this->registrarPedido(['cliente_id' => $pedido->cliente_id, 'fecha_entrega' => today()->addDay()->toDateString(), 'estado' => 'EnProceso', 'adelanto' => 10])
            ->assertSessionHasErrors('estado'); // el vendedor no elige "En proceso"

        // Vendedor: etiqueta y Cancelar; sin selector, sin Facturar y sin los botones del Administrador.
        $this->get('/pedidos')->assertSee('class="pedido-estado"', false)->assertSee('estado-Pendiente">Pendiente<', false)->assertSee('>Cancelar<', false)
            ->assertDontSee('name="estado" data-autosubmit', false)->assertDontSee('class="pedido-acciones"', false)->assertDontSee('>Emitir comprobante<', false);
        foreach (['aprobar', 'rechazar', 'entregar'] as $accion) {
            $this->post(route("pedidos.$accion", $pedido), ['motivo' => 'x'])->assertForbidden();
        }

        // Administrador: los tres botones, sin selector; Entregar deshabilitado hasta aprobar.
        $this->actingAs($this->admin);
        $this->get('/pedidos')->assertSee('class="pedido-acciones"', false)->assertDontSee('class="estado-tag', false)->assertSee('Guardar rechazo')->assertDontSee('name="estado" data-autosubmit', false)
            ->assertSee('>Aprobar<', false)->assertSee('>No aprobar<', false)->assertSee('disabled>Entregar<', false)
            ->assertDontSee(route('pedidos.cancelar', $pedido), false)->assertDontSee('>Emitir comprobante<', false);
        $this->patch(route('pedidos.cancelar', $pedido))->assertForbidden();
        $this->post(route('pedidos.entregar', $pedido))->assertSessionHas('error'); // primero se aprueba
        $this->post(route('pedidos.aprobar', $pedido))->assertSessionHas('ok');
        $this->post(route('pedidos.aprobar', $pedido))->assertSessionHas('error');
        $this->post(route('pedidos.entregar', $pedido))->assertSessionHas('error', fn ($m) => str_contains($m, 'No hay stock suficiente'));
        $this->assertSame(['EnProceso', 'aprobado'], [$pedido->fresh()->estado, $pedido->fresh()->aprobacion]);
        $this->assertSame(0, $p->fresh()->stock);
        $this->assertSame(0, InventarioIngreso::count());
        $this->get('/pedidos')->assertSee('✓ Aprobado')->assertSee('disabled>No aprobar<', false)
            ->assertSee(route('pedidos.entregar', $pedido), false)->assertSee('Ingresar faltante y entregar')
            ->assertSee('name="ingresar_faltante" value="1"', false)->assertSee('2x ' . $p->nombre);
        $this->post(route('pedidos.entregar', $pedido), ['ingresar_faltante' => '1'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'ingreso de 2 unidad(es)'));
        $this->assertDatabaseHas('inventario_ingresos', [
            'producto_id' => $p->id, 'usuario_id' => $this->admin->id, 'cantidad' => 2,
        ]);
        $this->assertSame([2, 1, $this->admin->id], [$p->fresh()->stock, InventarioIngreso::count(), $pedido->fresh()->listo_por]);
        $this->get('/pedidos')->assertSee('✓ Entregado')->assertSee('Entregó Admin Prueba')->assertDontSee('Listo automático por stock');
        $this->post(route('pedidos.entregar', $pedido), ['ingresar_faltante' => '1'])->assertSessionHas('error');
        $this->assertSame([2, 1], [$p->fresh()->stock, InventarioIngreso::count()]);
        $this->post(route('pedidos.rechazar', $pedido), ['motivo' => 'tarde'])->assertSessionHas('error'); // ya entregado
        $this->actingAs($this->vendedor)->get('/pedidos')->assertSee('estado-Listo">Listo<', false)->assertDontSee('Aprobó');

        // El vendedor ya puede facturar el pedido entregado por el Administrador.
        $this->actingAs($this->vendedor)->get('/pedidos')->assertSee('estado-Listo">Listo<', false)->assertDontSee('>Emitir comprobante<', false);
        $this->get('/ventas?modal_venta=pedido')->assertSee('href="' . $facturar . '"', false);

        // Listo tampoco se rechaza después del ingreso confirmado.
        $this->actingAs($this->admin)->post(route('pedidos.rechazar', $pedido), ['motivo' => 'x'])->assertSessionHas('error');
        $this->assertSame('Listo', $pedido->fresh()->estado);

        // Rechazado (desde Pendiente): botón marcado y quién lo hizo.
        $this->actingAs($this->vendedor);
        $otro = $this->crearPedido(Cliente::first(), $p, 2); // el stock ya está reservado: nace Pendiente
        $this->actingAs($this->admin)->post(route('pedidos.rechazar', $otro), ['motivo' => 'Duplicado'])->assertSessionHas('ok');
        $this->get('/pedidos')->assertSee('✓ Rechazado')->assertSee('Rechazó Admin Prueba')->assertSee('Duplicado')->assertSee('disabled>Aprobar<', false);
    }

    public function test_un_definido_rechazado_se_vuelve_a_hacer_una_sola_vez(): void
    {
        $p = $this->producto(['nombre' => 'Parche Repetido', 'precio' => 10, 'stock' => 0]);
        $primero = $this->crearPedido($this->cliente(), $p, 2);
        $this->get(route('pedidos.index', ['registrar' => 'definido', 'rehacer' => $primero->id]))->assertSessionHas('error'); // aún no está rechazado

        $this->actingAs($this->admin)->post(route('pedidos.rechazar', $primero), ['motivo' => 'Cliente sin confirmar'])->assertSessionHas('ok');
        $this->assertSame(['Cancelado', 'rechazado', 'Cliente sin confirmar'], [$primero->fresh()->estado, $primero->fresh()->aprobacion, $primero->fresh()->aprobacion_motivo]);

        $this->actingAs($this->vendedor);
        $this->get('/pedidos')->assertSee('estado-Rechazado">Rechazado<', false)->assertSee('Cliente sin confirmar')->assertSee('Volver a hacer el pedido');
        $destino = route('pedidos.index', ['registrar' => 'definido', 'rehacer' => $primero->id]);
        $this->get($destino)->assertOk()->assertSee('<option value="' . $p->id . '"', false)->assertSee('value="2" min="1"', false)->assertSee('corrige el rechazado Nº ' . $primero->id)->assertSee('name="pedido_origen_id" value="' . $primero->id . '"', false)
            ->assertSee('value="' . $primero->cliente_id . '" data-cliente-id', false)->assertSee('Parche Repetido');

        $datos = ['pedido_origen_id' => $primero->id, 'cliente_id' => $primero->cliente_id, 'fecha_entrega' => today()->addDays(4)->toDateString(), 'estado' => 'Pendiente', 'adelanto' => 10];
        $datos['productos'] = [['producto_id' => $p->id, 'cantidad' => 2]];
        $this->post('/pedidos', $datos)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $nuevo = Pedido::latest('id')->first();
        $this->assertSame([$primero->id, 'Pendiente'], [(int) $nuevo->pedido_origen_id, $nuevo->estado]);
        $this->get('/pedidos')->assertSee('Se volvió a hacer: pedido Nº ' . $nuevo->id)->assertDontSee('Volver a hacer el pedido');
        $this->get($destino)->assertSessionHas('error');
        $this->registrarPedido($datos)->assertSessionHas('error'); // solo una vez
        $this->assertSame(2, Pedido::count());
    }

    public function test_cancelar_un_definido_listo_pasa_a_listo_al_que_esperaba(): void
    {
        $p = $this->producto(['precio' => 10, 'stock' => 2]);
        $primero = $this->crearPedido($this->cliente(), $p, 2);
        $segundo = $this->crearPedido(Cliente::first(), $p, 2);

        $this->patch(route('pedidos.cancelar', $primero))->assertSessionHas('ok', fn ($m) => str_contains($m, 'Pasaron a Listo'));
        $this->assertSame(['Cancelado', 'Listo'], [$primero->fresh()->estado, $segundo->fresh()->estado]);
        $this->patch(route('pedidos.cancelar', $primero))->assertSessionHas('error');
    }

    public function test_el_vendedor_solo_puede_cancelar_un_personalizado(): void
    {
        $pedido = $this->pedidoPersonalizado();
        $this->aprobarYEntregar($pedido);

        $this->patch("/pedidos/{$pedido->id}/cancelar")->assertSessionHas('ok');
        $this->assertSame('Cancelado', $pedido->fresh()->estado_clave);
        $this->actingAs($this->admin)->get('/pedidos')->assertSee('<span class="pedido-traza">Cancelado</span>', false)->assertDontSee('class="estado-tag', false);
    }

    public function test_anular_la_venta_de_un_personalizado_no_devuelve_stock(): void
    {
        $pedido = $this->pedidoPersonalizado();
        $producto = $pedido->items->firstOrFail()->producto;
        $producto->update(['stock' => 4]);
        $this->aprobarYEntregar($pedido);
        $this->post("/ventas/pedido/{$pedido->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(4, $producto->fresh()->stock);

        $this->anularConAprobacion(Venta::firstOrFail());
        $this->assertSame(4, $producto->fresh()->stock); // no se descontó, no se devuelve
        $this->assertSame('Listo', $pedido->fresh()->estado);
    }

    // ---------- Inventario: reservado y disponible ----------
    public function test_inventario_muestra_reservado_y_disponible_segun_los_pedidos(): void
    {
        $p = $this->producto(['codigo' => 'RES1', 'nombre' => 'Parche Inventario', 'precio' => 10, 'stock' => 10]);
        $fila = fn () => $this->get('/inventario?buscar=RES1')->assertOk();

        // El buscador del inventario (en los filtros, no el general del sistema) busca por código y por nombre.
        $this->producto(['codigo' => 'OTR9', 'nombre' => 'Gorra Otra', 'stock' => 3]);
        $this->get('/inventario')->assertSee('id="buscar-inventario"', false)->assertSee('form="inventario-filtros"', false)->assertSee('id="inventario-filtros"', false)->assertDontSee('data-global-search', false);
        $this->get('/inventario?buscar=RES1')->assertSee('value="RES1"', false)
            ->assertViewHas('productos', fn ($l) => $l->getCollection()->pluck('codigo')->all() === ['RES1']);
        $this->get('/inventario?buscar=parche%20inventario')
            ->assertViewHas('productos', fn ($l) => $l->getCollection()->pluck('codigo')->all() === ['RES1']);

        // Un pedido Listo reserva 4: stock 10, disponible 6.
        $pedido = $this->crearPedido($this->cliente(['nombre' => 'Luis Reserva']), $p, 4);
        $this->assertSame('Listo', $pedido->estado);
        $fila()->assertSee('Reservado')->assertSee('Disponible')
            ->assertSee('Pedido Nº ' . $pedido->id . ' · Luis Reserva (4 u.)')
            ->assertSeeInOrder(['<strong>10</strong>', '4', '<strong>6</strong>'], false);

        // Al cancelarlo, las 4 vuelven a estar disponibles (el stock nunca bajó).
        $this->patch("/pedidos/{$pedido->id}/cancelar")->assertSessionHas('ok');
        $fila()->assertSeeInOrder(['<strong>10</strong>', '0', '<strong>10</strong>'], false);
        $this->assertSame(10, $p->fresh()->stock);

        // Si se vende, ahí sí baja el stock y termina la reserva.
        $otro = $this->crearPedido($this->cliente(['documento' => '99999']), $p, 3);
        $this->post("/ventas/pedido/{$otro->id}", ['saldo_cobrado' => 1])->assertSessionHasNoErrors();
        $this->assertSame(7, $p->fresh()->stock);
        $fila()->assertSeeInOrder(['<strong>7</strong>', '0', '<strong>7</strong>'], false);
    }
}
