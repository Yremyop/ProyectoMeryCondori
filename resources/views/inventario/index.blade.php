@extends('layouts.app')
@section('titulo', 'Inventario')
@section('nav', 'inventario')
@section('sub', 'Control de stock de productos e insumos')
@section('body-class', 'con-buscador-arriba')
@section('buscador-encabezado')
{{-- El campo pertenece al formulario de filtros (form=...): se combina con categoría, color, etc. --}}
<div class="clientes-appbar-search" role="search">
  <label for="buscar-inventario">Buscar</label>
  <input id="buscar-inventario" type="search" name="buscar" form="inventario-filtros" value="{{ $buscar }}"
         placeholder="Nombre o código del producto…" maxlength="100" autocomplete="off">
  <div class="clientes-appbar-actions">
    <button class="btn btn-primary btn-small" type="submit" form="inventario-filtros">Buscar</button>
  </div>
</div>
@endsection

@section('contenido')
@php
    $categoriasCatalogo = \App\Models\Producto::CATEGORIAS;
    $puedeRegistrarIngreso = Gate::allows('inventario.registrar');
    $filasIngreso = old('entradas', []);
    $filasIngreso = is_array($filasIngreso) ? array_values(array_filter($filasIngreso, 'is_array')) : [];
    if ($filasIngreso === []) {
        $filasIngreso = [['producto_id' => '', 'cantidad' => '']];
    }
@endphp
<div class="card">
  <form method="GET" action="{{ route('inventario.index') }}" class="filters" id="inventario-filtros"
        data-live-search-form data-live-target="inventario">
    <div class="field">
      <label>Categoría</label>
      <select name="categoria">
        <option value="">Todas las categorías</option>
        @foreach ($categoriasCatalogo as $cat)
        <option value="{{ $cat }}" {{ ($categoriaFiltro === $cat) ? 'selected' : '' }}>{{ $cat }}</option>
        @endforeach
      </select>
    </div>
    <div class="field">
      <label>Color</label>
      <select name="color">
        <option value="">Todos los colores</option>
        @foreach ($colores as $clr)
        <option value="{{ $clr }}" {{ ($colorFiltro === $clr) ? 'selected' : '' }}>{{ $clr }}</option>
        @endforeach
      </select>
    </div>
    <div class="field">
      <label>Ordenar</label>
      <select name="orden">
        <option value="asc" {{ ($orden !== 'desc') ? 'selected' : '' }}>Nombre A–Z</option>
        <option value="desc" {{ ($orden === 'desc') ? 'selected' : '' }}>Nombre Z–A</option>
      </select>
    </div>
    <div class="field">
      <label>Estado</label>
      <select name="estado">
        <option value="" {{ $estadoFiltro === '' ? 'selected' : '' }}>Todos los estados</option>
        <option value="ok" {{ $estadoFiltro === 'ok' ? 'selected' : '' }}>OK</option>
        <option value="sin stock" {{ $estadoFiltro === 'sin stock' ? 'selected' : '' }}>Sin stock</option>
      </select>
    </div>
    <div class="filters-actions">
      <button type="submit" class="btn btn-primary">Filtrar</button>
      <a href="{{ route('inventario.index') }}" class="btn btn-outline">Limpiar</a>
    </div>
  </form>
</div>

<div class="stack" data-live-results="inventario" aria-live="polite">
  @if ($hayFiltros)
  <div class="filters-result">
    <strong>{{ $productos->total() }}</strong> producto(s) con los filtros aplicados.
  </div>
  @endif
