@extends('layouts.app')
@section('titulo', 'Ventas')
@section('nav', 'ventas')
@section('sub', 'Historial de ventas registradas')

@section('contenido')
@php
    $filasModalVenta = old('productos', []);
    $filasModalVenta = is_array($filasModalVenta) ? array_values(array_filter($filasModalVenta, 'is_array')) : [];
    if ($filasModalVenta === []) {
        $filasModalVenta = [['producto_id' => '', 'cantidad' => 1]];
    }
    $descuentoModal = old('descuento', 0);
    $descuentoModal = is_scalar($descuentoModal) ? $descuentoModal : 0;
@endphp
@if ($modalVenta === 'directa')
<dialog class="app-dialog" id="venta-directa-modal" aria-labelledby="venta-directa-title" data-open-on-load>
  <div class="app-dialog-head">
    <h3 id="venta-directa-title">Registrar venta directa</h3>
    <a class="app-dialog-close" href="{{ route('ventas.index') }}" aria-label="Cerrar ventana" title="Cerrar">&times;</a>
  </div>
  @include('partials.mensajes')
  <form method="POST" action="{{ route('ventas.store', ['modal_venta' => 'directa']) }}">
    @csrf
    @include('partials.cliente-selector', ['clientes' => $clientes, 'prefijoCliente' => 'venta-directa'])
    <h4 class="venta-modal-subtitle">Productos</h4>
    <div class="venta-modal-productos" data-venta-productos-list>
      @foreach ($filasModalVenta as $indice => $linea)
      @php
          $productoModalId = $linea['producto_id'] ?? '';
          $cantidadModal = $linea['cantidad'] ?? 1;
          $productoModalId = is_scalar($productoModalId) ? $productoModalId : '';
          $cantidadModal = is_scalar($cantidadModal) ? $cantidadModal : 1;
      @endphp
      <div class="venta-modal-product-row" data-venta-product-row>
        <div class="field">
          <label for="venta-modal-producto-{{ $indice }}" data-venta-product-label>Producto {{ $loop->iteration }}</label>
          <input type="search" data-venta-product-search placeholder="Buscar por código o nombre…"
                 aria-label="Buscar producto" class="venta-product-search">
          <select id="venta-modal-producto-{{ $indice }}" name="productos[{{ $indice }}][producto_id]" required>
            <option value="">Selecciona un producto</option>
            @foreach ($productos as $producto)
            <option value="{{ $producto->id }}" data-precio="{{ $producto->precio }}" {{ (string) $productoModalId === (string) $producto->id ? 'selected' : '' }}>
              {{ $producto->codigo ? $producto->codigo . ' · ' : '' }}{{ $producto->nombre }} ({{ $producto->stock }} disp.)
            </option>
            @endforeach
          </select>
        </div>
        <div class="field">
          <label for="venta-modal-cantidad-{{ $indice }}" data-venta-quantity-label>Cantidad</label>
          <input id="venta-modal-cantidad-{{ $indice }}" type="number" name="productos[{{ $indice }}][cantidad]"
                 value="{{ $cantidadModal }}" min="1" max="100000" required>
        </div>
        <button type="button" class="btn btn-outline btn-small" data-venta-product-remove
                @if (count($filasModalVenta) <= 1) hidden @endif>Quitar</button>
        <div class="venta-modal-linea" data-venta-linea hidden></div>
      </div>
      @endforeach
    </div>
    <template data-venta-product-template>
      <div class="venta-modal-product-row" data-venta-product-row>
        <div class="field">
          <label data-venta-product-label>Producto</label>
          <input type="search" data-venta-product-search placeholder="Buscar por código o nombre…"
                 aria-label="Buscar producto" class="venta-product-search">
          <select required>
            <option value="">Selecciona un producto</option>
            @foreach ($productos as $producto)
            <option value="{{ $producto->id }}" data-precio="{{ $producto->precio }}">
              {{ $producto->codigo ? $producto->codigo . ' · ' : '' }}{{ $producto->nombre }} ({{ $producto->stock }} disp.)
            </option>
            @endforeach
          </select>
        </div>
        <div class="field">
          <label data-venta-quantity-label>Cantidad</label>
          <input type="number" value="1" min="1" max="100000" required>
        </div>
        <button type="button" class="btn btn-outline btn-small" data-venta-product-remove>Quitar</button>
        <div class="venta-modal-linea" data-venta-linea hidden></div>
      </div>
    </template>
    <button type="button" class="btn btn-outline btn-small" data-venta-product-add>Agregar otro producto</button>
    <div class="venta-resumen-cobro" data-venta-totales>
      <div><span>Subtotal</span><b data-venta-subtotal>Bs 0.00</b></div>
      <div><span>Descuento</span><b data-venta-descuento>− Bs 0.00</b></div>
      <div class="is-saldo"><span>Total a cobrar</span><b data-venta-total>Bs 0.00</b></div>
    </div>
    <div class="venta-modal-pago">
      <div class="field">
        <label for="venta-directa-forma-pago">Forma de pago</label>
        <select id="venta-directa-forma-pago" name="forma_pago">
          @foreach (\App\Models\Venta::FORMAS_PAGO as $formaPago)
          <option value="{{ $formaPago }}" {{ old('forma_pago', 'Efectivo') === $formaPago ? 'selected' : '' }}>{{ $formaPago }}</option>
          @endforeach
        </select>
      </div>
    </div>
    <div class="form-row venta-modal-footer">
      <div class="field">
        <label for="venta-directa-descuento">Descuento (Bs)</label>
        <input id="venta-directa-descuento" type="number" name="descuento" step="0.01" min="0"
               value="{{ $descuentoModal }}">
      </div>
      <button type="submit" class="btn btn-primary">Guardar y emitir factura</button>
    </div>
  </form>
