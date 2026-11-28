@extends('layouts.app')
@section('titulo', 'Reportes')
@section('nav', 'reportes')
@section('sub', 'Reportes de ventas y de pedidos por rango de fechas')
@section('body-class', 'reportes-page')

@section('contenido')
<form method="get" action="{{ route('reportes.index') }}" class="card report-toolbar no-print">
  <div class="report-filters">
    <div class="field">
      <label>Tipo de reporte</label>
      <select name="tipo" data-autosubmit>
        <option value="ventas" {{ $tipo === 'ventas' ? 'selected' : '' }}>Ventas</option>
        <option value="pedidos" {{ $tipo === 'pedidos' ? 'selected' : '' }}>Pedidos</option>
      </select>
    </div>
    <div class="field"><label>Desde</label><input type="date" name="desde" value="{{ $desde }}" data-autosubmit></div>
    <div class="field"><label>Hasta</label><input type="date" name="hasta" value="{{ $hasta }}" data-autosubmit></div>
    <div class="field">
      <label for="reporte-cliente-buscar">Cliente</label>
      <input id="reporte-cliente-buscar" class="option-search" type="search" data-filtro="reporte-cliente"
             placeholder="Buscar cliente…" aria-label="Buscar cliente en filtros del reporte">
      <select id="reporte-cliente" name="cliente" data-autosubmit aria-label="Cliente para filtrar el reporte">
        <option value="">Todos los clientes</option>
        @foreach ($clientes as $cliente)
          <option value="{{ $cliente->id }}" {{ $clienteId === $cliente->id ? 'selected' : '' }}>{{ $cliente->nombre }}</option>
        @endforeach
      </select>
    </div>
    @if ($tipo === 'ventas')
    <div class="field">
      <label for="reporte-producto-buscar">Producto</label>
      <input id="reporte-producto-buscar" class="option-search" type="search" data-filtro="reporte-producto"
             placeholder="Buscar producto…" aria-label="Buscar producto en filtros del reporte">
      <select id="reporte-producto" name="producto" data-autosubmit aria-label="Producto para filtrar el reporte">
        <option value="">Todos los productos</option>
        @foreach ($productos as $producto)
          <option value="{{ $producto->id }}" {{ $productoId === $producto->id ? 'selected' : '' }}>{{ $producto->nombre }}</option>
        @endforeach
      </select>
    </div>
    <div class="field">
      <label>Categoría</label>
      <select name="categoria" data-autosubmit>
        <option value="">Todas las categorías</option>
        @foreach ($categorias as $categoria)
          <option value="{{ $categoria }}" {{ ($categoriaFiltro === $categoria) ? 'selected' : '' }}>{{ $categoria }}</option>
        @endforeach
      </select>
    </div>
    <div class="field">
      <label>Color</label>
      <select name="color" data-autosubmit>
        <option value="">Todos los colores</option>
        @foreach ($colores as $color)
          <option value="{{ $color }}" {{ ($colorFiltro === $color) ? 'selected' : '' }}>{{ $color }}</option>
        @endforeach
      </select>
    </div>
    @endif
  </div>

  <div class="report-actions">
    <button type="submit" class="btn btn-primary">Generar reporte</button>
    <button type="button" class="btn btn-outline" data-print>{{ icono('imprimir', 15) }} Imprimir</button>
    <a class="btn btn-outline" href="{{ $pdfLink }}">{{ icono('descargar', 15) }} Exportar a PDF</a>
    <a class="btn btn-outline" href="{{ $excelLink }}">{{ icono('descargar', 15) }} Exportar a Excel</a>
    <a href="{{ route('reportes.index') }}" class="btn btn-outline">Limpiar filtros</a>
  </div>
</form>

<div class="card report-screen-title">
  <div class="report-brand">
    {{ icono('hilo', 28) }}
    <div><strong>Bordados T&amp;O</strong><h1>{{ $tituloReporte }}</h1></div>
  </div>
</div>

<header class="report-print-head">
  <div class="report-brand">
    {{ icono('hilo', 28) }}
    <div><strong>Bordados T&amp;O</strong><h1>Reporte de {{ $tipo }}</h1></div>
  </div>
  <p>
    Periodo:
    @if ($desde && $hasta)
      {{ fechaCorta($desde) }} — {{ fechaCorta($hasta) }}
    @elseif ($desde)
      Desde {{ fechaCorta($desde) }}
    @elseif ($hasta)
      Hasta {{ fechaCorta($hasta) }}
    @else
      Todos los registros
    @endif
  </p>
</header>

@if ($tipo === 'pedidos')
  @include('reportes.pedidos')
@else
<div class="grid grid-2 report-summary">
  <div class="stat-card">
    <div class="label">Ingresos del rango</div>
    <div class="value">{{ dinero($ingresos) }}</div>
    @if (($descuentos ?? 0) > 0)<div class="hint">Ya descontados {{ dinero($descuentos) }} en descuentos.</div>@endif
  </div>
  <div class="stat-card">
    <div class="label">Nº de ventas</div>
    <div class="value">{{ $numVentas }}</div>
  </div>
</div>

<div class="card card-flush report-print-table">
  <div class="card-head">
    <h2>Detalle de ventas filtradas</h2>
    <span class="chip">{{ $detalle->count() }} línea(s)</span>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th class="nowrap">Fecha</th><th>Nº venta</th><th>Cliente</th><th>Producto</th><th>Categoría</th><th>Color</th>
          <th class="right">Cant.</th><th class="right">P. unit.</th><th class="right">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($detalle as $d)
        <tr>
          <td class="num muted nowrap">{{ fechaCorta($d->venta->fecha) }}</td>
          <td class="num muted">{{ $d->venta_id }}</td>
          <td><strong>{{ $d->venta->cliente->nombre ?? '—' }}</strong></td>
          <td>{{ $d->producto->nombre ?? '—' }}</td>
          <td class="muted">{{ $d->producto->categoria ?? '—' }}</td>
          <td class="muted">{{ $d->producto->color ?? '—' }}</td>
          <td class="right">{{ $d->cantidad }}</td>
          <td class="right">{{ dinero($d->precio_unitario) }}</td>
          <td class="right">{{ dinero($d->subtotal) }}</td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="9">No hay ventas con los filtros seleccionados.</td></tr>
        @endforelse
      </tbody>
      @if ($detalle->isNotEmpty())
      <tfoot>
        <tr>
          <td colspan="6"><strong>Total de líneas{{ ($descuentos ?? 0) > 0 ? ' (antes de descuentos)' : '' }}</strong></td>
          <td class="right"><strong>{{ $detalle->sum('cantidad') }}</strong></td>
          <td></td>
          <td class="right"><strong>{{ dinero($detalle->sum('subtotal')) }}</strong></td>
        </tr>
      </tfoot>
      @endif
    </table>
  </div>
</div>

@endif

@endsection
