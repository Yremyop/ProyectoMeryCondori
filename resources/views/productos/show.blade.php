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
      <div class="field"><label>Color</label><strong>@if (\App\Models\Producto::esHex($producto->color))<span class="color-dot color-hex" style="background:{{ $producto->color }}"></span>@endif{{ $producto->color ?: 'Otro' }}</strong></div>
      <div class="field"><label>Precio</label><strong>{{ dinero($producto->precio) }}</strong></div>
      @unless ($producto->es_personalizado)
      <div class="field"><label>Stock</label><strong>{{ $producto->stock }} unidades</strong></div>
      <div class="field"><label>Stock mínimo</label><strong>{{ $producto->stock_minimo }} unidades</strong></div>
      @endunless
      @if ($itemOrigen)
      <div class="field"><label>Tamaño</label><strong>{{ $itemOrigen->tamano ?: '—' }}</strong></div>
      <div class="field"><label>Color de fondo</label><strong>@if (\App\Models\Producto::esHex($itemOrigen->color_fondo))<span class="color-dot color-hex" style="background:{{ $itemOrigen->color_fondo }}"></span>@endif{{ $itemOrigen->color_fondo ?: '—' }}</strong></div>
      <div class="field"><label>Color de borde</label><strong>@if (\App\Models\Producto::esHex($itemOrigen->color_borde))<span class="color-dot color-hex" style="background:{{ $itemOrigen->color_borde }}"></span>@endif{{ $itemOrigen->color_borde ?: '—' }}</strong></div>
      <div class="field"><label>Descripción</label><strong>{{ $itemOrigen->diseno ?: '—' }}</strong></div>
      <div class="field"><label>Registrado en</label><strong>Pedido Nº {{ $itemOrigen->pedido_id }}</strong></div>
      @endif
      <div class="field"><label>Tipo</label><strong>{{ $producto->tipo_producto }}</strong></div>

      <div class="form-actions">
        @if ($puedeEditar)
        <button type="button" class="btn btn-outline" data-abrir-dialogo="precio-modal"
                data-accion="{{ route('productos.precio', $producto) }}" data-etiqueta="{{ $producto->nombre }} ({{ $producto->codigo }}) · precio actual {{ dinero($producto->precio) }}">Cambiar precio</button>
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

@if ($puedeEditar)
<div class="card card-flush">
  <div class="card-head">
    <h2>Historial de precios</h2>
    <span class="chip">{{ $historial->total() }} cambio(s)</span>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr><th class="nowrap">Fecha y hora</th><th>Quién lo cambió</th><th class="right">Precio anterior</th><th class="right">Precio nuevo</th></tr>
      </thead>
      <tbody>
        @forelse ($historial as $h)
        <tr>
          <td class="num muted nowrap">{{ $h->created_at->format('d/m/Y H:i') }}</td>
          <td>{{ $h->usuario->nombre ?? '—' }} <span class="muted">{{ $h->usuario->usuario ?? '' }}</span></td>
          <td class="right muted">{{ dinero($h->precio_anterior) }}</td>
          <td class="right"><strong>{{ dinero($h->precio_nuevo) }}</strong></td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="4">Este producto aún no tiene cambios de precio.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $historial->links('partials.paginacion') }}
</div>
@include('productos._precio-modal')
@endif
@endsection
