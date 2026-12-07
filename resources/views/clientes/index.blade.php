@extends('layouts.app')
@section('titulo', 'Clientes')
@section('nav', 'clientes')
@section('sub', 'Registro y administración de clientes de la empresa')
@section('body-class', 'clientes-page')

@section('buscador-encabezado')
<form method="GET" action="{{ route('clientes.index') }}" class="clientes-appbar-search" role="search"
      data-live-search-form data-live-target="clientes">
  <label for="buscar-clientes">Buscar</label>
  <input id="buscar-clientes" type="text" name="buscar" placeholder="Nombre, carnet/NIT, teléfono o email…" value="{{ $buscar }}">
  <div class="clientes-appbar-actions">
    <button class="btn btn-primary btn-small" type="submit">Buscar</button>
    <a href="{{ route('clientes.index') }}" class="btn btn-outline btn-small" data-live-clear
       @if ($buscar === '') hidden @endif>Limpiar</a>
  </div>
</form>
@endsection

@section('contenido')
<div class="clientes-grid clientes-grid--single">

  <div class="card card-flush" data-live-results="clientes" aria-live="polite">
    <div class="card-head">
      <h2>Listado de clientes</h2>
      <span class="chip">{{ $clientes->total() }} cliente(s)</span>
    </div>

    @if ($buscar !== '')
    <div class="card-body clientes-search-result">
      <strong>{{ $clientes->total() }}</strong> resultado(s) para “{{ $buscar }}”.
    </div>
    @endif

    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <th>Nombre</th>
            <th>Carnet/NIT</th>
            <th>Teléfono</th>
            <th>Email</th>
            <th class="nowrap">Registrado</th>
            <th class="nowrap">Acciones</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($clientes as $c)
          <tr>
            <td><strong>{{ $c->nombre }}</strong></td>
            <td class="muted">{{ $c->documento ?: '—' }}</td>
            <td class="muted">{{ $c->telefono ?: '—' }}</td>
            <td class="muted">{{ $c->email ?: '—' }}</td>
            <td class="num muted nowrap">{{ fechaCorta($c->created_at) }}</td>
            <td class="nowrap">
              <div class="row-actions">
                <a class="btn btn-outline btn-small" href="{{ route('clientes.historial', $c) }}">Historial</a>
                @can('clientes.editar')
                <a class="btn btn-outline btn-small" href="{{ route('clientes.edit', ['cliente' => $c, 'buscar' => $buscar, 'page' => $clientes->currentPage()]) }}">Editar</a>
                <form method="POST" action="{{ route('clientes.destroy', $c) }}" style="display:inline">
                  @csrf @method('DELETE')
                  <button type="submit" class="btn btn-wine btn-small"
                          data-confirm="¿Eliminar a {{ $c->nombre }}? Esta acción no se puede deshacer.">Eliminar</button>
                </form>
                @endcan
              </div>
            </td>
          </tr>
          @empty
          <tr class="table-empty">
            <td colspan="6">{{ $buscar !== '' ? 'No se encontraron clientes para esa búsqueda.' : 'Aún no hay clientes registrados.' }}</td>
          </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    {{ $clientes->links('partials.paginacion') }}
  </div>

</div>

@if ($editando)
<dialog class="app-dialog cliente-modal" id="cliente-editar-modal" aria-labelledby="cliente-editar-modal-title" data-open-on-load>
  <div class="app-dialog-head">
    <h3 id="cliente-editar-modal-title">Editar cliente</h3>
    <a class="app-dialog-close" href="{{ route('clientes.index', ['buscar' => $buscar, 'page' => $clientes->currentPage()]) }}"
       aria-label="Cancelar edición" title="Cancelar edición">&times;</a>
  </div>
  <form method="POST" action="{{ route('clientes.update', $editando) }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="buscar" value="{{ $buscar }}">
    <input type="hidden" name="page" value="{{ $clientes->currentPage() }}">

    <div class="field">
      <label for="cliente-editar-nombre">Apellido o nombre completo</label>
      <input id="cliente-editar-nombre" type="text" name="nombre" value="{{ old('nombre', $editando->nombre) }}" minlength="2" maxlength="150" required data-solo-texto title="Solo texto, sin números">
      @error('nombre')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
      <label for="cliente-editar-documento">Carnet / NIT</label>
      <input id="cliente-editar-documento" type="text" name="documento" value="{{ old('documento', $editando->documento) }}" inputmode="numeric" minlength="5" maxlength="15" pattern="[0-9]{5,15}" title="Solo números, de 5 a 15 dígitos" required>
      @error('documento')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
      <label for="cliente-editar-telefono">Celular</label>
      <input id="cliente-editar-telefono" type="tel" name="telefono" value="{{ old('telefono', $editando->telefono) }}" inputmode="numeric" maxlength="8" pattern="[5-7][0-9]{7}" title="8 dígitos, de 50000000 a 79999999" placeholder="50000000">
      @error('telefono')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="field">
      <label for="cliente-editar-email">Email</label>
      <input id="cliente-editar-email" type="email" name="email" value="{{ old('email', $editando->email) }}" maxlength="150" pattern="{{ \App\Support\Correo::PATRON_HTML }}" title="Un correo como nombre@gmail.com: con @, sin espacios y con un dominio como .com o .bo">
      @error('email')<div class="field-error">{{ $message }}</div>@enderror
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Guardar cambios</button>
      <a href="{{ route('clientes.index', ['buscar' => $buscar, 'page' => $clientes->currentPage()]) }}" class="btn btn-outline btn-block">Cancelar edición</a>
    </div>
  </form>
