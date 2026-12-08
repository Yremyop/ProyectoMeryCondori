@extends('layouts.app')
@section('titulo', 'Reporte de inventario')
@section('nav', 'reportes')
@section('body-class', 'reportes-page')
@section('encabezado-opciones')
@include('reportes.partials.tipos', ['tipo' => 'inventario'])
@endsection

@section('contenido')
<div class="report-section-head no-print">
  <h2>Inventario actual</h2>
</div>

<div class="report-actions no-print">
  @if ($imprimir)
  <button type="button" class="btn btn-primary" data-print>{{ icono('imprimir', 15) }} Imprimir inventario</button>
  @else
  {{-- Se imprime el inventario completo, no solo la página que se ve. --}}
  <a class="btn btn-primary" href="{{ route('reportes.index', ['tipo' => 'inventario', 'imprimir' => 1]) }}" target="_blank" rel="noopener">{{ icono('imprimir', 15) }} Imprimir inventario</a>
  @endif
</div>

<header class="report-print-head">
  <div class="report-brand">
    {{ icono('hilo', 28) }}
    <div><strong>Bordados T&amp;O</strong><h1>Inventario actual</h1></div>
  </div>
  <p>Generado: {{ $generado->format('d/m/Y H:i') }}</p>
</header>

<div class="grid grid-4 report-summary">
  <div class="stat-card">
    <div class="label">Productos</div>
    <div class="value">{{ $totalProductos }}</div>
  </div>
  <div class="stat-card">
    <div class="label">Unidades en stock</div>
    <div class="value">{{ $totalUnidades }}</div>
  </div>
  <div class="stat-card">
    <div class="label">Unidades disponibles</div>
    <div class="value">{{ $totalDisponible }}</div>
  </div>
  <div class="stat-card">
    <div class="label">Valor del inventario</div>
    <div class="value">{{ dinero($valorInventario) }}</div>
  </div>
</div>

<div class="card card-flush report-print-table">
  <div class="card-head">
    <h2>Existencias actuales</h2>
    <span class="chip">{{ $productosBajos }} producto(s) bajo el mínimo o sin stock</span>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Código</th>
          <th>Producto</th>
          <th>Categoría</th>
          <th>Color</th>
          <th class="right">Precio unit.</th>
          <th class="right">Stock</th>
          <th class="right">Reservado</th>
          <th class="right">Disponible</th>
          <th class="right">Mínimo</th>
          <th>Estado</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($productos as $producto)
        @php
          $unidadesReservadas = (int) ($reservado[$producto->id] ?? 0);
          $disponible = max(0, $producto->stock - $unidadesReservadas);
        @endphp
        <tr>
          <td class="muted">{{ $producto->codigo ?: '—' }}</td>
          <td><strong>{{ $producto->nombre }}</strong></td>
          <td class="muted">{{ $producto->categoria ?? 'Otros' }}</td>
          <td>{{ $producto->color ?? 'Otro' }}</td>
          <td class="right">{{ dinero($producto->precio) }}</td>
          <td class="right"><strong>{{ $producto->stock }}</strong></td>
          <td class="right">{{ $unidadesReservadas }}</td>
          <td class="right"><strong>{{ $disponible }}</strong></td>
          <td class="right muted">{{ $producto->stock_minimo }}</td>
          <td>{{ $producto->stock === 0 ? 'Sin stock' : ($producto->stock < $producto->stock_minimo ? 'Bajo' : 'OK') }}</td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="10">No hay productos de inventario para mostrar.</td></tr>
        @endforelse
      </tbody>
      @if ($productos->isNotEmpty())
      <tfoot>
        <tr>
          <td colspan="5"><strong>Totales del inventario</strong></td>
          <td class="right"><strong>{{ $totalUnidades }}</strong></td>
          <td class="right"><strong>{{ $totalReservado }}</strong></td>
          <td class="right"><strong>{{ $totalDisponible }}</strong></td>
          <td colspan="2"></td>
        </tr>
      </tfoot>
      @endif
    </table>
  </div>
  @unless ($imprimir)
  {{ $productos->links('partials.paginacion') }}
  @endunless
</div>
@if ($imprimir)<div data-autoprint hidden></div>@endif
@endsection