</dialog>
@elseif ($modalVenta === 'pedido')
<dialog class="app-dialog venta-pedido-dialog" id="venta-pedido-modal" aria-labelledby="venta-pedido-title" data-open-on-load>
  <div class="app-dialog-head">
    <h3 id="venta-pedido-title">{{ $pedidoEdicion ? 'Facturar pedido listo' : 'Ventas por pedido' }}</h3>
    <a class="app-dialog-close" href="{{ route('ventas.index') }}" aria-label="Cerrar ventana" title="Cerrar">&times;</a>
  </div>
  @include('partials.mensajes')
  @if ($pedidoEdicion)
  <a class="chip venta-pedido-back" href="{{ route('ventas.index', ['modal_venta' => 'pedido']) }}">Volver a pedidos listos</a>
  <div class="venta-pedido-cliente">
    <strong>{{ $pedidoEdicion->cliente->nombre ?? 'Cliente' }}</strong>
    <span>NIT / documento: {{ $pedidoEdicion->cliente->documento ?: '—' }}</span>
    <span>Entrega: {{ fechaCorta($pedidoEdicion->fecha_entrega) }}</span>
  </div>
  @if ($pedidoEdicion->tipo_pedido === 'personalizado')
  <div class="venta-pedido-cliente">
    <strong>Producto personalizado</strong>
    <span>Base genérica: {{ $pedidoEdicion->productoBase->nombre ?? 'Ninguna' }}</span>
    <span>Tamaño: {{ $pedidoEdicion->tamano }} · Color: {{ $pedidoEdicion->colores }}@if ($pedidoEdicion->color_fondo) · Color de fondo: {{ $pedidoEdicion->color_fondo }}@endif</span>
    <span>Diseño: {{ $pedidoEdicion->diseno }}</span>
  </div>
  @endif
  <form method="POST" action="{{ route('ventas.pedido', [
      'pedido' => $pedidoEdicion,
      'modal_venta' => 'pedido',
      'editar_pedido_id' => $pedidoEdicion->id,
  ]) }}">
    @csrf
    <div class="table-responsive">
      <table>
        <thead><tr><th>Producto</th><th class="right">Cantidad</th><th class="right">P. unit.</th><th class="right">Subtotal</th></tr></thead>
        <tbody>
          @foreach ($pedidoEdicion->items as $item)
          <tr>
            <td><strong>{{ $item->producto_nombre ?: 'Producto' }}</strong></td>
            <td class="right">{{ $item->cantidad }}</td>
            <td class="right">{{ dinero($item->precio_unitario) }}</td>
            <td class="right"><strong>{{ dinero($item->cantidad * $item->precio_unitario) }}</strong></td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @php
      $totalPedido = round($pedidoEdicion->items->whereNotNull('producto_id')->sum(fn ($i) => $i->cantidad * $i->precio_unitario), 2);
    @endphp
    <div class="venta-resumen-cobro" data-resumen-cobro data-total="{{ $totalPedido }}" data-adelanto="{{ $pedidoEdicion->adelanto }}">
      <div><span>Total del pedido</span><b>{{ dinero($totalPedido) }}</b></div>
      <div><span>Adelanto recibido</span><b>− {{ dinero($pedidoEdicion->adelanto) }}</b></div>
      <div><span>Descuento</span><b data-resumen-descuento>− {{ dinero(0) }}</b></div>
      <div class="is-saldo"><span>Saldo por cobrar</span><b data-resumen-saldo>{{ dinero(max(0, $totalPedido - $pedidoEdicion->adelanto)) }}</b></div>
    </div>
    <div class="venta-modal-pago">
      <div class="field">
        <label for="pedido-forma-pago">Forma de pago del saldo</label>
        <select id="pedido-forma-pago" name="forma_pago">
          @foreach (\App\Models\Venta::FORMAS_PAGO as $formaPago)
          <option value="{{ $formaPago }}" {{ old('forma_pago', 'Efectivo') === $formaPago ? 'selected' : '' }}>{{ $formaPago }}</option>
          @endforeach
        </select>
      </div>
      <div class="field" data-saldo-confirmacion>
        <label class="checkbox-field">
          <input type="checkbox" name="saldo_cobrado" value="1" {{ old('saldo_cobrado') ? 'checked' : '' }} required data-saldo-cobrado>
          <span>Recibí el pago restante: <b data-resumen-saldo-texto>{{ dinero(max(0, $totalPedido - $pedidoEdicion->adelanto)) }}</b></span>
        </label>
        <div class="hint">La venta se registra recién al confirmar el cobro del saldo.</div>
      </div>
    </div>
    <div class="form-row venta-modal-footer">
      <div class="field">
        <label for="pedido-modal-descuento">Descuento al facturar (Bs)</label>
        <input id="pedido-modal-descuento" type="number" name="descuento" step="0.01" min="0"
               value="{{ $descuentoModal }}">
      </div>
      <div class="venta-modal-actions">
        <button type="submit" class="btn btn-primary">Emitir factura</button>
      </div>
    </div>
  </form>
  @else
  @if ($pedidos->isEmpty())
  <div class="empty" style="padding:18px 10px;">No hay pedidos abiertos registrados.</div>
  @else
  @php [$listos, $faltan] = $pedidos->partition(fn ($p) => $p->estado === 'Listo'); @endphp
  @foreach ([['listos', 'Listos para vender', $listos, 'Ningún pedido está listo todavía.'], ['faltan', 'Aún no están listos', $faltan, 'No queda ningún pedido por preparar.']] as [$clave, $titulo, $grupo, $vacio])
  <h4 class="venta-pedidos-grupo grupo-{{ $clave }}">{{ $titulo }} <span>{{ $grupo->count() }}</span></h4>
  <div class="venta-pedidos-list">
    @if ($grupo->isEmpty())
    <div class="venta-pedidos-vacio">{{ $vacio }}</div>
    @endif
    @foreach ($grupo as $pedido)
    <article class="venta-pedido-card venta-pedido-{{ $pedido->estado }}">
      <div class="venta-pedido-card-head">
        <strong>Pedido Nº {{ $pedido->id }} · {{ $pedido->cliente->nombre ?? 'Cliente' }}</strong>
        <span class="venta-pedido-entrega">
          <span class="estado-tag estado-{{ $pedido->estado }}">{{ $estadosPedido[$pedido->estado] ?? $pedido->estado }}</span>
          <span @class(['venta-pedido-atrasado' => $pedido->atrasado])>Entrega: {{ fechaCorta($pedido->fecha_entrega) }}{{ $pedido->atrasado ? ' · atrasado' : '' }}</span>
        </span>
      </div>
      <div class="muted">NIT / documento: {{ $pedido->cliente->documento ?: '—' }}</div>
      <div class="muted">{{ $pedido->items->isNotEmpty() ? implode(' · ', $pedido->items_lista) : 'Sin productos' }}</div>
      @if ($pedido->tipo_pedido === 'personalizado')
      <div class="muted">Producto personalizado · {{ $pedido->tamano }} · {{ $pedido->colores }}@if ($pedido->color_fondo) · Fondo: {{ $pedido->color_fondo }}@endif</div>
      <div class="muted">{{ $pedido->diseno }}</div>
      @endif
      <div class="venta-pedido-card-bottom">
        <span>
          Total {{ dinero($pedido->total_pedido) }} · Saldo {{ dinero($pedido->saldo) }}
          @if ($pedido->estado !== 'Listo')
          <br><span class="muted">
            {{ $estadosPedido[$pedido->estado] ?? $pedido->estado }} ·
            @if ($pedido->tipo_pedido === 'personalizado')
              {{ $pedido->aprobacion === 'observado' ? 'observado por el administrador: ' . $pedido->aprobacion_motivo : 'espera la aprobación del administrador' }}
            @elseif ($pedido->estado === 'Pendiente')
              pasa solo a Listo cuando el inventario cubra el pedido
            @else
              márcalo Listo cuando esté preparado
            @endif
          </span>
          @endif
        </span>
        @if ($pedido->estado === 'Listo')
        <a class="btn btn-outline btn-small"
           href="{{ route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id]) }}"
           target="_blank" rel="noopener noreferrer" title="Se abre en una pestaña nueva">Vender</a>
        @else
        <span class="btn btn-outline btn-small" aria-disabled="true">Aún no está listo</span>
        @endif
      </div>
    </article>
    @endforeach
  </div>
  @endforeach
  @endif
  @endif
