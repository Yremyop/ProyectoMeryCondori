@extends('layouts.app')
@section('titulo', 'Usuarios')
@section('nav', 'usuarios')
@section('sub', 'Administración de accesos al sistema (solo Administrador)')

@section('contenido')
<div class="card card-flush">
  <div class="card-head">
    <h2>Usuarios del sistema</h2>
    <span class="chip">{{ $usuarios->total() }} usuario(s)</span>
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
          <td class="muted">
            {{ $u->usuario }}
            @if ($u->correo_recuperacion)<div style="font-size:11.5px;">{{ $u->correo_recuperacion }}</div>
            @elseif ($u->esAdmin())<div><span class="chip chip-warn">Falta correo</span></div>@endif
          </td>
          <td class="muted">{{ $u->rol }}</td>
          <td><span class="stock-badge {{ $esActivo ? 'stock-ok' : 'stock-low' }}">{{ $u->estado }}</span></td>
          <td class="nowrap">
            <div class="row-actions row-actions-linea">
              <button type="button" class="btn btn-outline btn-small" data-abrir-dialogo="correo-modal-{{ $u->id }}">Correo</button>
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
  {{ $usuarios->links('partials.paginacion') }}
</div>

@can('usuarios.registrar')
@php $reabrirNuevo = $errors->any() && old('_formulario') === 'nuevo-usuario'; @endphp
<dialog class="app-dialog" id="usuario-modal" aria-labelledby="usuario-modal-title" data-limpiar-al-cerrar
        @if ($reabrirNuevo) data-open-on-load @endif>
  <div class="app-dialog-head">
    <h3 id="usuario-modal-title">Nuevo usuario</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  <form method="POST" action="{{ route('usuarios.store') }}">
    @csrf
    <input type="hidden" name="_formulario" value="nuevo-usuario">
    <input type="hidden" name="_clave_propia" value="{{ $reabrirNuevo ? old('_clave_propia') : '' }}">
    <div class="field">
      <label for="nuevo-nombre">Nombre</label>
      <input id="nuevo-nombre" type="text" name="nombre" value="{{ old('nombre') }}" maxlength="120" placeholder="Nombre y apellido" autocomplete="off" required>
      <div class="field-error" data-error-nombre hidden>Escribe al menos un nombre y un apellido, separados por un solo espacio.</div>
    </div>
    <div class="field">
      <label for="nuevo-usuario">Usuario</label>
      <input id="nuevo-usuario" type="text" name="usuario" value="{{ old('usuario') }}" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\-]+" placeholder="sandra.vendedor" autocapitalize="none" autocomplete="off" required>
      <div class="hint">Con este nombre inicia sesión. Letras, números, punto, guion o guion bajo; sin espacios. Se completa a partir del nombre y puedes cambiarlo.</div>
    </div>
    <div class="field">
      <label for="nuevo-password">Contraseña</label>
      <div class="campo-clave">
        <input id="nuevo-password" type="password" name="password" minlength="8" autocomplete="new-password" autocapitalize="none" spellcheck="false" required>
        <button type="button" class="campo-clave-ojo" data-ver-clave="nuevo-password" aria-label="Mostrar contraseña" title="Mostrar u ocultar" aria-pressed="false">{{ icono('ojo', 17) }}{{ icono('ojo_cerrado', 17) }}</button>
      </div>
      <div class="hint">Mínimo 8 caracteres. Se guarda cifrada con bcrypt. Se sugiere apellido.año y puedes cambiarla.</div>
    </div>
    <div class="field">
      <label for="nuevo-password-confirmacion">Confirmar contraseña</label>
      <div class="campo-clave">
        <input id="nuevo-password-confirmacion" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" autocapitalize="none" spellcheck="false" required>
        <button type="button" class="campo-clave-ojo" data-ver-clave="nuevo-password-confirmacion" aria-label="Mostrar confirmación" title="Mostrar u ocultar" aria-pressed="false">{{ icono('ojo', 17) }}{{ icono('ojo_cerrado', 17) }}</button>
      </div>
      <div class="field-error" data-error-clave hidden>Las contraseñas no coinciden.</div>
    </div>
    <div class="field">
      <label>Rol</label>
      <select name="rol">
        @foreach (\App\Models\Usuario::ROLES as $rol)
        <option value="{{ $rol }}" {{ $reabrirNuevo && old('rol') === $rol ? 'selected' : '' }}>{{ $rol }}</option>
        @endforeach
      </select>
    </div>
    <div class="field">
      <label for="nuevo-correo">Correo electrónico</label>
      <input id="nuevo-correo" type="email" name="correo_recuperacion" value="{{ old('correo_recuperacion') }}" maxlength="150" pattern="{{ \App\Support\Correo::PATRON_HTML }}" title="Un correo como nombre@gmail.com: con @, sin espacios y con un dominio como .com o .bo" placeholder="nombre@gmail.com" autocomplete="off" autocapitalize="none" {{ !$reabrirNuevo || old('rol') === 'Administrador' ? 'required' : '' }}>
      <div class="hint">Obligatorio para Administradores y opcional para Vendedores. Con él pueden recuperar su contraseña.</div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Crear usuario</button>
    </div>
  </form>
</dialog>
@endcan

@can('usuarios.editar')
@foreach ($usuarios as $u)
<dialog class="app-dialog" id="correo-modal-{{ $u->id }}" aria-labelledby="correo-titulo-{{ $u->id }}">
  <div class="app-dialog-head">
    <h3 id="correo-titulo-{{ $u->id }}">Correo de recuperación</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  <form method="POST" action="{{ route('usuarios.correo', $u) }}">
    @csrf @method('PATCH')
    <p class="hint" style="margin:0 0 12px;"><strong>{{ $u->nombre }}</strong> ({{ $u->usuario }}). {{ $u->esAdmin() ? 'Obligatorio por ser Administrador.' : 'Opcional: déjalo vacío para quitarlo.' }}</p>
    <div class="field">
      <label for="correo-{{ $u->id }}">Correo electrónico</label>
      <input id="correo-{{ $u->id }}" type="email" name="correo_recuperacion" value="{{ $u->correo_recuperacion }}" maxlength="150" pattern="{{ \App\Support\Correo::PATRON_HTML }}" title="Un correo como nombre@gmail.com: con @, sin espacios y con un dominio como .com o .bo" placeholder="nombre@gmail.com" autocapitalize="none" {{ $u->esAdmin() ? 'required' : '' }}>
    </div>
    @if ($u->id === auth()->id())
    <div class="field">
      <label for="correo-clave-{{ $u->id }}">Tu contraseña actual</label>
      <input id="correo-clave-{{ $u->id }}" type="password" name="password_actual" autocomplete="current-password" required>
    </div>
    @endif
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Guardar correo</button>
    </div>
  </form>
</dialog>
@endforeach
@endcan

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
