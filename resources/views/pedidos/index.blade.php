@extends('layouts.app')
@section('titulo', 'Pedidos')
@section('nav', 'pedidos')
@section('sub', 'Pedidos de productos definidos y personalizados')

@section('contenido')

  <div class="card card-flush" id="pedidos-registrados">
    <div class="card-head">
      <h2>Pedidos registrados</h2>
      <span class="chip">{{ $pedidos->total() }} pedido(s)</span>
    </div>
    <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Nº</th>
          <th>Cliente</th>
          <th>Tipo</th>
          <th hidden>Prioridad</th>
          <th>Productos solicitados</th>
          <th class="nowrap">Pedido</th>
          <th class="nowrap">Entrega</th>
          <th class="right">Total</th>
          <th class="right">Adelanto</th>
          <th class="right">Saldo</th>
          <th class="nowrap">Estado</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($pedidos as $p)
        @php $items = $p->items_lista; $atrasado = $p->atrasado; @endphp
        <tr>
          <td class="num muted">{{ $p->id }}</td>
          <td><strong>{{ $p->cliente->nombre ?? '—' }}</strong></td>
          <td><span class="chip chip-soft">{{ $tiposPedido[$p->tipo_pedido] ?? $p->tipo_pedido }}</span></td>
          <td hidden>
            <span class="chip {{ $p->priorizado ? 'chip-warn' : 'chip-soft' }}">{{ $p->priorizado ? 'Prioritario' : 'Normal' }}</span>
          </td>
          <td>
            @if ($items)
              @foreach ($items as $item)<div>{{ $item }}</div>@endforeach
            @else
              <span class="muted">Sin items</span>
            @endif
            @if ($p->tipo_pedido === 'personalizado')
              <div class="muted">Base genérica: {{ $p->productoBase->nombre ?? 'Ninguna' }}</div>
              @include('pedidos.partials.detalle-personalizado', ['pedido' => $p, 'conImagen' => true])
            @endif
          </td>
          <td class="num muted nowrap">{{ fechaCorta($p->created_at) }}</td>
          <td class="num nowrap{{ $atrasado ? '' : ' muted' }}" {{ $atrasado ? 'style="color:var(--wine);font-weight:600;"' : '' }}>
            {{ fechaCorta($p->fecha_entrega) }}
            @if ($atrasado)<br><span style="font-size:11px;">atrasado</span>@endif
          </td>
          <td class="right">{{ dinero($p->total_pedido) }}</td>
          <td class="right muted">{{ dinero($p->adelanto) }}</td>
          <td class="right">@if ($p->saldo > 0)<strong>{{ dinero($p->saldo) }}</strong>@else<span class="muted">Pagado</span>@endif</td>
          <td class="nowrap">
            @php
              $editable = Gate::allows('pedidos.editar') && !$p->cerrado;
              // En los personalizados el estado lo mueve el Administrador (Aprobar y Entregar): el Vendedor solo lo ve o cancela.
              $eligeEstado = $editable && $p->tipo_pedido !== 'personalizado';
            @endphp
            <div class="pedido-estado">
            <div class="row-actions">
              @if ($eligeEstado)
                <form method="POST" action="{{ route('pedidos.estado', $p) }}">
                  @csrf @method('PATCH')
                  <select name="estado" data-autosubmit aria-label="Estado del pedido {{ $p->id }}" style="height:var(--h-sm);font-size:12px;">
                    @foreach ($estadosManuales as $k => $l)
                      <option value="{{ $k }}" {{ $k === $p->estado ? 'selected' : '' }}>{{ $l }}</option>
                    @endforeach
                  </select>
                </form>
              @else
                <span class="estado-tag estado-{{ $p->estado_clave }}">{{ $p->estado_etiqueta }}</span>
              @endif
              @if ($editable)
                <form method="POST" action="{{ route('pedidos.estado', $p) }}">
                  @csrf @method('PATCH')
                  <input type="hidden" name="estado" value="Cancelado">
                  <button type="submit" class="btn btn-wine btn-small"
                          data-confirm="¿Cancelar el pedido Nº {{ $p->id }} de {{ $p->cliente->nombre ?? 'este cliente' }}? No se podrá reabrir.">Cancelar</button>
                </form>
              @endif
            </div>
            @if ($p->dias_retraso > 0)
              <span style="font-size:11px;color:var(--wine);font-weight:600;">con retraso ({{ $p->dias_retraso }} {{ $p->dias_retraso === 1 ? 'día' : 'días' }})</span>
            @endif
            @if ($p->venta_id)
              <a href="{{ route('facturas.show', $p->venta_id) }}" style="font-size:11px;">✓ Facturado</a>
            @endif
            @include('pedidos.partials.aprobacion', ['p' => $p])
            </div>
          </td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="10">Aún no hay pedidos registrados.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
    {{ $pedidos->links('partials.paginacion') }}
  </div>

  @if ($registro)
  <dialog class="app-dialog" id="pedido-modal" aria-labelledby="pedido-modal-title" data-open-on-load>
    <div class="app-dialog-head">
      <h3 id="pedido-modal-title">{{ $registro === 'definido' ? 'Pedido de producto definido' : 'Pedido de producto personalizado' }}{{ $registro === 'personalizado' && old('pedido_origen_id') ? ' · corrige el rechazado Nº ' . (int) old('pedido_origen_id') : '' }}</h3>
      <a class="app-dialog-close" href="{{ route('pedidos.index') }}" aria-label="Cerrar ventana" title="Cerrar">&times;</a>
    </div>
    @if ($registro === 'definido')
    <div class="field"><div class="hint">Si hay stock disponible, el pedido queda Listo y sus cantidades pasan a <b>reserva</b>: siguen en el inventario y el stock baja solo cuando se factura la venta. Si no alcanza, queda Pendiente y pasa solo a Listo cuando el inventario cubra todas sus cantidades; el stock vuelve a verificarse al vender.</div></div>

    <form method="POST" action="{{ route('pedidos.carrito.agregar') }}">
      @csrf
      <div class="field">
        <label for="pedido-producto">Producto</label>
        <input class="pedido-search" type="search" data-filtro="pedido-producto" placeholder="Buscar por código o nombre…" aria-label="Buscar producto">
        <select name="producto_id" id="pedido-producto" required>
          @foreach ($productos as $p)
            <option value="{{ $p->id }}">{{ $p->codigo }} — {{ $p->nombre }} (stock {{ $p->stock }} · en reserva {{ $reservado[$p->id] ?? 0 }})</option>
          @endforeach
        </select>
      </div>
      <div class="form-row">
        <div class="field"><label>Cantidad</label><input type="number" name="cantidad" value="1" min="1"></div>
        <div class="field">
          <label>&nbsp;</label>
          <button type="submit" class="btn btn-outline btn-block">Añadir al carrito</button>
        </div>
      </div>
    </form>

    <div class="pedido-form-section">
      <div class="section-head"><h2>Carrito del pedido</h2></div>
      @if (empty($carrito))
        <div class="empty pedido-cart-empty">{{ icono('caja', 26) }}El carrito está vacío.</div>
      @else
        @foreach ($carrito as $i => $l)
          <div class="cart-line">
            <div class="pedido-cart-line-main">
              <span>{{ $l['nombre'] }}<br><small class="muted">Precio unitario: {{ dinero($l['precio']) }}</small></span>
              <form method="POST" action="{{ route('pedidos.carrito.actualizar', $i) }}" class="pedido-cart-quantity">
                @csrf @method('PATCH')
                <input type="number" name="cantidad" value="{{ (int)$l['cantidad'] }}" min="0" step="1">
                <button type="submit" class="btn btn-outline btn-small">Guardar</button>
              </form>
            </div>
            <span class="cart-amount">
              {{ dinero($l['cantidad'] * $l['precio']) }}
              <form method="POST" action="{{ route('pedidos.carrito.quitar', $i) }}">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-wine btn-small btn-icon" title="Quitar del carrito" aria-label="Quitar del carrito">{{ icono('cerrar', 13) }}</button>
              </form>
            </span>
          </div>
        @endforeach
        <div class="cart-total"><span>Total</span><span>{{ dinero($totalCarrito) }}</span></div>

        <div class="table-responsive pedido-reserva">
          <table>
            <thead>
              <tr>
                <th>Producto</th><th class="right">Pedido</th><th class="right">Stock</th>
                <th class="right">En reserva</th><th class="right">Disponible</th><th>Resultado</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($detalleReserva as $d)
              <tr>
                <td>{{ $d['producto']->nombre }}</td>
                <td class="right">{{ $d['pedido'] }}</td>
                <td class="right">{{ $d['stock'] }}</td>
                <td class="right">
                  {{ $d['reservado'] }}
                  @foreach ($d['detalle'] as $linea)<div class="muted" style="font-size:11px;">{{ $linea }}</div>@endforeach
                </td>
                <td class="right">{{ $d['disponible'] }}</td>
                <td>
                  @if ($d['falta'] === 0)
                    <span class="chip chip-quiet">Hay stock</span>
                  @else
                    <span class="chip chip-warn">Faltan {{ $d['falta'] }}</span>
                  @endif
                </td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @if ($detalleReserva->every(fn ($d) => $d['falta'] === 0))
          <div class="hint">Este pedido quedará <b>Listo</b>: sus cantidades se pondrán en reserva y el stock no baja hasta facturar la venta.</div>
        @else
          <div class="hint">Falta stock en algún producto: el pedido quedará <b>Pendiente</b>, sin reservar nada, y pasará solo a Listo cuando el inventario alcance.</div>
        @endif
      @endif
    </div>

    <form method="POST" action="{{ route('pedidos.store') }}" class="pedido-form-section">
      @csrf
      <input type="hidden" name="estado" value="Pendiente">
      @include('partials.cliente-selector', ['clientes' => $clientes, 'prefijoCliente' => 'pedido-definido'])
      <div class="form-row">
        <div class="field"><label>Fecha de entrega</label><input type="date" name="fecha_entrega" value="{{ old('fecha_entrega') }}" required></div>
      </div>
      <div class="form-row">
        <div class="field">
          <label>Adelanto (Bs)</label>
          <input type="number" step="0.01" min="{{ $minimoAdelanto }}" name="adelanto" value="{{ old('adelanto', $minimoAdelanto) }}" required>
          <div class="hint">Mínimo 50 % del total: {{ dinero($minimoAdelanto) }}</div>
        </div>
        <div class="field">
          <label class="checkbox-field">
            <input type="checkbox" name="priorizado" value="1" {{ old('priorizado') ? 'checked' : '' }}>
            Marcar como prioritario
          </label>
          <div class="hint">Si comparten fecha de entrega, los prioritarios aparecen primero.</div>
        </div>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-block" data-confirm="¿Registrar el pedido de producto definido por {{ dinero($totalCarrito) }}? Revisa cantidades, fecha de entrega y adelanto.">Confirmar pedido de producto definido</button>
      </div>
    </form>
    @elseif ($registro === 'personalizado')
      <div class="field"><div class="hint">Agrega uno o varios productos, cada uno con sus colores y su diseño. Quedan registrados en el catálogo como productos personalizados, sin stock; el administrador aprueba el pedido y, cuando lo entrega, queda Listo para facturar. Los personalizados se fabrican a pedido: no usan stock del inventario.</div></div>
      <form method="POST" action="{{ route('pedidos.personalizado.store') }}" enctype="multipart/form-data" data-pedido-personalizado>
        @csrf
        <input type="hidden" name="estado" value="Pendiente">
        <input type="hidden" name="pedido_origen_id" value="{{ old('pedido_origen_id') }}">

        @include('partials.cliente-selector', ['clientes' => $clientes, 'prefijoCliente' => 'pedido-personalizado'])

        {{-- Oculto a pedido: la base genérica es opcional (vacía = "Ninguna"). La lógica sigue disponible. --}}
        <div class="field" hidden>
          <label for="pedido-producto-base">Producto genérico base</label>
          <input class="pedido-search" type="search" data-filtro="pedido-producto-base" placeholder="Buscar base genérica…" aria-label="Buscar producto genérico base">
          <select id="pedido-producto-base" name="producto_base_id" data-producto-base>
            <option value="">Selecciona una base genérica</option>
            <option value="ninguna" data-producto-base-ninguna data-filtro-siempre
                    {{ (string) old('producto_base_id') === 'ninguna' ? 'selected' : '' }}>Ninguna</option>
            @foreach ($productosGenericos as $base)
              <option value="{{ $base->id }}" data-nombre="{{ $base->nombre }}" data-color="{{ $base->color }}"
                      {{ (string) old('producto_base_id') === (string) $base->id ? 'selected' : '' }}>
                {{ $base->codigo }} — {{ $base->nombre }} ({{ $base->color }})
              </option>
            @endforeach
          </select>
          @if ($productosGenericos->isEmpty())
            <div class="hint">Puedes elegir “Ninguna”{!! Gate::allows('catalogo.registrar')
              ? ' o <a href="' . e(route('productos.index', ['nuevo' => 1])) . '">crear un producto y marcarlo como genérico</a>'
              : '; pide al administrador o al almacenero que cree una base genérica' !!}.</div>
          @else
            <div class="hint">La base solo sirve como referencia; también puedes elegir “Ninguna”.</div>
          @endif
        </div>
        @php $productosForm = array_values(array_filter((array) old('productos'), 'is_array')) ?: [[]]; @endphp
        <div data-productos-personalizados data-maximo="{{ \App\Models\Pedido::MAXIMO_PRODUCTOS }}">
          @foreach ($productosForm as $i => $d)
            @include('pedidos.partials.producto-personalizado', ['i' => $i, 'd' => $d])
          @endforeach
        </div>
        <template data-producto-plantilla>
          @include('pedidos.partials.producto-personalizado', ['i' => '__i__', 'd' => []])
        </template>
        <button type="button" class="btn btn-outline btn-block producto-agregar" data-agregar-producto>+ Agregar otro producto</button>
        <div class="form-row">
          <div class="field">
            <label>Fecha de entrega</label>
            <input type="date" name="fecha_entrega" value="{{ old('fecha_entrega') }}" required>
          </div>
          <div class="field">
            <label>Adelanto (Bs)</label>
            <input type="number" name="adelanto" value="{{ old('adelanto', $minimoPersonalizado) }}" min="{{ $minimoPersonalizado }}" step="0.01" required data-adelanto-personalizado>
            <div class="hint" data-resumen-personalizado>Total y adelanto mínimo se calculan según cantidad, tamaño y precio.</div>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-block" data-confirm="¿Registrar este pedido personalizado y guardar sus productos en el catálogo?">Confirmar pedido de producto personalizado</button>
        </div>
      </form>
    @endif
  </dialog>
  @endif

@can('pedidos.aprobar')
<dialog class="app-dialog" id="rechazar-modal" aria-labelledby="rechazar-titulo">
  <div class="app-dialog-head">
    <h3 id="rechazar-titulo">No aprobar pedido</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  {{-- La acción la pone app.js con el data-accion del botón de cada fila (ruta pedidos.rechazar). --}}
  <form method="POST" action="">
    @csrf
    <p class="hint" style="margin:0 0 12px;">Pedido <strong data-dialogo-etiqueta></strong>. Quedará <b>Rechazado</b> y guardado con este justificativo; el vendedor podrá volver a hacerlo corregido.</p>
    <div class="field">
      <label for="rechazar-motivo">Justificativo del rechazo</label>
      <textarea id="rechazar-motivo" name="motivo" rows="3" maxlength="255" required placeholder="Ej.: falta confirmar el color de fondo"></textarea>
    </div>
    <div class="confirm-actions">
      <button type="button" class="btn btn-outline" data-cerrar-dialogo>Cancelar</button>
      <button type="submit" class="btn btn-wine">Confirmar no aprobación</button>
    </div>
  </form>
</dialog>
@endcan
@endsection
