@extends('layouts.app')
@section('titulo', 'Reportes')
@section('nav', 'reportes')
<!--@section('sub', 'Descarga rápida por periodo o reporte personalizado con filtros')-->
@section('body-class', 'reportes-page')

@section('contenido')
<div class="report-section-head no-print">
  <h2>Reportes por periodo</h2>
  <div class="report-tipo" role="group" aria-label="Tipo de reporte">
    <a href="{{ route('reportes.index', ['tipo' => 'ventas']) }}" class="chip {{ $tipo === 'ventas' ? 'is-on' : '' }}" @if ($tipo === 'ventas') aria-current="true" @endif>Ventas</a>
    <a href="{{ route('reportes.index', ['tipo' => 'pedidos']) }}" class="chip {{ $tipo === 'pedidos' ? 'is-on' : '' }}" @if ($tipo === 'pedidos') aria-current="true" @endif>Pedidos</a>
    <a href="{{ route('reportes.index', ['tipo' => 'inventario']) }}" class="chip">Inventario</a>
  </div>
</div>

@php
  $tarjetas = [
    ['rango' => 'semana', 'titulo' => 'Reporte semanal', 'icono' => 'reloj', 'ayuda' => 'Mes y semana (1 a 5)'],
    ['rango' => 'mes', 'titulo' => 'Reporte mensual', 'icono' => 'documento', 'ayuda' => 'El mes completo'],
    ['rango' => 'trimestre', 'titulo' => 'Reporte trimestral', 'icono' => 'dashboard', 'ayuda' => 'Tres meses del año elegido'],
    ['rango' => 'anio', 'titulo' => 'Reporte anual', 'icono' => 'reportes', 'ayuda' => 'De enero a diciembre'],
  ];
@endphp
<div class="grid grid-4 report-periodos no-print">
  @foreach ($tarjetas as $t)
  <form method="get" action="{{ route('reportes.index') }}" class="card report-periodo">
    <input type="hidden" name="tipo" value="{{ $tipo }}">
    <input type="hidden" name="rango" value="{{ $t['rango'] }}">
    <span class="report-periodo-icono">{{ icono($t['icono'], 22) }}</span>
    <h3>{{ $t['titulo'] }}</h3>
    <p>{{ $t['ayuda'] }} · {{ $tipo === 'pedidos' ? 'pedidos' : 'ventas' }}</p>
    <div class="report-periodo-campos">
      @if (in_array($t['rango'], ['semana', 'mes'], true))
        <select id="periodo-{{ $t['rango'] }}-mes" name="mes" aria-label="Mes del {{ mb_strtolower($t['titulo']) }}" @if ($t['rango'] === 'semana') data-mes-semanas @endif>
          @foreach ($opcionesPeriodo['meses'] as $valor => $texto)
            <option value="{{ $valor }}" {{ $seleccion['mes'] === $valor ? 'selected' : '' }}>{{ $texto }}</option>
          @endforeach
        </select>
      @endif
      @if ($t['rango'] === 'semana')
        <select id="periodo-semana-semana" name="semana" aria-label="Semana del mes" data-semanas>
          @foreach ($opcionesPeriodo['semanas'] as $n => $texto)
            <option value="{{ $n }}" {{ $seleccion['semana'] === $n ? 'selected' : '' }}>{{ $texto }}</option>
          @endforeach
        </select>
      @endif
      @if (in_array($t['rango'], ['trimestre', 'anio'], true))
        <select id="periodo-{{ $t['rango'] }}-anio" name="anio" aria-label="Año del {{ mb_strtolower($t['titulo']) }}">
          @foreach ($opcionesPeriodo['anios'] as $anio)
            <option value="{{ $anio }}" {{ $seleccion['anio'] === $anio ? 'selected' : '' }}>{{ $anio }}</option>
          @endforeach
        </select>
      @endif
      @if ($t['rango'] === 'trimestre')
        <select id="periodo-trimestre-trimestre" name="trimestre" aria-label="Trimestre">
          @foreach ($opcionesPeriodo['trimestres'] as $n => $texto)
            <option value="{{ $n }}" {{ $seleccion['trimestre'] === $n ? 'selected' : '' }}>{{ $texto }}</option>
          @endforeach
        </select>
      @endif
    </div>
    <div class="report-periodo-acciones">
      <button type="submit" name="export" value="pdf" class="btn btn-primary">{{ icono('descargar', 15) }} PDF</button>
      <button type="submit" name="export" value="excel" class="btn btn-outline">{{ icono('descargar', 15) }} Excel</button>
    </div>
    <button type="submit" class="report-periodo-ver">Ver en pantalla</button>
  </form>
  @endforeach
