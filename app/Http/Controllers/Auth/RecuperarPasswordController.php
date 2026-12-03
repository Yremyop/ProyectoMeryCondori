<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LogSeguridad;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * Recuperación de contraseña por correo para las cuentas activas que lo tengan (las demás se la piden al administrador).
 * La respuesta es la misma exista o no el usuario, para no revelar qué cuentas existen.
 */
class RecuperarPasswordController extends Controller
{
    private const RESPUESTA = 'Si el usuario tiene un correo de recuperación registrado, le enviamos un enlace para crear una nueva contraseña. Revisa tu bandeja de entrada y la carpeta de spam.';

    public function enviar(Request $request)
    {
        $datos = $request->validate(
            ['usuario_recuperacion' => ['required', 'string', 'max:50']],
            ['usuario_recuperacion.required' => 'Ingresa tu nombre de usuario.']
        );
        $nombre = strtolower(trim($datos['usuario_recuperacion']));
        $usuario = Usuario::where('usuario', $nombre)->first();

        if ($usuario?->puedeRecuperarPorCorreo()) {
            try {
                $estado = Password::sendResetLink(['usuario' => $usuario->usuario]);
            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', 'No se pudo enviar el correo de recuperación. Revisa la configuración de correo del sistema (MAIL_* en .env).');
            }
            LogSeguridad::registrar('recuperacion_solicitada', "Enlace de recuperación para $nombre ($estado) desde " . $request->ip());
        } else {
            LogSeguridad::registrar('recuperacion_rechazada', "Recuperación pedida para $nombre (cuenta inexistente, inactiva o sin correo) desde " . $request->ip());
        }

        return back()->with('ok', self::RESPUESTA);
    }

    public function mostrar(Request $request, string $token)
    {
        return view('auth.restablecer', ['token' => $token, 'usuario' => (string) $request->query('usuario', '')]);
    }

    public function restablecer(Request $request)
    {
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'usuario' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required' => 'Ingresa la nueva contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
        ]);
        $nombre = strtolower(trim($datos['usuario']));

        $estado = Password::reset(
            ['usuario' => $nombre, 'token' => $datos['token'], 'password' => $datos['password']],
            function (Usuario $usuario, string $password) {
                // Doble control: aunque el token sea válido, la cuenta debe seguir activa y con correo.
                abort_unless($usuario->puedeRecuperarPorCorreo(), 403);
                $usuario->forceFill(['password' => $password])->save();
            }
        );

        if ($estado !== Password::PASSWORD_RESET) {
            return back()->withInput(['usuario' => $nombre])
                ->with('error', 'El enlace no es válido o ya venció. Pide uno nuevo desde "¿Olvidaste tu contraseña?".');
        }

        LogSeguridad::registrar('password_recuperado', "Contraseña restablecida por correo para $nombre desde " . $request->ip());

        return redirect()->route('login')->with('ok', 'Tu contraseña se restableció. Ya puedes ingresar con la nueva.');
    }
}