</dialog>
@endif

@can('clientes.registrar')
<dialog class="app-dialog cliente-modal" id="cliente-modal" aria-labelledby="cliente-modal-title"
        @if ($errors->any() && !$editando) data-open-on-load @endif>
  <div class="app-dialog-head">
    <h3 id="cliente-modal-title">Nuevo cliente</h3>
    <button type="button" class="app-dialog-close" data-cliente-modal-close
            aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>

  <form method="POST" action="{{ route('clientes.store') }}">
    @csrf

    @if ($errors->any() && !$editando)
    <div class="alert alert-error" role="alert">
      {{ icono('alerta', 16) }}
      <span>@foreach ($errors->all() as $error){{ $error }}@if (!$loop->last)<br>@endif @endforeach</span>
    </div>
    @endif

    <div class="field">
      <label for="cliente-nombre">APELLIDO O NOMBRE COMPLETO</label>
      <input id="cliente-nombre" type="text" name="nombre" value="{{ $editando ? '' : old('nombre') }}" minlength="2" maxlength="150" required data-solo-texto title="Solo texto, sin números"
             @if (!$editando && $errors->has('nombre')) aria-invalid="true" aria-describedby="cliente-nombre-error" @endif>
      @if (!$editando) @error('nombre')<div class="field-error" id="cliente-nombre-error">{{ $message }}</div>@enderror @endif
    </div>

    <div class="field">
      <label for="cliente-documento">CARNET / NIT</label>
      <input id="cliente-documento" type="text" name="documento" value="{{ $editando ? '' : old('documento') }}" inputmode="numeric" minlength="5" maxlength="15" pattern="[0-9]{5,15}" title="Solo números, de 5 a 15 dígitos" required
             @if (!$editando && $errors->has('documento')) aria-invalid="true" aria-describedby="cliente-documento-error" @endif>
      @if (!$editando) @error('documento')<div class="field-error" id="cliente-documento-error">{{ $message }}</div>@enderror @endif
    </div>

    <div class="field">
      <label for="cliente-telefono">CELULAR</label>
      <input id="cliente-telefono" type="tel" name="telefono" value="{{ $editando ? '' : old('telefono') }}"
             inputmode="numeric" maxlength="8" pattern="[5-7][0-9]{7}" title="8 dígitos, de 50000000 a 79999999" placeholder="50000000"
             @if (!$editando && $errors->has('telefono')) aria-invalid="true" aria-describedby="cliente-telefono-error" @endif>
      @if (!$editando) @error('telefono')<div class="field-error" id="cliente-telefono-error">{{ $message }}</div>@enderror @endif
    </div>

    <div class="field">
      <label for="cliente-email">EMAIL</label>
      <input id="cliente-email" type="email" name="email" value="{{ $editando ? '' : old('email') }}" maxlength="150" pattern="{{ \App\Support\Correo::PATRON_HTML }}" title="Un correo como nombre@gmail.com: con @, sin espacios y con un dominio como .com o .bo"
             @if (!$editando && $errors->has('email')) aria-invalid="true" aria-describedby="cliente-email-error" @endif>
      @if (!$editando) @error('email')<div class="field-error" id="cliente-email-error">{{ $message }}</div>@enderror @endif
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Registrar cliente</button>
    </div>
  </form>
</dialog>
@endcan
@endsection