<div class="card card-flush">
  <div class="card-head">
    <h2>Existencias</h2>
    <span class="chip">{{ $productos->total() }} producto(s)</span>
  </div>
  <div class="table-responsive">
  <table>
    <thead>
      <tr>
        <th>Código</th>
        <th>Nombre</th>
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
      @forelse ($productos as $p)
      <tr>
        <td class="muted">{{ $p->codigo ?: '—' }}</td>
        <td><strong>{{ $p->nombre }}</strong></td>
        <td class="muted">{{ $p->categoria ?? 'Otros' }}</td>
        <td>
          <span class="color-badge">
            <span class="color-dot color-{{ $p->color ?? 'Otro' }}"></span>
            {{ $p->color ?? 'Otro' }}
          </span>
        </td>
        <td class="right">{{ dinero($p->precio) }}</td>
        <td class="right"><strong>{{ $p->stock }}</strong></td>
        @php $enReserva = $reservado[$p->id] ?? 0; @endphp
        <td class="right">
          {{ $enReserva }}
          @if ($enReserva > 0)
            @foreach ($p->detalleReservas() as $linea)<div class="muted nowrap" style="font-size:11px;">{{ $linea }}</div>@endforeach
          @endif
        </td>
        <td class="right"><strong>{{ max(0, $p->stock - $enReserva) }}</strong></td>
        <td class="right muted">{{ $p->stock_minimo }}</td>
        <td>
          <span class="stock-badge {{ $p->stock_bajo || $p->stock === 0 ? 'stock-low' : 'stock-ok' }}">{{ $p->stock === 0 ? 'Sin stock' : ($p->stock_bajo ? 'Bajo' : 'OK') }}</span>
        </td>
      </tr>
      @empty
      <tr class="table-empty"><td colspan="10">No hay productos que coincidan con los filtros.</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
  {{ $productos->links('partials.paginacion') }}
</div>
</div>

<div class="card card-flush">
  <div class="card-head">
    <h2>Historial de ingresos</h2>
    <span class="chip">{{ $ingresos->total() }} entrada(s)</span>
  </div>
  <div class="table-responsive">
  <table>
    <thead>
      <tr>
        <th class="nowrap">Fecha</th>
        <th>Producto</th>
        <th class="right">Unidades ingresadas</th>
        <th>Usuario</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($ingresos as $ingreso)
      <tr>
        <td class="num muted nowrap">{{ fechaCorta($ingreso->created_at) }}</td>
        <td><strong>{{ $ingreso->producto->nombre ?? '—' }}</strong> <span class="muted">{{ $ingreso->producto->codigo ?? '' }}</span></td>
        <td class="right"><strong>{{ $ingreso->cantidad }}</strong></td>
        <td class="muted">{{ $ingreso->usuario->nombre ?? '—' }}</td>
      </tr>
      @empty
      <tr class="table-empty"><td colspan="4">Aún no hay ingresos registrados.</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
  {{ $ingresos->links('partials.paginacion') }}
</div>

<div class="card card-flush">
  <div class="card-head">
    <h2>Historial de precios</h2>
    <span class="chip">{{ $historialPrecios->total() }} cambio(s)</span>
  </div>
  <div class="table-responsive">
  <table>
    <thead>
      <tr>
        <th class="nowrap">Fecha</th>
        <th>Producto</th>
        <th class="right">Precio anterior</th>
        <th class="right">Precio nuevo</th>
        <th>Usuario</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($historialPrecios as $h)
      <tr>
        <td class="num muted nowrap">{{ fechaCorta($h->created_at) }}</td>
        <td><strong>{{ $h->producto->nombre ?? '—' }}</strong> <span class="muted">{{ $h->producto->codigo ?? '' }}</span></td>
        <td class="right muted">{{ dinero($h->precio_anterior) }}</td>
        <td class="right"><strong>{{ dinero($h->precio_nuevo) }}</strong></td>
        <td class="muted">{{ $h->usuario->nombre ?? '—' }}</td>
      </tr>
      @empty
      <tr class="table-empty"><td colspan="5">Aún no hay cambios de precio registrados.</td></tr>
      @endforelse
    </tbody>
  </table>
  </div>
  {{ $historialPrecios->links('partials.paginacion') }}
</div>

