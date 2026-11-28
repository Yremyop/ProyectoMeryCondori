<?php

namespace App\Http\Middleware;

use App\Models\LogSeguridad;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/** Uso en rutas: ->middleware('permiso:clientes.editar'). La matriz vive en config/permisos.php. */
class PermisoRequerido
{
    public function handle(Request $request, Closure $next, string $permiso): Response
    {
        if (!Gate::allows($permiso)) {
            LogSeguridad::registrar('acceso_no_autorizado', "Acceso denegado a {$request->path()} (requiere {$permiso})");
            abort(403, 'No tienes permiso para realizar esta acción.');
        }

        return $next($request);
    }
}
