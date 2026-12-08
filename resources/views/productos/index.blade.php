@extends('layouts.app')
@section('titulo', 'Catálogo')
@section('nav', 'catalogo')
@section('sub', 'Administración de productos bordados')
@section('body-class', 'con-buscador-arriba')
@section('buscador-encabezado')
{{-- El campo pertenece al formulario de filtros (form=...): se combina con categoría, color, etc. --}}
<div class="clientes-appbar-search" role="search">
  <label for="buscar-catalogo">Buscar</label>
  <input id="buscar-catalogo" type="search" name="buscar" form="catalogo-filtros" value="{{ $buscar }}"
         placeholder="Nombre o código del producto…" maxlength="100" autocomplete="off">
  <div class="clientes-appbar-actions">
    <button class="btn btn-primary btn-small" type="submit" form="catalogo-filtros">Buscar</button>
  </div>
</div>
@endsection

@section('contenido')
@php
    $categoriasCatalogo = \App\Models\Producto::CATEGORIAS;
    $coloresCatalogo = \App\Models\Producto::COLORES;
    $esAdmin = $puedeGestionar = Gate::allows('catalogo.editar');
    $colorSeleccionado = old('color', $editando->color ?? '');
    $colorActualPersonalizado = $editando && !in_array($editando->color, $coloresCatalogo, true);
@endphp


