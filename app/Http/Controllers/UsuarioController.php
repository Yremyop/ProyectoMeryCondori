<?php

namespace App\Http\Controllers;

use App\Models\LogSeguridad;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UsuarioController extends Controller
{
    public function index()
    {
        return view('usuarios.index', ['usuarios' => Usuario::orderBy('nombre')->get()]);
    }

    public function store(Request $request)
    {
        $request->merge(['usuario' => strtolower(trim((string) $request->input('usuario')))]);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'usuario' => ['required', 'regex:/^[a-z0-9._-]+$/', 'min:3', 'max:50', 'unique:usuarios,usuario'],
            'password' => ['required', 'string', 'min:8'],
            'rol' => ['required', Rule::in(Usuario::ROLES)],
        ], [
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'usuario.unique' => 'Ya existe ese nombre de usuario.',
            'usuario.regex' => 'El usuario solo puede tener letras, números, punto, guion y guion bajo (sin espacios ni @). Ej.: sandra.vendedor',
        ]);

        Usuario::create($datos + ['estado' => 'Activo']); // la contraseña se cifra por el cast "hashed"

        return redirect()->route('usuarios.index')->with('ok', 'Usuario creado correctamente.');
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
        $usuario->update(['rol' => $rol]);

        return back()->with('ok', 'Rol del usuario actualizado.');
    }
}