</dialog>
@endif

<div class="card card-flush">
  <div class="card-head">
    <h2>Historial de ventas</h2>
    <div style="display:flex;gap:8px;align-items:center;">
      <span class="chip">{{ $historial->total() }} venta(s)</span>
      <a class="btn btn-outline btn-small" href="{{ route('ventas.pdf') }}">{{ icono('descargar', 14) }} Descargar PDF</a>
    </div>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Nº</th>
          <th>Cliente</th>
          <th>Vendedor</th>
          <th class="nowrap">Fecha</th>
          <th>Productos</th>
          <th class="right">Total</th>
          <th>Pago</th>
          <th class="nowrap">Comprobante</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($historial as $v)
        <tr>
          <td class="num muted">{{ $v->id }}</td>
          <td><strong>{{ $v->cliente->nombre ?? '—' }}</strong></td>
          <td class="muted">{{ $v->usuario->nombre ?? '—' }}</td>
          <td class="num muted nowrap">{{ fechaCorta($v->fecha) }}</td>
          <td class="muted">{{ $v->items_texto }}</td>
          <td class="right">
            @if ($v->anulada)
              <span class="chip chip-warn">Anulada</span>
            @else
              <strong>{{ dinero($v->total) }}</strong>
            @endif
          </td>
          <td class="muted">{{ $v->forma_pago }}</td>
          <td class="nowrap">
            <div class="row-actions row-actions-linea">
              <a class="btn btn-outline btn-small" href="{{ route('facturas.show', $v) }}">{{ icono('documento', 14) }} Factura</a>
              @if ($v->anulacion_pendiente)
                <span class="chip chip-warn">Anulación solicitada</span>
                @can('ventas.anular')
                <form method="POST" action="{{ route('ventas.anular', $v) }}">
                  @csrf
                  <button type="submit" class="btn btn-wine btn-small"
                          data-confirm="¿Aprobar la anulación de la venta Nº {{ $v->id }} de {{ $v->cliente->nombre ?? 'este cliente' }}? El stock vuelve al inventario{{ $v->pedido ? ' y el pedido Nº ' . $v->pedido->id . ' vuelve a Listo' : '' }}. No se puede deshacer.">Aprobar</button>
                </form>
                <form method="POST" action="{{ route('ventas.anulacion.rechazar', $v) }}">
                  @csrf
                  <button type="submit" class="btn btn-outline btn-small"
                          data-confirm="¿Rechazar la solicitud? La venta Nº {{ $v->id }} seguirá vigente.">Rechazar</button>
                </form>
                @endcan
              @elseif (Gate::allows('ventas.editar') && !$v->anulada)
                {{-- El motivo se escribe en el modal "anulacion-modal" (al pie de la vista), que envía a esta misma ruta. --}}
                <button type="button" class="btn btn-wine btn-small" data-abrir-dialogo="anulacion-modal"
                        data-accion="{{ route('ventas.anulacion.solicitar', $v) }}"
                        data-etiqueta="Nº {{ $v->id }} · {{ $v->cliente->nombre ?? 'Cliente' }} · {{ dinero($v->total) }}">Solicitar anulación</button>
              @endif
            </div>
            @if ($v->anulacion_pendiente)
              <div class="muted" style="font-size:11px;margin-top:4px;">Motivo: {{ $v->anulacion_motivo }} · {{ $v->solicitante->nombre ?? '—' }}</div>
            @endif
          </td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="8">Aún no hay ventas registradas.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $historial->links('partials.paginacion') }}
</div>

@if (Gate::allows('ventas.editar'))
<dialog class="app-dialog" id="anulacion-modal" aria-labelledby="anulacion-titulo">
  <div class="app-dialog-head">
    <h3 id="anulacion-titulo">Solicitar anulación</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  {{-- La acción la pone app.js con el data-accion del botón de cada fila (ruta ventas.anulacion.solicitar). --}}
  <form method="POST" action="">
    @csrf
    <p class="hint" style="margin:0 0 12px;">Venta <strong data-dialogo-etiqueta></strong>. El administrador revisará la solicitud y decidirá si la anula.</p>
    <div class="field">
      <label for="anulacion-motivo">Motivo de la anulación</label>
      <textarea id="anulacion-motivo" name="motivo" rows="3" maxlength="255" required placeholder="Ej.: el cliente devolvió el producto"></textarea>
    </div>
    <div class="confirm-actions">
      <button type="button" class="btn btn-outline" data-cerrar-dialogo>Cancelar</button>
      <button type="submit" class="btn btn-wine">Confirmar anulación</button>
    </div>
  </form>
</dialog>
@endif
@endsection
