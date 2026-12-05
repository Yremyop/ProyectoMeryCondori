@extends('layouts.app')
@section('titulo', 'Historial del cliente')
@section('nav', 'clientes')
@section('sub', 'Cambios realizados en los datos del cliente')

@section('contenido')
<div class="card card-flush">
  <div class="card-head">
    <h2>{{ $cliente->nombre }} <span class="muted">· CI/NIT {{ $cliente->documento ?: '—' }}</span></h2>
    <div style="display:flex;gap:8px;align-items:center;">
      @can('clientes.editar')
      <a class="btn btn-primary btn-small" href="{{ route('clientes.edit', $cliente) }}">Editar datos</a>
      @endcan
      <a class="btn btn-outline btn-small" href="{{ route('clientes.index') }}">Volver a clientes</a>
    </div>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr><th class="nowrap">Fecha y hora</th><th>Usuario</th><th>Dato</th><th>Antes</th><th>Ahora</th></tr>
      </thead>
      <tbody>
        @forelse ($cambios as $c)
        <tr>
          <td class="num muted nowrap">{{ $c->created_at?->format('d/m/Y H:i') }}</td>
          <td>{{ $c->usuario->nombre ?? '—' }}</td>
          <td><strong>{{ $c->campo === 'registro' ? 'Registro del cliente' : (\App\Models\Cliente::CAMPOS[$c->campo] ?? $c->campo) }}</strong></td>
          <td class="muted">{{ $c->campo === 'registro' ? '' : ($c->anterior ?? '(vacío)') }}</td>
          <td>{{ $c->nuevo ?? '(vacío)' }}</td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="5">Este cliente no tiene cambios registrados.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $cambios->links('partials.paginacion') }}
</div>
@endsection
