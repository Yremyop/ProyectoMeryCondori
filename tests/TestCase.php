<?php

namespace Tests;

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Protección: las pruebas borran la base; si no es la SQLite en memoria, se detienen antes de tocar MySQL. */
    public function createApplication()
    {
        $app = parent::createApplication();
        $conexion = $app['config']['database.default'];
        if ($conexion !== 'sqlite' || $app['config']["database.connections.{$conexion}.database"] !== ':memory:') {
            throw new \RuntimeException('Las pruebas deben usar SQLite en memoria (phpunit.xml) y están usando "'
                . $conexion . '". Se detienen para no borrar datos reales.');
        }

        return $app;
    }

    protected function admin(array $extra = []): Usuario
    {
        return Usuario::create($extra + ['nombre' => 'Admin Prueba', 'usuario' => 'admin', 'password' => 'admin12345', 'rol' => 'Administrador', 'estado' => 'Activo']);
    }

    protected function vendedor(array $extra = []): Usuario
    {
        return Usuario::create($extra + ['nombre' => 'Vendedor Prueba', 'usuario' => 'vend', 'password' => 'vend12345', 'rol' => 'Vendedor', 'estado' => 'Activo']);
    }

    protected function cliente(array $extra = []): Cliente
    {
        return Cliente::create($extra + ['nombre' => 'Cliente Uno', 'documento' => '1234567', 'telefono' => '70000000']);
    }

    protected function producto(array $extra = []): Producto
    {
        return Producto::create($extra + [
            'codigo' => 'P' . random_int(1000, 9999), 'nombre' => 'Parche Prueba', 'categoria' => 'Parches Personalizados',
            'color' => 'Rojo', 'precio' => 10, 'stock' => 20,
        ]);
    }
}
