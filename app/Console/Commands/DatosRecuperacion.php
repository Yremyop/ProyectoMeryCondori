<?php

namespace App\Console\Commands;

use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Guarda el correo y el celular de recuperación de una cuenta sin tocar su contraseña. */
class DatosRecuperacion extends Command
{
    protected $signature = 'usuarios:recuperacion {usuario} {--correo=} {--celular=}';
    protected $description = 'Registra el correo y/o celular de recuperación de un usuario (ej.: mery.admin)';

    public function handle(): int
    {
        $usuario = Usuario::where('usuario', strtolower(trim($this->argument('usuario'))))->first();
        if (!$usuario) {
            $this->error('No existe el usuario ' . $this->argument('usuario') . '.');
            return self::FAILURE;
        }

        $datos = array_filter([
            'correo_recuperacion' => $this->option('correo') ? trim($this->option('correo')) : null,
            'celular_recuperacion' => $this->option('celular') ? preg_replace('/[\s-]+/', '', $this->option('celular')) : null,
        ]);
        if ($datos === []) {
            $this->error('Indica --correo y/o --celular.');
            return self::FAILURE;
        }

        $v = Validator::make($datos, [
            'correo_recuperacion' => ['sometimes', 'email', 'max:150'],
            'celular_recuperacion' => ['sometimes', 'regex:/^[67]\d{7}$/'],
        ], ['celular_recuperacion.regex' => 'El celular debe tener 8 dígitos, de 60000000 a 79999999.']);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        $usuario->update($datos);
        $this->info("Datos de recuperación guardados para {$usuario->usuario}.");
        if (!$usuario->esAdmin()) {
            $this->warn('Ojo: la recuperación por correo solo funciona para cuentas de Administrador.');
        }

        return self::SUCCESS;
    }
}