@if ($puedeRegistrarIngreso)
<dialog class="app-dialog" id="inventario-ingreso-modal" aria-labelledby="inventario-ingreso-title"
        @if ($errors->any()) data-open-on-load @endif>
  <div class="app-dialog-head">
    <h3 id="inventario-ingreso-title">Ingresar productos</h3>
    <button type="button" class="app-dialog-close" data-inventario-ingreso-close
            aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  <p class="muted">Agrega uno o varios productos. Los productos personalizados no manejan stock: se fabrican a pedido y solo figuran en el Catálogo.</p>
  <div class="field">
    <label for="inventario-ingreso-usuario">Registrado por</label>
    <input id="inventario-ingreso-usuario" type="text"
           value="{{ auth()->user()->nombre }} ({{ auth()->user()->rol }})" readonly>
  </div>
  <form method="POST" action="{{ route('inventario.ingresos.bulk.store') }}">
    @csrf
    <div class="inventario-ingresos-list" data-ingresos-list>
      @foreach ($filasIngreso as $indice => $entrada)
      @php
          $productoSeleccionado = $entrada['producto_id'] ?? '';
          $cantidadIngresada = $entrada['cantidad'] ?? '';
          $productoSeleccionado = is_scalar($productoSeleccionado) ? $productoSeleccionado : '';
          $cantidadIngresada = is_scalar($cantidadIngresada) ? $cantidadIngresada : '';
      @endphp
      <div class="inventario-ingreso-row" data-ingreso-row>
        <div class="field">
          <label for="ingreso-producto-{{ $indice }}" data-ingreso-product-label>Producto {{ $loop->iteration }}</label>
          <input type="search" class="option-search" data-filtro="ingreso-producto-{{ $indice }}"
                 placeholder="Buscar producto…" aria-label="Buscar producto para ingreso">
          <select id="ingreso-producto-{{ $indice }}" name="entradas[{{ $indice }}][producto_id]" required>
            <option value="">Selecciona un producto</option>
            @foreach ($productosParaIngreso as $productoIngreso)
            <option value="{{ $productoIngreso->id }}"
                    {{ (string) $productoSeleccionado === (string) $productoIngreso->id ? 'selected' : '' }}>
              {{ $productoIngreso->codigo ? $productoIngreso->codigo . ' · ' : '' }}{{ $productoIngreso->nombre }}{{ $productoIngreso->activo ? '' : ' — producción pendiente' }}
            </option>
            @endforeach
          </select>
        </div>
        <div class="field">
          <label for="ingreso-cantidad-{{ $indice }}" data-ingreso-quantity-label>Cantidad</label>
          <input id="ingreso-cantidad-{{ $indice }}" type="number" name="entradas[{{ $indice }}][cantidad]"
                 value="{{ $cantidadIngresada }}" min="1" max="100000" required>
        </div>
        <button type="button" class="btn btn-outline btn-small" data-ingreso-remove
                @if (count($filasIngreso) <= 1) hidden @endif>Quitar</button>
      </div>
      @endforeach
    </div>
    <template data-ingreso-template>
      <div class="inventario-ingreso-row" data-ingreso-row>
        <div class="field">
          <label data-ingreso-product-label>Producto</label>
          <input type="search" class="option-search" data-filtro="ingreso-producto-template"
                 placeholder="Buscar producto…" aria-label="Buscar producto para ingreso">
          <select required>
            <option value="">Selecciona un producto</option>
            @foreach ($productosParaIngreso as $productoIngreso)
            <option value="{{ $productoIngreso->id }}">
              {{ $productoIngreso->codigo ? $productoIngreso->codigo . ' · ' : '' }}{{ $productoIngreso->nombre }}{{ $productoIngreso->activo ? '' : ' — producción pendiente' }}
            </option>
            @endforeach
          </select>
        </div>
        <div class="field">
          <label data-ingreso-quantity-label>Cantidad</label>
          <input type="number" min="1" max="100000" required>
        </div>
        <button type="button" class="btn btn-outline btn-small" data-ingreso-remove>Quitar</button>
      </div>
    </template>
    <button type="button" class="btn btn-outline btn-small" data-ingreso-add>Agregar otro producto</button>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Guardar ingresos</button>
    </div>
  </form>
</dialog>
@endif
@endsection
