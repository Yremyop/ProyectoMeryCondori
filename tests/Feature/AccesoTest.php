<?php

namespace Tests\Feature;

use App\Models\LogSeguridad;
use App\Models\InventarioIngreso;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitado_es_enviado_al_login(): void
    {
        foreach (['/', '/clientes', '/ventas', '/reportes', '/usuarios'] as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
    }

    public function test_login_correcto_y_cabeceras_de_seguridad(): void
    {
        $this->admin();
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy');

        $this->post('/login', ['usuario' => 'ADMIN', 'password' => 'admin12345'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_login_incorrecto_mensaje_generico_y_bitacora(): void
    {
        $this->admin();
        $this->post('/login', ['usuario' => 'admin', 'password' => 'mala'])
            ->assertSessionHasErrors(['usuario' => 'Usuario o contraseña incorrectos.']);
        $this->get('/login')->assertOk()
            ->assertSee('<dialog class="app-dialog feedback-dialog"', false)
            ->assertSee('data-feedback-modal', false)
            ->assertSee('Usuario o contraseña incorrectos.');
        $this->assertGuest();
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'login_fallido']);
    }

    public function test_usuario_inactivo_no_puede_entrar(): void
    {
        $this->admin(['estado' => 'Inactivo']);
        $this->post('/login', ['usuario' => 'admin', 'password' => 'admin12345'])->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_usuario_desactivado_pierde_la_sesion_abierta(): void
    {
        $vendedor = $this->vendedor();
        $this->actingAs($vendedor)->get('/')->assertOk();

        $vendedor->update(['estado' => 'Inactivo']);
        $this->get('/clientes')->assertRedirect(route('login'))->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_falla_de_base_en_login_no_cuenta_como_intento_fallido(): void
    {
        Schema::drop('usuarios');

        $this->post('/login', ['usuario' => 'admin', 'password' => 'admin12345'])->assertStatus(500);
        $this->assertDatabaseMissing('log_seguridad', ['tipo_evento' => 'login_fallido']);
        $this->assertSame(0, RateLimiter::attempts('login:admin|127.0.0.1'));
    }

    public function test_bloqueo_tras_cinco_intentos_fallidos(): void
    {
        $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['usuario' => 'admin', 'password' => 'mala']);
        }
        // Aun con la contraseña correcta, la cuenta sigue bloqueada.
        $this->post('/login', ['usuario' => 'admin', 'password' => 'admin12345'])->assertSessionHasErrors('usuario');
        $this->assertGuest();
        $this->assertTrue(LogSeguridad::where('tipo_evento', 'fuerza_bruta_bloqueo')->exists());
    }

    public function test_contrasena_en_texto_plano_no_rompe_el_login(): void
    {
        \DB::table('usuarios')->insert(['nombre' => 'Legacy', 'usuario' => 'legacy', 'password' => 'admin123', 'rol' => 'Vendedor', 'estado' => 'Activo']);
        $this->post('/login', ['usuario' => 'legacy', 'password' => 'admin123'])->assertSessionHasErrors('usuario');

        $this->artisan('usuarios:hashear-legacy')->assertSuccessful();
        $this->post('/login', ['usuario' => 'legacy', 'password' => 'admin123'])->assertRedirect(route('dashboard'));
    }

    public function test_logout_requiere_post_y_cierra_sesion(): void
    {
        $this->actingAs($this->admin());
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_vendedor_no_accede_a_reportes_ni_usuarios_y_solo_lee_catalogo_e_inventario(): void
    {
        $this->actingAs($this->vendedor());
        foreach (['/reportes', '/usuarios'] as $ruta) {
            $this->get($ruta)->assertForbidden();
        }
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'acceso_no_autorizado']);

        // Catálogo e inventario en solo lectura; los clientes los gestiona el Vendedor.
        $p = $this->producto();
        $c = $this->cliente();
        $this->get('/')->assertOk()->assertDontSee('Reportes')->assertDontSee('Usuarios');
        $this->get('/productos')->assertOk()->assertDontSee('Nuevo producto');
        $this->get('/inventario')->assertOk()->assertDontSee('Modificar stock y precio');
        $this->get('/clientes')->assertOk()->assertSee('Nuevo Cliente')->assertSee('Eliminar');
        $this->post('/productos', ['nombre' => 'X'])->assertForbidden();
        $this->get("/productos/{$p->id}/edit")->assertForbidden();
        $this->put("/productos/{$p->id}", ['nombre' => 'X'])->assertForbidden();
        $this->delete("/productos/{$p->id}")->assertForbidden();
        $this->post("/inventario/{$p->id}/ajustar", ['stock' => 5, 'precio' => 1])->assertForbidden();
        $this->assertTrue($p->fresh()->activo);
        $this->assertSame(20, $p->fresh()->stock);
        $this->assertNotNull($c->fresh());
    }

    public function test_admin_abre_alta_de_producto_en_ventana_modal(): void
    {
        $this->actingAs($this->admin());
        $this->producto(['stock' => 0, 'stock_minimo' => 1]);

        $this->get('/productos')->assertOk()
            ->assertSee('Nuevo producto')
            ->assertSee('<dialog class="app-dialog" id="producto-modal"', false)
            ->assertSee('data-product-modal-open', false)
            ->assertDontSee('Nueva venta')
            ->assertDontSee('chip-alert', false);
    }

    public function test_busqueda_ofrece_nuevo_producto_y_oculta_acciones_generales(): void
    {
        $this->actingAs($this->admin());
        $this->producto(['stock' => 0, 'stock_minimo' => 1]);

        $this->get('/buscar?q=Parche')->assertOk()
            ->assertSee('Nuevo producto')
            ->assertSee(route('productos.index', ['nuevo' => 1]), false)
            ->assertDontSee('Nueva venta')
            ->assertDontSee('chip-alert', false);

        $this->get('/productos?nuevo=1')->assertOk()
            ->assertSee('data-open-on-load', false);
    }

    public function test_acciones_superiores_se_separan_por_modulo(): void
    {
        $this->actingAs($this->vendedor());

        $this->get('/')->assertOk()
            ->assertDontSee('<span>Producto definido</span>', false)
            ->assertDontSee('<span>Producto personalizado</span>', false)
            ->assertDontSee('Venta directa')
            ->assertDontSee('Ventas por pedido');

        $this->get('/ventas?modal_venta=directa')->assertOk()
            ->assertSee('<dialog class="app-dialog" id="venta-directa-modal"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('data-cliente-search', false)
            ->assertSee('name="productos[0][producto_id]"', false)
            ->assertSee('Guardar y emitir comprobante')
            ->assertSee('Venta directa')
            ->assertSee('Ventas por pedido')
            ->assertDontSee('<span>Producto definido</span>', false)
            ->assertDontSee('<span>Producto personalizado</span>', false);

        $this->get('/ventas?modal_venta=pedido')->assertOk()
            ->assertSee('<dialog class="app-dialog venta-pedido-dialog" id="venta-pedido-modal"', false)
            ->assertSee('data-open-on-load', false)
            ->assertSee('Ventas por pedido')
            ->assertDontSee('<span>Producto definido</span>', false)
            ->assertDontSee('<span>Producto personalizado</span>', false);

        $this->get('/pedidos')->assertOk()
            ->assertSee('<span>Producto definido</span>', false)
            ->assertSee('<span>Producto personalizado</span>', false)
            ->assertSee(route('pedidos.index', ['registrar' => 'definido']), false)
            ->assertSee(route('pedidos.index', ['registrar' => 'personalizado']), false)
            ->assertDontSee('Venta directa')
            ->assertDontSee('Ventas por pedido');
    }

    public function test_pagina_de_ventas_muestra_solo_el_historial(): void
    {
        $this->actingAs($this->vendedor());

        $this->get('/ventas')->assertOk()
            ->assertSee('Historial de ventas')
            ->assertSee('Venta directa')
            ->assertSee('Ventas por pedido')
            ->assertSee(route('ventas.index', ['modal_venta' => 'directa']), false)
            ->assertSee(route('ventas.index', ['modal_venta' => 'pedido']), false)
            ->assertDontSee('<span>Producto definido</span>', false)
            ->assertDontSee('<span>Producto personalizado</span>', false)
            ->assertDontSee('Agregar productos')
            ->assertDontSee('Carrito de venta')
            ->assertDontSee('Añadir al carrito')
            ->assertDontSee('Pedidos listos para vender');
    }

    public function test_inventario_no_muestra_columna_para_modificar_stock(): void
    {
        $this->actingAs($this->admin());
        $this->producto();

        $this->get('/inventario')->assertOk()
            ->assertDontSee('Modificar stock y precio')
            ->assertDontSee('name="stock"', false)
            ->assertDontSee('name="precio"', false);
    }

    /** Matriz de config/permisos.php: cada ruta responde 403 al rol sin permiso y nunca da error 500 al que sí lo tiene. */
    public function test_matriz_de_permisos_por_rol(): void
    {
        $admin = $this->admin();
        $vendedor = $this->vendedor();
        $p = $this->producto();
        $c = $this->cliente();
        $venta = \App\Models\Venta::create(['cliente_id' => $c->id, 'usuario_id' => $admin->id, 'fecha' => today(), 'total' => 10]);
        $pedido = \App\Models\Pedido::create([
            'cliente_id' => $c->id, 'diseno' => 'x', 'fecha_entrega' => today()->addDay(),
            'adelanto' => 5, 'total_pedido' => 10, 'estado' => 'Pendiente',
        ]);
        $otro = Usuario::create(['nombre' => 'Otro', 'usuario' => 'otro', 'password' => 'otro12345', 'rol' => 'Vendedor', 'estado' => 'Activo']);

        $A = 'Administrador';
        $V = 'Vendedor';
        $casos = [
            ['get', '/', [$A, $V]], ['get', '/buscar?q=a', [$A, $V]], ['get', '/buscar/sugerencias?q=a', [$A, $V]],
            ['get', '/productos', [$A, $V]], ['get', "/productos/{$p->id}", [$A, $V]],
            ['post', '/productos', [$A]], ['get', "/productos/{$p->id}/edit", [$A]], ['put', "/productos/{$p->id}", [$A]],
            ['get', '/clientes', [$A, $V]], ['get', "/clientes/{$c->id}/historial", [$A, $V]], ['post', '/clientes', [$V]],
            ['get', "/clientes/{$c->id}/edit", [$V]], ['put', "/clientes/{$c->id}", [$V]],
            ['get', '/inventario', [$A, $V]], ['post', '/inventario/ingresos', [$A]],
            ['post', "/inventario/{$p->id}/ingresos", [$A]], ['post', "/inventario/{$p->id}/ajustar", [$A]], ['post', "/productos/{$p->id}/precio", [$A]],
            ['get', '/pedidos', [$A, $V]], ['post', '/pedidos', [$V]], ['post', '/pedidos/personalizado', [$V]],
            ['post', "/pedidos/{$pedido->id}/aprobar", [$A]],
            ['post', "/pedidos/{$pedido->id}/rechazar", [$A]], ['post', "/pedidos/{$pedido->id}/entregar", [$A]],
            ['patch', "/pedidos/{$pedido->id}/cancelar", [$V]],
            ['get', '/ventas', [$A, $V]], ['get', '/ventas/historial.pdf', [$A, $V]],
            ['get', "/ventas/{$venta->id}/comprobante", [$A, $V]], ['get', "/ventas/{$venta->id}/comprobante.pdf", [$A, $V]],
            ['post', '/ventas', [$V]], ['post', '/ventas/carrito', [$V]], ['post', "/ventas/pedido/{$pedido->id}", [$V]],
            ['get', '/reportes', [$A]],
            ['get', '/usuarios', [$A]], ['post', '/usuarios', [$A]],
            ['patch', "/usuarios/{$otro->id}/estado", [$A]], ['patch', "/usuarios/{$otro->id}/rol", [$A]], ['patch', "/usuarios/{$otro->id}/correo", [$A]],
            // Acciones destructivas al final: no afectan a las rutas anteriores.
            ['post', "/ventas/{$venta->id}/solicitar-anulacion", [$V]], ['post', "/ventas/{$venta->id}/rechazar-anulacion", [$A]],
            ['post', "/ventas/{$venta->id}/anular", [$A]],
            ['delete', "/productos/{$p->id}", [$A]], ['delete', "/clientes/{$c->id}", [$V]],
        ];

        foreach ($casos as [$metodo, $url, $permitidos]) {
            foreach ([$admin, $vendedor] as $usuario) {
                $respuesta = $this->actingAs($usuario)->call($metodo, $url);
                if (in_array($usuario->rol, $permitidos, true)) {
                    $this->assertNotSame(403, $respuesta->getStatusCode(), "{$usuario->rol} debería poder {$metodo} {$url}");
                    $this->assertLessThan(500, $respuesta->getStatusCode(), "{$metodo} {$url} dio error de servidor para {$usuario->rol}");
                } else {
                    $this->assertSame(403, $respuesta->getStatusCode(), "{$usuario->rol} no debería poder {$metodo} {$url}");
                }
            }
        }
    }

    public function test_menu_y_botones_se_ajustan_al_rol(): void
    {
        $this->producto();
        $this->cliente();

        $this->actingAs($this->admin());
        $this->get('/')->assertOk()->assertSee('Reportes')->assertSee('Usuarios')->assertDontSee('Nueva venta')->assertDontSee('Nuevo cliente');
        $this->get('/clientes')->assertOk()->assertDontSee('Nuevo Cliente')->assertDontSee('Eliminar')->assertDontSee('Editar');
        $this->get('/pedidos?registrar=definido')->assertOk()->assertDontSee('<span>Producto definido</span>', false)->assertDontSee('id="pedido-modal"', false);
        $this->get('/ventas?modal_venta=directa')->assertOk()->assertDontSee('id="venta-directa-modal"', false)->assertDontSee('Venta directa');
        $this->get('/productos')->assertOk()->assertSee('Nuevo producto');
        $this->get('/inventario')->assertOk()->assertSee('Ingresar productos');

        $this->actingAs($this->vendedor());
        $this->get('/')->assertOk()->assertDontSee('Reportes')->assertDontSee('Usuarios')->assertSee('href="' . route('ventas.index') . '"', false);
        $this->get('/productos')->assertOk()->assertDontSee('Nuevo producto')->assertDontSee('Editar');
        $this->get('/inventario')->assertOk()->assertDontSee('Ingresar productos');
        $this->get('/pedidos')->assertOk()->assertSee('<span>Producto definido</span>', false);
        $this->get('/ventas')->assertOk()->assertSee('Venta directa');
    }

    public function test_el_vendedor_vende_y_el_stock_baja_sin_poder_editar_inventario(): void
    {
        $producto = $this->producto(['precio' => 10, 'stock' => 10]);
        $this->actingAs($this->vendedor());

        $this->post("/inventario/{$producto->id}/ajustar", ['stock' => 99, 'precio' => 1])->assertForbidden();
        $this->post('/ventas', [
            'cliente_id' => $this->cliente()->id,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => 3]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(7, $producto->fresh()->stock);
        $this->assertEquals(10.0, $producto->fresh()->precio);
    }

    public function test_cuenta_con_rol_retirado_no_puede_entrar_ni_conservar_la_sesion(): void
    {
        $almacenero = Usuario::create([
            'nombre' => 'Almacenero Antiguo', 'usuario' => 'almacenero',
            'password' => 'almacenero123', 'rol' => 'Almacenero', 'estado' => 'Activo',
        ]);

        $this->post('/login', ['usuario' => 'almacenero', 'password' => 'almacenero123'])
            ->assertSessionHasErrors();
        $this->assertGuest();

        $this->actingAs($almacenero)->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($almacenero->activo());
    }
    public function test_seed_usuarios_crea_administrador_y_vendedor_y_desactiva_al_almacenero(): void
    {
        $rhay = Usuario::create([
            'nombre' => 'Rhay', 'usuario' => 'rhay',
            'password' => 'almacen123', 'rol' => 'Almacenero', 'estado' => 'Activo',
        ]);

        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);
        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);

        $this->assertSame(3, Usuario::count()); // la cuenta de Rhay se conserva (historial) pero queda inactiva
        $this->assertSame(2, Usuario::where('estado', 'Activo')->count());
        $this->assertDatabaseHas('usuarios', ['id' => $rhay->id, 'estado' => 'Inactivo']);
        $this->assertTrue(Hash::check('admin123', Usuario::where('usuario', 'mery.admin')->value('password')));
        $this->assertTrue(Hash::check('vendedor123', Usuario::where('usuario', 'sandra.vendedor')->value('password')));
        $this->post('/login', ['usuario' => 'rhay', 'password' => 'almacen123'])->assertSessionHasErrors();
        $this->assertGuest();
        $this->post('/login', ['usuario' => 'sandra.vendedor', 'password' => 'vendedor123'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_seed_no_crea_la_cuenta_del_almacenero(): void
    {
        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);

        $this->assertSame(2, Usuario::count());
        $this->assertDatabaseMissing('usuarios', ['usuario' => 'rhay']);
        $this->assertSame(0, Usuario::where('rol', 'Almacenero')->count());
    }
    public function test_seed_limpia_cuenta_legacy_sin_historial(): void
    {
        $usuario = Usuario::create([
            'nombre' => 'Mery Legacy', 'usuario' => 'merycondorim97',
            'password' => 'clave-existente', 'rol' => 'Vendedor', 'estado' => 'Activo',
        ]);

        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);

        $this->assertDatabaseMissing('usuarios', ['id' => $usuario->id]);
        $this->assertSame(2, Usuario::count());
    }

    public function test_seed_archiva_cuenta_legacy_con_ventas_para_preservar_el_historial(): void
    {
        $usuario = Usuario::create([
            'nombre' => 'Mery Legacy', 'usuario' => 'merycondorim97',
            'password' => 'clave-existente', 'rol' => 'Almacenero', 'estado' => 'Activo',
        ]);
        $venta = \App\Models\Venta::create([
            'cliente_id' => $this->cliente()->id,
            'usuario_id' => $usuario->id,
            'fecha' => today(),
            'total' => 10,
        ]);

        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);

        $this->assertDatabaseHas('ventas', ['id' => $venta->id, 'usuario_id' => $usuario->id]);
        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'usuario' => 'archivado-' . $usuario->id, 'estado' => 'Inactivo']);
    }

    public function test_seed_elimina_usuarios_de_prueba_inactivos_y_conserva_las_cuentas_reales(): void
    {
        foreach ([
            ['José Fernández', 'vendedor', 'Vendedor'],
            ['Juan Pérez', 'vendedor2', 'Vendedor'],
            ['Mery Condori Mamani', 'admin', 'Administrador'],
        ] as [$nombre, $usuario, $rol]) {
            Usuario::create([
                'nombre' => $nombre, 'usuario' => $usuario,
                'password' => 'prueba123', 'rol' => $rol, 'estado' => 'Inactivo',
            ]);
        }

        foreach ([
            ['Mery Condori Mamani', 'mery.admin', 'Administrador'],
            ['Rhay', 'rhay', 'Almacenero'],
            ['Sandra Condori', 'sandra.vendedor', 'Vendedor'],
        ] as [$nombre, $usuario, $rol]) {
            Usuario::create([
                'nombre' => $nombre, 'usuario' => $usuario,
                'password' => 'acceso123', 'rol' => $rol, 'estado' => 'Activo',
            ]);
        }

        $this->seed(\Database\Seeders\LimpiarUsuariosPruebaSeeder::class);

        foreach (['vendedor', 'vendedor2', 'admin'] as $usuario) {
            $this->assertDatabaseMissing('usuarios', ['usuario' => $usuario]);
        }
        foreach (['mery.admin', 'rhay', 'sandra.vendedor'] as $usuario) {
            $this->assertDatabaseHas('usuarios', ['usuario' => $usuario, 'estado' => 'Activo']);
        }

        $this->actingAs(Usuario::where('usuario', 'mery.admin')->firstOrFail())
            ->get('/usuarios')->assertOk()
            ->assertDontSee('vendedor2')
            ->assertDontSee('">vendedor</td>', false)
            ->assertDontSee('">admin</td>', false);
    }

    public function test_seed_reasigna_ventas_a_sandra_y_elimina_usuarios_de_prueba(): void
    {
        $usuario = Usuario::create([
            'nombre' => 'José Fernández', 'usuario' => 'vendedor',
            'password' => 'prueba123', 'rol' => 'Vendedor', 'estado' => 'Inactivo',
        ]);
        $sandra = Usuario::create([
            'nombre' => 'Sandra Condori', 'usuario' => 'sandra.vendedor',
            'password' => 'acceso123', 'rol' => 'Vendedor', 'estado' => 'Activo',
        ]);
        $venta = \App\Models\Venta::create([
            'cliente_id' => $this->cliente()->id,
            'usuario_id' => $usuario->id,
            'fecha' => today(),
            'total' => 10,
        ]);

        app(\Database\Seeders\LimpiarUsuariosPruebaSeeder::class)->run();

        $this->assertDatabaseMissing('usuarios', ['id' => $usuario->id]);
        $this->assertDatabaseHas('ventas', ['id' => $venta->id, 'usuario_id' => $sandra->id]);
    }

    public function test_seed_no_elimina_usuarios_si_falta_la_cuenta_destino_de_ventas(): void
    {
        $usuario = Usuario::create([
            'nombre' => 'José Fernández', 'usuario' => 'vendedor',
            'password' => 'prueba123', 'rol' => 'Vendedor', 'estado' => 'Inactivo',
        ]);
        $venta = \App\Models\Venta::create([
            'cliente_id' => $this->cliente()->id,
            'usuario_id' => $usuario->id,
            'fecha' => today(),
            'total' => 10,
        ]);

        try {
            app(\Database\Seeders\LimpiarUsuariosPruebaSeeder::class)->run();
            $this->fail('El seeder debía detenerse sin la cuenta activa de Sandra.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('sandra.vendedor', $exception->getMessage());
        }

        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'estado' => 'Inactivo']);
        $this->assertDatabaseHas('ventas', ['id' => $venta->id, 'usuario_id' => $usuario->id]);
    }

    public function test_peticion_sin_csrf_es_rechazada(): void
    {
        $this->actingAs($this->admin());
        // Laravel omite la verificación CSRF cuando el entorno es "testing"; se activa para esta prueba.
        $this->app['env'] = 'local';

        $this->post('/clientes', ['nombre' => 'X', 'documento' => '1'])->assertStatus(419);
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'csrf_invalido']);
        $this->assertDatabaseMissing('clientes', ['nombre' => 'X']);
    }

    // ---------- Acceso solo con nombre de usuario y gestión de contraseñas ----------
    public function test_las_cuentas_de_acceso_usan_nombre_de_usuario_sin_correo(): void
    {
        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);

        $this->assertSame(['mery.admin', 'sandra.vendedor'], Usuario::orderBy('id')->pluck('usuario')->all());
        $this->assertSame(0, Usuario::where('usuario', 'like', '%@%')->count());
        $this->assertFalse(Schema::hasColumn('usuarios', 'email'));
        $this->assertTrue(Hash::check('admin123', Usuario::where('usuario', 'mery.admin')->value('password')));
        $this->assertTrue(Hash::check('vendedor123', Usuario::where('usuario', 'sandra.vendedor')->value('password')));

        $this->post('/login', ['usuario' => 'mery.admin', 'password' => 'admin123'])->assertRedirect(route('dashboard'));
        $this->get('/')->assertOk()->assertSee('mery.admin')->assertDontSee('@gmail');
    }

    public function test_la_migracion_renombra_las_cuentas_que_usaban_correo_y_conserva_su_historial(): void
    {
        $mery = Usuario::create(['nombre' => 'Mery', 'usuario' => 'merycondorim971@gmail.com', 'password' => 'admin123', 'rol' => 'Administrador', 'estado' => 'Activo']);
        $sandra = Usuario::create(['nombre' => 'Sandra', 'usuario' => 'sandralh.condori.2005@gmail.com', 'password' => 'vendedor123', 'rol' => 'Vendedor', 'estado' => 'Activo']);
        $otro = Usuario::create(['nombre' => 'Otro', 'usuario' => 'rhay778@gmail.com', 'password' => 'x', 'rol' => 'Vendedor', 'estado' => 'Inactivo']);
        $venta = \App\Models\Venta::create(['cliente_id' => $this->cliente()->id, 'usuario_id' => $sandra->id, 'fecha' => today(), 'total' => 10]);

        (require database_path('migrations/2026_12_03_000001_usuarios_sin_correo.php'))->up();

        $this->assertSame('mery.admin', $mery->fresh()->usuario);
        $this->assertSame('sandra.vendedor', $sandra->fresh()->usuario);
        $this->assertSame('rhay778', $otro->fresh()->usuario);
        $this->assertSame($sandra->id, $venta->fresh()->usuario_id); // mismo registro: el historial se mantiene
        $this->post('/login', ['usuario' => 'sandra.vendedor', 'password' => 'vendedor123'])->assertRedirect(route('dashboard'));
    }

    public function test_login_muestra_aviso_para_recuperar_la_clave_con_el_administrador(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('¿Olvidaste tu contraseña?')
            ->assertSee('data-abrir-dialogo="olvido-modal"', false)
            ->assertSee('solicita al administrador el restablecimiento de tu clave')
            ->assertSee('<label for="usuario">Usuario</label>', false)
            ->assertSee('action="' . route('password.email') . '"', false)
            ->assertDontSee('type="email"', false) // el acceso sigue siendo solo con nombre de usuario
            ->assertDontSee('name="email"', false);
    }

    public function test_el_login_permite_mostrar_u_ocultar_la_contrasena(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('<input type="password" id="password" name="password"', false)
            ->assertSee('<button type="button" class="campo-clave-ojo" data-ver-clave="password"', false);
    }

    // ---------- Recuperación de contraseña del Administrador por correo ----------
    public function test_el_administrador_recupera_su_contrasena_con_un_enlace_a_su_correo(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $admin = $this->admin(['correo_recuperacion' => 'admin.recuperacion@example.com', 'password' => 'clave-vieja-1']);

        $this->post(route('password.email'), ['usuario_recuperacion' => ' ADMIN '])
            ->assertRedirect()->assertSessionHas('ok');
        $token = null;
        \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\RestablecerPassword::class,
            function ($n, $canales, $notificable) use (&$token) {
                $token = $n->token;
                $correo = $n->toMail($notificable);
                $this->assertStringContainsString(route('password.reset', ['token' => $n->token, 'usuario' => 'admin']), $correo->actionUrl);
                return $notificable->routeNotificationFor('mail') === 'admin.recuperacion@example.com';
            });
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'recuperacion_solicitada']);

        $this->get(route('password.reset', ['token' => $token, 'usuario' => 'admin']))->assertOk()
            ->assertSee('Restablecer contraseña')->assertSee('value="admin"', false);

        $enviar = fn (array $d) => $this->post(route('password.update'), $d + ['usuario' => 'admin']);
        $enviar(['token' => $token, 'password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $enviar(['token' => 'token-falso', 'password' => 'clave-nueva-9', 'password_confirmation' => 'clave-nueva-9'])->assertSessionHas('error');
        $this->assertTrue(Hash::check('clave-vieja-1', $admin->fresh()->password));

        $enviar(['token' => $token, 'password' => 'clave-nueva-9', 'password_confirmation' => 'clave-nueva-9'])
            ->assertRedirect(route('login'))->assertSessionHas('ok');
        $this->assertTrue(Hash::check('clave-nueva-9', $admin->fresh()->password));
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'password_recuperado']);

        // El enlace solo sirve una vez; con la nueva clave entra al sistema.
        $enviar(['token' => $token, 'password' => 'otra-clave-1', 'password_confirmation' => 'otra-clave-1'])->assertSessionHas('error');
        $this->post('/login', ['usuario' => 'admin', 'password' => 'clave-nueva-9'])->assertRedirect(route('dashboard'));
    }

    public function test_la_recuperacion_aplica_a_quien_tiene_correo_y_no_revela_usuarios(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $conCorreo = $this->vendedor(['correo_recuperacion' => 'vendedor@example.com']);
        $sinCorreo = $this->admin();
        $inactivo = $this->vendedor(['usuario' => 'baja', 'estado' => 'Inactivo', 'correo_recuperacion' => 'baja@example.com']);

        $respuestas = [];
        foreach (['vend', 'admin', 'baja', 'no.existe'] as $usuario) {
            $respuestas[] = $this->post(route('password.email'), ['usuario_recuperacion' => $usuario])->assertSessionHas('ok')->getSession()->get('ok');
        }
        $this->assertCount(1, array_unique($respuestas)); // misma respuesta: no revela qué cuentas existen
        \Illuminate\Support\Facades\Notification::assertSentTo($conCorreo, \App\Notifications\RestablecerPassword::class);
        \Illuminate\Support\Facades\Notification::assertNotSentTo([$sinCorreo, $inactivo], \App\Notifications\RestablecerPassword::class);
        $this->post(route('password.email'), [])->assertSessionHasErrors('usuario_recuperacion');
    }

    public function test_el_correo_es_obligatorio_para_administradores_y_opcional_para_vendedores(): void
    {
        $admin = $this->admin(['password' => 'admin12345']);
        $this->actingAs($admin);
        $this->get('/usuarios')->assertOk()->assertSee('Falta correo')->assertSee('id="nuevo-correo"', false);

        $datos = ['nombre' => 'Luis Rojas', 'usuario' => 'luis.rojas', 'password' => 'rojas.2026', 'password_confirmation' => 'rojas.2026', 'rol' => 'Administrador'];
        $this->post('/usuarios', $datos)->assertSessionHasErrors('correo_recuperacion');
        $this->post('/usuarios', $datos + ['correo_recuperacion' => 'no-es-correo'])->assertSessionHasErrors('correo_recuperacion');
        $this->post('/usuarios', $datos + ['correo_recuperacion' => ' Luis@Example.com '])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('usuarios', ['usuario' => 'luis.rojas', 'correo_recuperacion' => 'luis@example.com']);
        $this->post('/usuarios', ['usuario' => 'otro.rojas', 'correo_recuperacion' => 'luis@example.com'] + $datos)->assertSessionHasErrors('correo_recuperacion');
        $this->post('/usuarios', ['usuario' => 'ana.rojas', 'rol' => 'Vendedor'] + $datos)->assertSessionHasNoErrors();
        $ana = Usuario::where('usuario', 'ana.rojas')->first();
        $this->assertNull($ana->correo_recuperacion);

        // No puede pasar a Administrador sin correo.
        $this->patch(route('usuarios.rol', $ana), ['rol' => 'Administrador'])->assertSessionHas('error');
        $this->assertSame('Vendedor', $ana->fresh()->rol);
        $this->patch(route('usuarios.correo', $ana), ['correo_recuperacion' => 'ana@example.com'])->assertSessionHas('ok');
        $this->patch(route('usuarios.rol', $ana), ['rol' => 'Administrador'])->assertSessionHas('ok');
        // Ya siendo administradora no puede quedarse sin correo.
        $this->patch(route('usuarios.correo', $ana), ['correo_recuperacion' => ''])->assertSessionHasErrors('correo_recuperacion');

        // El correo propio exige la contraseña actual.
        $this->patch(route('usuarios.correo', $admin), ['correo_recuperacion' => 'mio@example.com'])->assertSessionHasErrors('password_actual');
        $this->patch(route('usuarios.correo', $admin), ['correo_recuperacion' => 'mio@example.com', 'password_actual' => 'equivocada'])->assertSessionHasErrors('password_actual');
        $this->assertNull($admin->fresh()->correo_recuperacion);
        $this->patch(route('usuarios.correo', $admin), ['correo_recuperacion' => 'mio@example.com', 'password_actual' => 'admin12345'])->assertSessionHas('ok');
        $this->assertSame('mio@example.com', $admin->fresh()->correo_recuperacion);
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'correo_recuperacion_actualizado']);
    }

    public function test_la_migracion_completa_el_correo_de_mery_desde_el_env_sin_pisar_datos(): void
    {
        $mery = $this->admin(['usuario' => 'mery.admin']);
        $migracion = require database_path('migrations/2026_12_06_000001_correo_recuperacion_admin_principal.php');
        config(['auth.recuperacion_admin' => ['correo' => 'mery@example.com', 'celular' => '70001234']]);
        $migracion->up();
        $this->assertSame(['mery@example.com', '70001234'], [$mery->fresh()->correo_recuperacion, $mery->fresh()->celular_recuperacion]);
        config(['auth.recuperacion_admin' => ['correo' => 'otro@example.com', 'celular' => null]]);
        $migracion->up();
        $this->assertSame('mery@example.com', $mery->fresh()->correo_recuperacion);
    }

    public function test_comando_guarda_los_datos_de_recuperacion_sin_tocar_la_contrasena(): void
    {
        $admin = $this->admin(['password' => 'admin12345']);
        $this->artisan('usuarios:recuperacion', ['usuario' => 'admin', '--correo' => 'correo@example.com', '--celular' => '7000-1234'])
            ->assertSuccessful();
        $admin->refresh();
        $this->assertSame(['correo@example.com', '70001234'], [$admin->correo_recuperacion, $admin->celular_recuperacion]);
        $this->assertTrue(Hash::check('admin12345', $admin->password));

        $this->artisan('usuarios:recuperacion', ['usuario' => 'admin', '--celular' => '12345'])->assertFailed();
        $this->artisan('usuarios:recuperacion', ['usuario' => 'admin', '--correo' => 'no-es-correo'])->assertFailed();
        $this->artisan('usuarios:recuperacion', ['usuario' => 'no.existe', '--correo' => 'a@b.com'])->assertFailed();

        // El seeder toma los datos del .env (config auth.recuperacion_admin) para mery.admin.
        config(['auth.recuperacion_admin' => ['correo' => 'mery@example.com', 'celular' => '70001234']]);
        $this->seed(\Database\Seeders\UsuariosAccesoSeeder::class);
        $mery = Usuario::where('usuario', 'mery.admin')->first();
        $this->assertSame(['mery@example.com', '70001234'], [$mery->correo_recuperacion, $mery->celular_recuperacion]);
        $this->assertArrayNotHasKey('correo_recuperacion', $mery->toArray()); // no se expone al serializar
    }

    public function test_cualquier_usuario_cambia_su_propia_contrasena(): void
    {
        $vendedor = $this->vendedor(['password' => 'clave-vieja-1']);
        $this->actingAs($vendedor);

        $this->get(route('cuenta.password'))->assertOk()->assertSee('Contraseña actual')->assertSee('Confirmar nueva contraseña');
        $this->get('/')->assertDontSee(route('cuenta.password'), false); // el enlace de la barra lateral está oculto; la ruta sigue activa

        $enviar = fn (array $d) => $this->put(route('cuenta.password.update'), $d);
        $enviar(['password_actual' => 'incorrecta', 'password' => 'clave-nueva-1', 'password_confirmation' => 'clave-nueva-1'])->assertSessionHasErrors('password_actual');
        $enviar(['password_actual' => 'clave-vieja-1', 'password' => 'clave-nueva-1', 'password_confirmation' => 'otra-cosa'])->assertSessionHasErrors('password');
        $enviar(['password_actual' => 'clave-vieja-1', 'password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $enviar(['password_actual' => 'clave-vieja-1', 'password' => 'clave-vieja-1', 'password_confirmation' => 'clave-vieja-1'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('clave-vieja-1', $vendedor->fresh()->password));

        $enviar(['password_actual' => 'clave-vieja-1', 'password' => 'clave-nueva-1', 'password_confirmation' => 'clave-nueva-1'])->assertSessionHas('ok');
        $this->assertTrue(Hash::check('clave-nueva-1', $vendedor->fresh()->password));
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'cambio_password']);

        $this->post('/logout');
        $this->post('/login', ['usuario' => 'vend', 'password' => 'clave-nueva-1'])->assertRedirect(route('dashboard'));
    }

    public function test_el_administrador_restablece_la_contrasena_de_otro_usuario(): void
    {
        $admin = $this->admin();
        $vendedor = $this->vendedor();

        $this->actingAs($vendedor)->post(route('usuarios.password', $admin), ['password' => 'x1234567', 'password_confirmation' => 'x1234567'])->assertForbidden();

        $this->actingAs($admin);
        $this->get('/usuarios')->assertOk()->assertSee('Restablecer contraseña')->assertSee(route('usuarios.password', $vendedor), false);
        $this->post(route('usuarios.password', $vendedor), ['password' => 'nueva-clave-9', 'password_confirmation' => 'otra'])->assertSessionHasErrors('password');
        $this->post(route('usuarios.password', $admin), ['password' => 'nueva-clave-9', 'password_confirmation' => 'nueva-clave-9'])->assertSessionHas('error');
        $this->post(route('usuarios.password', $vendedor), ['password' => 'nueva-clave-9', 'password_confirmation' => 'nueva-clave-9'])->assertSessionHas('ok');

        $this->assertTrue(Hash::check('nueva-clave-9', $vendedor->fresh()->password));
        $this->assertDatabaseHas('log_seguridad', ['tipo_evento' => 'password_restablecido']);
        $this->post('/logout');
        $this->post('/login', ['usuario' => 'vend', 'password' => 'nueva-clave-9'])->assertRedirect(route('dashboard'));
    }

    public function test_el_nombre_de_usuario_acepta_punto_y_rechaza_correos(): void
    {
        $this->actingAs($this->admin());
        $base = ['nombre' => 'Nuevo Vendedor', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', 'rol' => 'Vendedor'];

        $this->post('/usuarios', $base + ['usuario' => 'nuevo@correo.com'])->assertSessionHasErrors('usuario');
        $this->post('/usuarios', $base + ['usuario' => 'juan.vendedor'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('usuarios', ['usuario' => 'juan.vendedor']);
    }
}
