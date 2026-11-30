<?php

namespace App\Http\Controllers;

use App\Models\LogSeguridad;
use Illuminate\Http\Request;

/** Cuenta del usuario autenticado: cambio de su propia contraseña. */
class CuentaController extends Controller
{
    public function editarPassword()
    {
        return view('cuenta.password');
    }

    public function actualizarPassword(Request $request)
    {
        $datos = $request->validate([
            'password_actual' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:password_actual'],
        ], [
            'password_actual.required' => 'Ingresa tu contraseña actual.',
            'password_actual.current_password' => 'La contraseña actual no es correcta.',
            'password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
            'password.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ]);

        $request->user()->update(['password' => $datos['password']]); // se cifra por el cast "hashed"
        $request->session()->regenerate();
        LogSeguridad::registrar('cambio_password', "{$request->user()->usuario} cambió su contraseña");

        return redirect()->route('cuenta.password')->with('ok', 'Tu contraseña se cambió correctamente.');
    }
}