<div>

  <div class="stack">

    <div class="card">
      <form method="GET" action="{{ route('productos.index') }}" class="filters" id="catalogo-filtros"
            data-live-search-form data-live-target="productos">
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
            <label>Tipo</label>
            <select name="tipo">
              <option value="" {{ $tipoFiltro === '' ? 'selected' : '' }}>Todos</option>
              @foreach ($tipos as $clave => $etiqueta)
              <option value="{{ $clave }}" {{ $tipoFiltro === $clave ? 'selected' : '' }}>{{ $etiqueta }}</option>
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
        <div class="filters-actions">
          <button type="submit" class="btn btn-primary">Filtrar</button>
          <a href="{{ route('productos.index') }}" class="btn btn-outline">Limpiar</a>
        </div>
      </form>
    </div>

    <div class="stack" data-live-results="productos" aria-live="polite">
    @if ($hayFiltros)
    <div class="filters-result"><strong>{{ $productos->total() }}</strong> producto(s) con los filtros aplicados.</div>
    @endif
    <div class="card card-flush">
      <div class="card-head">
        <h2>Productos</h2>
        <span class="chip">{{ $productos->total() }} activo(s)</span>
      </div>
      <div class="table-responsive">
        <table>
          <thead>
            <tr>
              <th class="nowrap">Imagen</th>
              <th>Código</th>
              <th>Nombre</th>
              <th>Categoría</th>
              <th>Color</th>
              <th>Tipo</th>
              <th class="right">Precio</th>
              <th class="nowrap">Acciones</th>
            </tr>
          </thead>
          <tbody>
          @forelse ($productos as $p)
            <tr>
              <td>
                <img src="{{ $p->imagen_url }}"
                     alt="{{ $p->nombre }}"
                     style="width:44px;height:44px;object-fit:cover;border-radius:var(--r-sm);border:1px solid var(--line-soft);">
              </td>
              <td class="muted">{{ $p->codigo ?: '—' }}</td>
              <td><strong>{{ $p->nombre }}</strong></td>
              <td class="muted">{{ $p->categoria ?? 'Otros' }}</td>
              <td>
                <span class="color-badge">
                  <span class="color-dot color-{{ $p->color ?? 'Otro' }}"@if (\App\Models\Producto::esHex($p->color)) style="background:{{ $p->color }}"@endif></span>
                  {{ $p->color ?? 'Otro' }}
                </span>
              </td>
              <td>
                <span class="chip {{ ['generico' => 'chip-warn', 'personalizado' => 'chip-quiet', 'catalogo' => 'chip-soft'][$p->tipo_clave] }}">{{ $p->tipo_producto }}</span>
              </td>
              <td class="right">
                <strong class="nowrap">{{ dinero($p->precio) }}</strong>
                @if ($esAdmin && $p->ultimoCambioPrecio)
                  <div class="muted" style="font-size:11px;">{{ $p->ultimoCambioPrecio->usuario->nombre ?? '—' }}<br><span class="nowrap">{{ $p->ultimoCambioPrecio->created_at->format('d/m/Y H:i') }}</span></div>
                @endif
              </td>
              <td class="nowrap">
                <div class="row-actions row-actions-linea">
                  <a class="btn btn-outline btn-small" href="{{ route('productos.show', $p) }}">Ver</a>
                  @if ($puedeGestionar)
                  <a class="btn btn-outline btn-small" href="{{ route('productos.edit', $p) }}">Editar</a>
                  @if ($esAdmin)
                  <form method="POST" action="{{ route('productos.destroy', $p) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-wine btn-small"
                            data-confirm="¿Eliminar “{{ $p->nombre }}” del catálogo?">Eliminar</button>
                  </form>
                  @endif
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr class="table-empty"><td colspan="8">No hay productos que coincidan con los filtros.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
      {{ $productos->links('partials.paginacion') }}
    </div>
    </div>

  </div>

  @if ($puedeGestionar)
  <dialog class="app-dialog" id="producto-modal" aria-labelledby="producto-modal-title"
          @if ($editando || $abrirModal || $errors->any()) data-open-on-load @endif>
    <div class="app-dialog-head">
      <h3 id="producto-modal-title">{{ $editando ? 'Editar producto' : 'Nuevo producto' }}</h3>
      @if ($editando)
      <a class="app-dialog-close" href="{{ route('productos.index') }}" aria-label="Cancelar edición" title="Cancelar edición">&times;</a>
      @else
      <button type="button" class="app-dialog-close" data-product-modal-close aria-label="Cerrar ventana" title="Cerrar">&times;</button>
      @endif
    </div>
    <form method="POST" action="{{ $editando ? route('productos.update', $editando) : route('productos.store') }}" enctype="multipart/form-data"
          @if ($editando && $esAdmin) data-confirmar-cambio-tipo @endif>
      @csrf
      @if ($editando) @method('PUT') @endif

      @if ($editando)
      <div class="field">
        <label>Tipo de producto</label>
        <select name="tipo" data-producto-tipo data-categoria-personalizada="{{ \App\Models\Producto::CATEGORIA_PERSONALIZADA }}"
                @if ($esAdmin) data-tipo-original="{{ $editando->tipo_clave }}" @endif>
          @foreach (\App\Models\Producto::tiposElegibles($editando) as $clave => $etiqueta)
          <option value="{{ $clave }}" {{ old('tipo', $editando->tipo_clave) === $clave ? 'selected' : '' }}>{{ $etiqueta }}{{ $clave === 'generico' ? ' (actual)' : '' }}</option>
          @endforeach
        </select>
        <div class="hint">Definido: se vende tal cual. Personalizado: se completa a partir de un pedido de producto personalizado.</div>
      </div>
      @else
      <div class="field">
        <label>Tipo de producto</label>
        <select name="tipo" data-producto-tipo data-categoria-personalizada="{{ \App\Models\Producto::CATEGORIA_PERSONALIZADA }}">
          @foreach (\App\Models\Producto::tiposElegibles() as $clave => $etiqueta)
          <option value="{{ $clave }}" {{ old('tipo', 'catalogo') === $clave ? 'selected' : '' }}>{{ $etiqueta }}</option>
          @endforeach
        </select>
        <div class="hint">Definido: se vende tal cual. Personalizado: se completa a partir de un pedido de producto personalizado.</div>
      </div>
      @endif

      <div class="field">
        <label>Código</label>
        @if ($editando)
          <input type="text" value="{{ $editando->codigo }}" disabled>
          @if ($bloqueado)
            <div class="hint">Tiene ventas o pedidos: el nombre, la categoría y el color no se pueden cambiar.</div>
          @endif
        @else
          <div class="hint">Se genera automáticamente según la categoría y el color (ej. EAROJ001).</div>
        @endif
      </div>

      <div class="field">
        <label>Nombre del producto</label>
        <input type="text" name="nombre" value="{{ old('nombre', $editando->nombre ?? '') }}" placeholder="Ej. Camisa Aventureros" minlength="2" maxlength="150" required @disabled($bloqueado)>
      </div>

      <div class="field">
        <label>Categoría</label>
        <select name="categoria" @disabled($bloqueado)>
          @foreach ($categoriasCatalogo as $cat)
          <option value="{{ $cat }}" {{ (old('categoria', $editando->categoria ?? '') === $cat) ? 'selected' : '' }}>{{ $cat }}</option>
          @endforeach
        </select>
      </div>

      <div class="field">
        <label>Color</label>
        <select name="color" data-color-otro-select @disabled($bloqueado)>
          @foreach ($coloresCatalogo as $clr)
          <option value="{{ $clr }}" {{ ($colorSeleccionado === $clr) ? 'selected' : '' }}>{{ $clr }}</option>
          @endforeach
          @if ($colorActualPersonalizado)
          <option value="{{ $editando->color }}" {{ ($colorSeleccionado === $editando->color) ? 'selected' : '' }}>{{ $editando->color }}</option>
          @endif
        </select>
        <div class="field" data-color-otro-field hidden>
          <label for="otro_color">Especificar otro color</label>
          <input type="text" id="otro_color" name="otro_color" value="{{ old('otro_color', $colorActualPersonalizado ? $editando->color : '') }}"
                 minlength="2" maxlength="40" placeholder="Ej. Turquesa" @disabled($bloqueado)
                 @unless (($editando->color ?? null) === 'Otro') data-requerido-si-otro @endunless>
          <div class="hint">Escribe el nombre del color.</div>
          @error('otro_color')<div class="field-error">{{ $message }}</div>@enderror
        </div>
      </div>

      <div class="field">
        <label for="producto-precio">Precio (Bs)</label>
        <input id="producto-precio" type="number" name="precio" value="{{ old('precio', $editando ? number_format($editando->precio, 2, '.', '') : '') }}"
               min="0.01" max="99999999" step="0.01" placeholder="0.00" {{ $editando ? '' : 'required' }}>
        @if ($editando)<div class="hint">Si no lo cambias, se conserva. Cada cambio queda registrado con tu usuario y la fecha; las ventas y pedidos ya registrados mantienen su precio.</div>@endif
        @error('precio')<div class="field-error">{{ $message }}</div>@enderror
      </div>

      @unless ($editando)
      <div class="field" data-origen-pedido hidden>
        <label for="pedido-origen">Pedido personalizado de origen</label>
        <select id="pedido-origen" name="pedido_origen_id" data-origen-select>
          <option value="">No usar un pedido (crear un producto nuevo)</option>
          @foreach ($pedidosPersonalizados as $pe)
            @foreach ($pe->items as $it)
            @php
              $pr = $it->producto;
              $detalle = 'Pedido Nº ' . $pe->id . ' · Cliente: ' . ($pe->cliente->nombre ?? '—')
                  . ' · Cantidad: ' . $it->cantidad . ' · ' . $it->detalle
                  . ' · Entrega: ' . fechaCorta($pe->fecha_entrega) . ' · Descripción: ' . $it->diseno
                  . ' · Base genérica: ' . ($pe->productoBase->nombre ?? 'Ninguna')
                  . ' · ' . ($pr?->activo ? 'Ya figura en el catálogo' : 'Aún no está en el catálogo');
              $marcado = (string) old('pedido_origen_id') === (string) $pe->id
                  && in_array((string) old('pedido_item_origen_id'), ['', (string) $it->id], true);
            @endphp
            @continue(!$pr)
            <option value="{{ $pe->id }}" data-item="{{ $it->id }}" {{ $marcado ? 'selected' : '' }}
                    data-nombre="{{ $pr->nombre }}" data-categoria="{{ $pr->categoria }}" data-color="{{ $pr->color }}"
                    data-precio="{{ number_format($pr->precio, 2, '.', '') }}" data-imagen="{{ $pr->imagen && $pr->imagen !== 'sin-imagen.png' ? $pr->imagen_url : '' }}" data-detalle="{{ $detalle }}">
              Pedido Nº {{ $pe->id }} · {{ $pr->nombre }} ({{ $pr->color }}) · {{ $pe->cliente->nombre ?? '—' }}
            </option>
            @endforeach
          @endforeach
        </select>
        <input type="hidden" name="pedido_item_origen_id" value="{{ old('pedido_item_origen_id') }}" data-origen-item>
        <div class="hint" data-origen-detalle hidden></div>
        <div class="hint">
          @if ($pedidosPersonalizados->isEmpty())
            No hay pedidos personalizados por publicar.
          @else
            Trae lo que registró el vendedor. Al guardar, ese producto se publica en el catálogo, sin duplicarlo; nombre, categoría y color no cambian.
          @endif
        </div>
      </div>
      @endunless
      <div data-campos-stock>
      @if ($esAdmin && !$editando)
      <div class="form-row">
        <div class="field">
          <label>Stock inicial</label>
          <input type="number" name="stock" min="0" max="100000" value="{{ old('stock', 0) }}" required>
        </div>
        <div class="field">
          <label>Stock mínimo (alerta)</label>
          <input type="number" name="stock_minimo" min="0" max="100000" value="{{ old('stock_minimo', 5) }}" required>
        </div>
      </div>
      @else
      <div class="field">
        <label>Stock mínimo (alerta)</label>
        <input type="number" name="stock_minimo" min="0" max="100000" value="{{ old('stock_minimo', $editando->stock_minimo ?? 5) }}" required>
        <div class="hint">
          @if ($editando)
            Stock actual: <strong>{{ $editando->stock }}</strong> u. Para cambiarlo usa Inventario (entradas o ajuste).
          @else
            El stock se registra desde Inventario mediante entradas.
          @endif
        </div>
      </div>
      @endif
      </div>
      <div class="field" data-sin-stock hidden><div class="hint">Producto personalizado: se fabrica a pedido. Queda registrado en el catálogo sin stock ni cantidades.</div></div>

      <div class="field">
        <label>Imagen del producto</label>
        <input type="file" name="imagen" accept=".jpg,.jpeg,.png,.webp">
        @unless ($editando)
        <div data-origen-imagen hidden>
          <img alt="Imagen registrada en el pedido" style="width:88px;height:88px;object-fit:cover;border-radius:var(--r-sm);border:1px solid var(--line-soft);margin-top:8px;">
          <div class="hint">Imagen registrada en el pedido: se conserva. Elige un archivo solo si quieres reemplazarla.</div>
        </div>
        @endunless
        @if ($editando && $editando->imagen)
          <img src="{{ $editando->imagen_url }}" alt="{{ old('nombre', $editando->nombre ?? '') }}"
               style="width:88px;height:88px;object-fit:cover;border-radius:var(--r-sm);border:1px solid var(--line-soft);margin-top:8px;">
        @endif
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block" data-producto-guardar
                data-confirm="{{ $editando ? '¿Guardar los cambios del producto?' : '¿Agregar este producto al catálogo?' }}">{{ $editando ? 'Guardar cambios' : 'Agregar producto' }}</button>
        @if ($editando)
          <a href="{{ route('productos.index') }}" class="btn btn-outline btn-block">Cancelar edición</a>
        @endif
      </div>
    </form>
  </dialog>
  @endif

</div>
@endsection
