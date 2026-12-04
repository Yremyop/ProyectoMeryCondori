<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RecuperarPasswordController;
use App\Http\Controllers\BusquedaController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VentaController;
use Illuminate\Support\Facades\Route;

// --- Acceso ---
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

    // Recuperación de contraseña por correo (solo Administrador).
    Route::post('/password/olvido', [RecuperarPasswordController::class, 'enviar'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/password/restablecer/{token}', [RecuperarPasswordController::class, 'mostrar'])->name('password.reset');
    Route::post('/password/restablecer', [RecuperarPasswordController::class, 'restablecer'])->middleware('throttle:10,1')->name('password.update');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// --- Módulos (usuario autenticado) ---
// Cada ruta exige un permiso de config/permisos.php (middleware "permiso:<módulo>.<acción>"); sin él responde 403.
Route::middleware(['auth', 'activo', 'throttle:app'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->middleware('permiso:dashboard.ver')->name('dashboard');

    // Cuenta propia: cualquier usuario autenticado cambia su contraseña.
    Route::get('/cuenta/password', [CuentaController::class, 'editarPassword'])->name('cuenta.password');
    Route::put('/cuenta/password', [CuentaController::class, 'actualizarPassword'])->name('cuenta.password.update');

    Route::middleware('permiso:buscar.ver')->group(function () {
        Route::get('/buscar/sugerencias', [BusquedaController::class, 'sugerencias'])->name('buscar.sugerencias');
        Route::get('/buscar', [BusquedaController::class, 'index'])->name('buscar');
    });

    // --- Catálogo ---
    Route::resource('productos', ProductoController::class)->only(['index', 'show'])->middleware('permiso:catalogo.ver');
    Route::resource('productos', ProductoController::class)->only(['store'])->middleware('permiso:catalogo.registrar');
    Route::resource('productos', ProductoController::class)->only(['edit', 'update', 'destroy'])->middleware('permiso:catalogo.editar');
    Route::post('/productos/{producto}/precio', [ProductoController::class, 'cambiarPrecio'])->middleware('permiso:catalogo.editar')->name('productos.precio');

    // --- Clientes ---
    Route::resource('clientes', ClienteController::class)->only(['index'])->middleware('permiso:clientes.ver');
    Route::resource('clientes', ClienteController::class)->only(['store'])->middleware('permiso:clientes.registrar');
    Route::resource('clientes', ClienteController::class)->only(['edit', 'update', 'destroy'])->middleware('permiso:clientes.editar');

    // --- Inventario ---
    Route::get('/inventario', [InventarioController::class, 'index'])->middleware('permiso:inventario.ver')->name('inventario.index');
    Route::middleware('permiso:inventario.registrar')->group(function () {
        Route::post('/inventario/ingresos', [InventarioController::class, 'ingresarVarios'])->name('inventario.ingresos.bulk.store');
        Route::post('/inventario/{producto}/ingresos', [InventarioController::class, 'ingresar'])->name('inventario.ingresos.store');
    });
    Route::post('/inventario/{producto}/ajustar', [InventarioController::class, 'ajustar'])->middleware('permiso:inventario.editar')->name('inventario.ajustar');

    // --- Pedidos ---
    Route::get('/pedidos', [PedidoController::class, 'index'])->middleware('permiso:pedidos.ver')->name('pedidos.index');
    Route::middleware('permiso:pedidos.registrar')->group(function () {
        Route::post('/pedidos', [PedidoController::class, 'store'])->name('pedidos.store');
        Route::post('/pedidos/personalizado', [PedidoController::class, 'storePersonalizado'])->name('pedidos.personalizado.store');
        Route::post('/pedidos/{pedido}/rehacer', [PedidoController::class, 'rehacer'])->name('pedidos.rehacer');
        Route::post('/pedidos/carrito', [PedidoController::class, 'agregar'])->name('pedidos.carrito.agregar');
        Route::patch('/pedidos/carrito/{indice}', [PedidoController::class, 'actualizarCarrito'])->whereNumber('indice')->name('pedidos.carrito.actualizar');
        Route::delete('/pedidos/carrito/{indice}', [PedidoController::class, 'quitar'])->whereNumber('indice')->name('pedidos.carrito.quitar');
    });
    Route::patch('/pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->middleware('permiso:pedidos.editar')->name('pedidos.cancelar');
    Route::middleware('permiso:pedidos.aprobar')->group(function () {
        Route::post('/pedidos/{pedido}/aprobar', [PedidoController::class, 'aprobar'])->name('pedidos.aprobar');
        Route::post('/pedidos/{pedido}/rechazar', [PedidoController::class, 'rechazar'])->name('pedidos.rechazar');
        Route::post('/pedidos/{pedido}/entregar', [PedidoController::class, 'entregar'])->name('pedidos.entregar');
    });

    // --- Ventas ---
    Route::middleware('permiso:ventas.ver')->group(function () {
        Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
        Route::get('/ventas/historial.pdf', [VentaController::class, 'pdf'])->name('ventas.pdf');
        Route::get('/ventas/{venta}/factura', [FacturaController::class, 'show'])->name('facturas.show');
        Route::get('/ventas/{venta}/factura.pdf', [FacturaController::class, 'pdf'])->name('facturas.pdf');
    });
    Route::middleware('permiso:ventas.registrar')->group(function () {
        Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
        Route::post('/ventas/carrito', [VentaController::class, 'agregar'])->name('ventas.carrito.agregar');
        Route::patch('/ventas/carrito/{indice}', [VentaController::class, 'actualizarCarrito'])->whereNumber('indice')->name('ventas.carrito.actualizar');
        Route::delete('/ventas/carrito/{indice}', [VentaController::class, 'quitar'])->whereNumber('indice')->name('ventas.carrito.quitar');
        Route::post('/ventas/pedido/{pedido}', [VentaController::class, 'venderPedido'])->name('ventas.pedido');
        Route::post('/ventas/pedido/{pedido}/item', [VentaController::class, 'agregarItemPedido'])->name('ventas.pedido.item');
    });
    Route::post('/ventas/{venta}/solicitar-anulacion', [VentaController::class, 'solicitarAnulacion'])->middleware('permiso:ventas.editar')->name('ventas.anulacion.solicitar');
    Route::middleware('permiso:ventas.anular')->group(function () {
        Route::post('/ventas/{venta}/anular', [VentaController::class, 'anular'])->name('ventas.anular');
        Route::post('/ventas/{venta}/rechazar-anulacion', [VentaController::class, 'rechazarAnulacion'])->name('ventas.anulacion.rechazar');
    });

    // --- Reportes ---
    Route::get('/reportes', [ReporteController::class, 'index'])->middleware('permiso:reportes.ver')->name('reportes.index');

    // --- Usuarios ---
    Route::get('/usuarios', [UsuarioController::class, 'index'])->middleware('permiso:usuarios.ver')->name('usuarios.index');
    Route::post('/usuarios', [UsuarioController::class, 'store'])->middleware('permiso:usuarios.registrar')->name('usuarios.store');
    Route::middleware('permiso:usuarios.editar')->group(function () {
        Route::patch('/usuarios/{usuario}/correo', [UsuarioController::class, 'actualizarCorreo'])->name('usuarios.correo');
        Route::post('/usuarios/{usuario}/password', [UsuarioController::class, 'restablecerPassword'])->name('usuarios.password');
        Route::patch('/usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])->name('usuarios.estado');
        Route::patch('/usuarios/{usuario}/rol', [UsuarioController::class, 'cambiarRol'])->name('usuarios.rol');
    });
});
