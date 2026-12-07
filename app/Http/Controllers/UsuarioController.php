<?php

namespace App\Http\Controllers;

use App\Models\LogSeguridad;
use App\Models\Usuario;
use App\Support\Correo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UsuarioController extends Controller
{
    public function index()
    {
        return view('usuarios.index', ['usuarios' => Usuario::orderBy('nombre')->paginate(15)]);
    }

    public function store(Request $request)
    {
        $request->merge(['usuario' => strtolower(trim((string) $request->input('usuario')))]);
        $this->normalizarCorreo($request);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', 'regex:/^\S+( \S+)+$/u'], // nombre y apellido
            'usuario' => ['required', 'regex:/^[a-z0-9._-]+$/', 'min:3', 'max:50', 'unique:usuarios,usuario'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'rol' => ['required', Rule::in(Usuario::ROLES)],
            'correo_recuperacion' => ['nullable', 'required_if:rol,Administrador', 'string', 'max:150', 'email:rfc', 'regex:' . Correo::REGEX, 'unique:usuarios,correo_recuperacion'],
        ], self::MENSAJES_CORREO + [
            'correo_recuperacion.required_if' => 'Los administradores deben registrar un correo electrónico.',
            'nombre.regex' => 'Escribe al menos un nombre y un apellido, separados por un solo espacio. Ej.: Sandra Condori.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
            'usuario.unique' => 'Ya existe ese nombre de usuario.',
            'usuario.regex' => 'El usuario solo puede tener letras, números, punto, guion y guion bajo (sin espacios ni @). Ej.: sandra.vendedor',
        ]);

        Usuario::create($datos + ['estado' => 'Activo']); // la contraseña se cifra por el cast "hashed"

        return redirect()->route('usuarios.index')->with('ok', 'Usuario creado correctamente.');
    }

    private const MENSAJES_CORREO = [
        'correo_recuperacion.email' => Correo::MENSAJE,
        'correo_recuperacion.regex' => Correo::MENSAJE,
        'correo_recuperacion.max' => 'El correo no puede pasar de 150 caracteres.',
        'correo_recuperacion.unique' => 'Ese correo ya está registrado en otra cuenta.',
    ];

    private function normalizarCorreo(Request $request): void
    {
        $request->merge(['correo_recuperacion' => Correo::normalizar((string) $request->input('correo_recuperacion'))]);
    }

    /** Correo de recuperación de una cuenta existente: obligatorio para administradores, opcional para el resto. */
    public function actualizarCorreo(Request $request, Usuario $usuario)
    {
        $this->normalizarCorreo($request);
        $reglas = ['correo_recuperacion' => [...Correo::reglas($usuario->esAdmin()),
            Rule::unique('usuarios', 'correo_recuperacion')->ignore($usuario->id)]];
        // Cambiar el correo propio pide la contraseña: una sesión olvidada abierta no basta para desviar la recuperación.
        if ($usuario->id === $request->user()->id) {
            $reglas['password_actual'] = ['required', 'current_password'];
        }
        $datos = $request->validate($reglas, self::MENSAJES_CORREO + [
            'correo_recuperacion.required' => 'Los administradores deben registrar un correo electrónico.',
            'password_actual.required' => 'Escribe tu contraseña actual.',
            'password_actual.current_password' => 'La contraseña actual no es correcta.',
        ]);

        $usuario->update(['correo_recuperacion' => $datos['correo_recuperacion'] ?? null]);
        LogSeguridad::registrar('correo_recuperacion_actualizado', "{$request->user()->usuario} actualizó el correo de recuperación de {$usuario->usuario}");

        return back()->with('ok', "Correo de recuperación de {$usuario->nombre} actualizado.");
    }

    /** Solo Administrador: asigna una nueva contraseña a otro usuario (la que el administrador decida). */
    public function restablecerPassword(Request $request, Usuario $usuario)
    {
        if ($usuario->id === $request->user()->id) {
            return back()->with('error', 'Para tu propia cuenta usa "Cambiar contraseña" en tu perfil.');
        }
        $datos = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la contraseña.',
        ]);

        $usuario->update(['password' => $datos['password']]); // se cifra por el cast "hashed"
        LogSeguridad::registrar('password_restablecido', "{$request->user()->usuario} restableció la contraseña de {$usuario->usuario}");

        return back()->with('ok', "Contraseña de {$usuario->nombre} restablecida. Comunícale su nueva contraseña.");
    }

    public function cambiarEstado(Request $request, Usuario $usuario)
    {
        if ($usuario->id === $request->user()->id) {
            return back()->with('error', 'No puedes desactivar tu propia cuenta.');
        }
        $usuario->update(['estado' => $usuario->estado === 'Activo' ? 'Inactivo' : 'Activo']);

        return back()->with('ok', 'Estado del usuario actualizado.');
    }

    public function cambiarRol(Request $request, Usuario $usuario)
    {
        if ($usuario->id === $request->user()->id) {
            return back()->with('error', 'No puedes cambiar tu propio rol.');
        }
        $rol = $request->exists('rol')
            ? $request->validate(['rol' => ['required', Rule::in(Usuario::ROLES)]])['rol']
            : ($usuario->esAdmin() ? 'Vendedor' : 'Administrador');
        if ($rol === 'Administrador' && !$usuario->esAdmin() && blank($usuario->correo_recuperacion)) {
            return back()->with('error', "Antes de hacer administrador a {$usuario->nombre}, registra su correo electrónico con el botón \"Correo\".");
        }
        $usuario->update(['rol' => $rol]);

        return back()->with('ok', 'Rol del usuario actualizado.');
    }
}
