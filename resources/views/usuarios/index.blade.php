@extends('layouts.app')
@section('titulo', 'Usuarios')
@section('nav', 'usuarios')
@section('sub', 'Administración de accesos al sistema (solo Administrador)')

@section('contenido')
<div class="grid grid-2">

  <div class="card card-flush">
    <div class="card-head">
      <h2>Usuarios del sistema</h2>
      <span class="chip">{{ $usuarios->count() }} usuario(s)</span>
    </div>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Nombre</th>
            <th>Usuario</th>
            <th>Rol</th>
            <th>Estado</th>
            <th class="nowrap">Acciones</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($usuarios as $u)
          @php $esActivo = $u->activo(); $esYo = $u->id === auth()->id(); @endphp
          <tr>
            <td>
              <strong>{{ $u->nombre }}</strong>
              @if ($esYo)<span class="muted" style="font-size:11.5px;"> · tú</span>@endif
            </td>
            <td class="muted">{{ $u->usuario }}</td>
            <td class="muted">{{ $u->rol }}</td>
            <td><span class="stock-badge {{ $esActivo ? 'stock-ok' : 'stock-low' }}">{{ $u->estado }}</span></td>
            <td class="nowrap">
              <div class="row-actions">
                <form method="POST" action="{{ route('usuarios.estado', $u) }}">
                  @csrf @method('PATCH')
                  <button type="submit" class="btn btn-outline btn-small{{ $esYo ? ' is-disabled' : '' }}"
                          @if ($esYo) disabled title="No puedes desactivar tu propio usuario" @endif
                          @if ($esActivo && !$esYo) data-confirm="¿Desactivar el acceso de {{ $u->nombre }}?" @endif>
                    {{ $esActivo ? 'Desactivar' : 'Activar' }}
                  </button>
                </form>
                @unless ($esYo)
                <form method="POST" action="{{ route('usuarios.rol', $u) }}">
                  @csrf @method('PATCH')
                  <select name="rol" aria-label="Rol de {{ $u->nombre }}">
                    @foreach (\App\Models\Usuario::ROLES as $rol)
                    <option value="{{ $rol }}" {{ $u->rol === $rol ? 'selected' : '' }}>{{ $rol }}</option>
                    @endforeach
                  </select>
                  <button type="submit" class="btn btn-outline btn-small">Cambiar rol</button>
                </form>
                <button type="button" class="btn btn-outline btn-small" data-abrir-dialogo="restablecer-modal"
                        data-accion="{{ route('usuarios.password', $u) }}" data-etiqueta="{{ $u->nombre }} ({{ $u->usuario }})">Restablecer contraseña</button>
                @endunless
              </div>
            </td>
          </tr>
          @empty
          <tr class="table-empty"><td colspan="5">No hay usuarios registrados.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <div class="modal-form">
    <h3>Nuevo usuario</h3>
    <form method="POST" action="{{ route('usuarios.store') }}">
      @csrf
      <div class="field"><label>Nombre</label><input type="text" name="nombre" value="{{ old('nombre') }}" required></div>
      <div class="field">
        <label>Usuario</label>
        <input type="text" name="usuario" value="{{ old('usuario') }}" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\-]+" placeholder="sandra.vendedor" autocapitalize="none" required>
        <div class="hint">Con este nombre inicia sesión. Letras, números, punto, guion o guion bajo; sin espacios.</div>
      </div>
      <div class="field">
        <label>Contraseña</label>
        <input type="password" name="password" minlength="8" required>
        <div class="hint">Mínimo 8 caracteres. Se guarda cifrada con bcrypt.</div>
      </div>
      <div class="field">
        <label>Rol</label>
        <select name="rol">
          @foreach (\App\Models\Usuario::ROLES as $rol)
          <option value="{{ $rol }}">{{ $rol }}</option>
          @endforeach
        </select>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block">Crear usuario</button>
      </div>
    </form>
  </div>

</div>

<dialog class="app-dialog" id="restablecer-modal" aria-labelledby="restablecer-titulo">
  <div class="app-dialog-head">
    <h3 id="restablecer-titulo">Restablecer contraseña</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  <form method="POST" action="">
    @csrf
    <p class="hint" style="margin:0 0 12px;">Nueva contraseña para <strong data-dialogo-etiqueta></strong>. Comunícasela al usuario.</p>
    <div class="field">
      <label for="restablecer-password">Nueva contraseña</label>
      <input id="restablecer-password" type="password" name="password" minlength="8" autocomplete="new-password" required>
      <div class="hint">Mínimo 8 caracteres. Se guarda cifrada con bcrypt.</div>
    </div>
    <div class="field">
      <label for="restablecer-confirmacion">Confirmar contraseña</label>
      <input id="restablecer-confirmacion" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Guardar contraseña</button>
    </div>
  </form>
</dialog>
@endsection