</div>

@php
  $agrupados = [
    ['agrupar' => 'producto', 'titulo' => 'Por producto', 'icono' => 'catalogo', 'ayuda' => 'Unidades e ingresos de cada producto'],
    ['agrupar' => 'categoria', 'titulo' => 'Por categoría', 'icono' => 'caja', 'ayuda' => 'Ventas sumadas por categoría'],
    ['agrupar' => 'vendedor', 'titulo' => 'Por vendedor', 'icono' => 'usuarios', 'ayuda' => 'Ventas e ingresos de cada vendedor'],
  ];
@endphp
{{-- Oculto a pedido (hidden): la sección sigue en el código y "Agrupar por" del panel personalizado sigue funcionando. --}}
<div class="report-agrupados" hidden>
<div class="report-section-head no-print">
  <h2>Reportes agrupados de ventas</h2>
</div>
<div class="grid grid-3 report-periodos no-print">
  @foreach ($agrupados as $g)
  <form method="get" action="{{ route('reportes.index') }}" class="card report-periodo">
    <input type="hidden" name="tipo" value="ventas">
    <input type="hidden" name="agrupar" value="{{ $g['agrupar'] }}">
    <span class="report-periodo-icono">{{ icono($g['icono'], 22) }}</span>
    <h3>{{ $g['titulo'] }}</h3>
    <p>{{ $g['ayuda'] }}</p>
    <div class="report-periodo-campos">
      <select id="agrupado-{{ $g['agrupar'] }}-rango" name="rango" aria-label="Periodo del reporte {{ mb_strtolower($g['titulo']) }}">
        <option value="mes">Este mes</option>
        <option value="trimestre">Este trimestre</option>
        <option value="anio">Este año</option>
        <option value="">Todo el historial</option>
      </select>
    </div>
    <div class="report-periodo-acciones">
      <button type="submit" name="export" value="pdf" class="btn btn-primary">{{ icono('descargar', 15) }} PDF</button>
      <button type="submit" name="export" value="excel" class="btn btn-outline">{{ icono('descargar', 15) }} Excel</button>
    </div>
    <button type="submit" class="report-periodo-ver">Ver en pantalla</button>
  </form>
  @endforeach
</div>
</div>

