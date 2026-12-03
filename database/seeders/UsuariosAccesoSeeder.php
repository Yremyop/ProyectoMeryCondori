<?php

namespace Database\Seeders;

use App\Models\InventarioIngreso;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use LogicException;

class UsuariosAccesoSeeder extends Seeder
{
    public function run(): void
    {
        $usuarios = [
            [
                'usuario' => 'mery.admin',
                'nombre' => 'Mery Condori Mamani',
                'password' => 'admin123',
                'rol' => 'Administrador',
            ],
            [
                'usuario' => 'sandra.vendedor',
                'nombre' => 'Sandra Condori',
                'password' => 'vendedor123',
                'rol' => 'Vendedor',
            ],
        ];

        $rolesDesconocidos = array_diff(array_column($usuarios, 'rol'), Usuario::ROLES);
        if ($rolesDesconocidos !== []) {
            throw new LogicException('Roles no definidos en Usuario::ROLES: ' . implode(', ', $rolesDesconocidos));
        }

        $this->limpiarCuentasAnteriores();

        // Rol retirado: sus cuentas se conservan (tienen historial de ingresos) pero ya no pueden entrar.
        Usuario::where('rol', 'Almacenero')->update(['estado' => 'Inactivo']);

        foreach ($usuarios as $datos) {
            $usuario = $datos['usuario'];
            $nombre = $datos['nombre'];
            unset($datos['usuario']);
            unset($datos['nombre']);
            if (!Usuario::where('usuario', $usuario)->exists()) {
                $datos['nombre'] = $nombre;
            }
            Usuario::updateOrCreate(['usuario' => $usuario], $datos + ['estado' => 'Activo']);
        }

        // Correo y celular de recuperación del Administrador, desde el .env (ADMIN_CORREO_RECUPERACION, ADMIN_CELULAR_RECUPERACION).
        $recuperacion = array_filter([
            'correo_recuperacion' => config('auth.recuperacion_admin.correo'),
            'celular_recuperacion' => config('auth.recuperacion_admin.celular'),
        ]);
        if ($recuperacion !== []) {
            Usuario::where('usuario', 'mery.admin')->update($recuperacion);
        }

        $this->call(LimpiarUsuariosPruebaSeeder::class);
    }

    private function limpiarCuentasAnteriores(): void
    {
        $anteriores = Usuario::where('usuario', 'merycondorim97')->get();

        foreach ($anteriores as $anterior) {
            $tieneVentas = Venta::where('usuario_id', $anterior->id)->exists();
            $tieneIngresos = InventarioIngreso::where('usuario_id', $anterior->id)->exists();

            if ($tieneVentas || $tieneIngresos) {
                $anterior->update([
                    'usuario' => $this->usuarioArchivado($anterior),
                    'password' => Str::random(64),
                    'estado' => 'Inactivo',
                ]);
                continue;
            }

            $anterior->delete();
        }
    }

    private function usuarioArchivado(Usuario $usuario): string
    {
        $base = 'archivado-' . $usuario->id;
        $nombre = $base;
        for ($sufijo = 2; Usuario::where('usuario', $nombre)->whereKeyNot($usuario->id)->exists(); $sufijo++) {
            $nombre = $base . '-' . $sufijo;
        }

        return $nombre;
    }
}
