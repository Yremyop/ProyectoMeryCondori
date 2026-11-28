@extends('layouts.app')
@section('titulo', 'Detalle del producto')
@section('nav', 'catalogo')
@section('sub', 'Información completa del producto')

@section('contenido')
@php
    $puedeEditar = Gate::allows('catalogo.editar');
@endphp

<div class="grid grid-2">
  <div class="card card-flush">
    <div class="card-head">
      <h2>{{ $producto->nombre }}</h2>
      <span class="chip {{ ['generico' => 'chip-warn', 'personalizado' => 'chip-quiet', 'catalogo' => 'chip-soft'][$producto->tipo_clave] }}">{{ $producto->tipo_producto }}</span>
    </div>
    <div style="padding:16px;">
      <img src="{{ $producto->imagen_url }}"
           alt="{{ $producto->nombre }}"
           style="width:100%;max-height:320px;object-fit:contain;border-radius:var(--r-sm);border:1px solid var(--line-soft);">
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2>Detalles</h2></div>
    <div class="card-body">
      <div class="field"><label>Código</label><strong>{{ $producto->codigo ?: '—' }}</strong></div>
      <div class="field"><label>Nombre</label><strong>{{ $producto->nombre }}</strong></div>
      <div class="field"><label>Categoría</label><strong>{{ $producto->categoria ?: 'Otros' }}</strong></div>
      <div class="field"><label>Color</label><strong>{{ $producto->color ?: 'Otro' }}</strong></div>
      <div class="field"><label>Stock</label><strong>{{ $producto->stock }} unidades</strong></div>
      <div class="field"><label>Stock mínimo</label><strong>{{ $producto->stock_minimo }} unidades</strong></div>
      <div class="field"><label>Tipo</label><strong>{{ $producto->tipo_producto }}</strong></div>

      <div class="form-actions">
        @if ($puedeEditar)
        <a href="{{ route('productos.edit', $producto) }}" class="btn btn-primary">Editar</a>
        @endif
        @if ($puedeEditar)
        <form method="POST" action="{{ route('productos.destroy', $producto) }}">
          @csrf @method('DELETE')
          <button type="submit" class="btn btn-wine"
                  data-confirm="¿Eliminar “{{ $producto->nombre }}” del catálogo?">Eliminar</button>
        </form>
        @endif
        <a href="{{ route('productos.index') }}" class="btn btn-outline">Volver</a>
      </div>
    </div>
  </div>
</div>
@endsection