<form method="get" action="{{ route('reportes.index') }}" class="card report-toolbar no-print">
  <input type="hidden" name="tipo" value="{{ $tipo }}">
  <div class="report-toolbar-head">
    <h2>Reporte personalizado</h2>
    <span class="hint">Usa uno o varios filtros; los que quedan vacíos incluyen todo.</span>
  </div>
  <div class="report-filters">
    <div class="field"><label for="reporte-desde">Desde</label><input id="reporte-desde" type="date" name="desde" value="{{ $desde }}" data-autosubmit></div>
    <div class="field"><label for="reporte-hasta">Hasta</label><input id="reporte-hasta" type="date" name="hasta" value="{{ $hasta }}" data-autosubmit></div>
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
    @if ($tipo === 'ventas')
    <div class="field">
      <label for="reporte-vendedor">Vendedor</label>
      <select id="reporte-vendedor" name="vendedor" data-autosubmit>
        <option value="">Todos los vendedores</option>
        @foreach ($vendedores as $v)
          <option value="{{ $v->id }}" {{ $vendedorId === $v->id ? 'selected' : '' }}>{{ $v->nombre }} ({{ $v->usuario }})</option>
        @endforeach
      </select>
    </div>
    <div class="field">
      <label for="reporte-agrupar">Agrupar por</label>
      <select id="reporte-agrupar" name="agrupar" data-autosubmit>
        <option value="">Sin agrupar (detalle)</option>
        @foreach ($agrupaciones as $clave => $nombre)
          <option value="{{ $clave }}" {{ $agrupar === $clave ? 'selected' : '' }}>{{ ucfirst($nombre) }}</option>
        @endforeach
      </select>
    </div>
    @endif
  </div>

  <details class="report-mas" {{ ($categoriaFiltro !== '' || $colorFiltro !== '') ? 'open' : '' }}>
    <summary>Más filtros (categoría y color)</summary>
    <div class="report-filters">
      <div class="field">
        <label for="reporte-categoria">Categoría</label>
        <select id="reporte-categoria" name="categoria" data-autosubmit>
          <option value="">Todas las categorías</option>
          @foreach ($categorias as $categoria)
            <option value="{{ $categoria }}" {{ ($categoriaFiltro === $categoria) ? 'selected' : '' }}>{{ $categoria }}</option>
          @endforeach
        </select>
      </div>
      <div class="field">
        <label for="reporte-color">Color</label>
        <select id="reporte-color" name="color" data-autosubmit>
          <option value="">Todos los colores</option>
          @foreach ($colores as $color)
            <option value="{{ $color }}" {{ ($colorFiltro === $color) ? 'selected' : '' }}>{{ $color }}</option>
          @endforeach
        </select>
      </div>
    </div>
  </details>

  <div class="report-actions">
    <button type="submit" class="btn btn-primary">Ver en pantalla</button>
    <a class="btn btn-outline" href="{{ $pdfLink }}">{{ icono('descargar', 15) }} Exportar a PDF</a>
    <a class="btn btn-outline" href="{{ $excelLink }}">{{ icono('descargar', 15) }} Exportar a Excel</a>
    <button type="button" class="btn btn-outline" data-print>{{ icono('imprimir', 15) }} Imprimir</button>
    <a href="{{ route('reportes.index', ['tipo' => $tipo]) }}" class="btn btn-outline">Limpiar filtros</a>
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

@if (!empty($agrupado))
<div class="card card-flush report-print-table">
  <div class="card-head">
    <h2>Ventas por {{ $agrupado['etiqueta'] }}</h2>
    <span class="chip">{{ count($agrupado['filas']) }} fila(s)</span>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          @foreach ($agrupado['columnas'] as $i => $col)
            <th class="{{ $i === 0 || ($i === 1 && $agrupar === 'producto') ? '' : 'right' }}">{{ $col }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @forelse ($agrupado['filas'] as $fila)
        <tr>
          @foreach ($fila as $i => $valor)
            @if ($i === 0)
              <td><strong>{{ $valor }}</strong></td>
            @elseif (is_float($valor))
              <td class="right">{{ dinero($valor) }}</td>
            @elseif (is_int($valor) || str_ends_with((string) $valor, '%'))
              <td class="right">{{ $valor }}</td>
            @else
              <td class="muted">{{ $valor }}</td>
            @endif
          @endforeach
        </tr>
        @empty
        <tr class="table-empty"><td colspan="{{ count($agrupado['columnas']) }}">No hay ventas con los filtros seleccionados.</td></tr>
        @endforelse
      </tbody>
      @if (!empty($agrupado['filas']))
      <tfoot>
        <tr>
          @foreach ($agrupado['totales'] as $i => $valor)
            <td class="{{ $i > 0 ? 'right' : '' }}"><strong>{{ is_float($valor) ? dinero($valor) : $valor }}</strong></td>
          @endforeach
        </tr>
      </tfoot>
      @endif
    </table>
  </div>
</div>
@else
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
          <td><strong>{{ $d->venta->nombre_cliente ?? '—' }}</strong></td>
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

@endif

@endsection
