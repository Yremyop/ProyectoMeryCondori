{{-- Una línea "producto + cantidad" (venta directa y pedido definido). $i es null en la plantilla que clona app.js,
     que le pone nombres e ids. $reservado: unidades apartadas por pedidos Listo (en la venta directa se restan de lo
     disponible). $detalles solo llega en pedidos: qué pedidos las apartan. --}}
@php
    $enPedido = $enPedido ?? false;
    $productoId = $linea['producto_id'] ?? '';
    $productoId = is_scalar($productoId) ? (string) $productoId : '';
    $cantidad = $linea['cantidad'] ?? 1;
    $cantidad = is_scalar($cantidad) ? $cantidad : 1;
@endphp
<div class="venta-modal-product-row" data-venta-product-row>
  <div class="field">
    <label @if ($i !== null) for="{{ $prefijo }}-producto-{{ $i }}" @endif data-venta-product-label>Producto{{ $i !== null ? ' ' . ($i + 1) : '' }}</label>
    <input type="search" data-venta-product-search placeholder="Buscar por código o nombre…"
           aria-label="Buscar producto" class="venta-product-search">
    <select @if ($i !== null) id="{{ $prefijo }}-producto-{{ $i }}" name="productos[{{ $i }}][producto_id]" @endif required>
      <option value="">Selecciona un producto</option>
      @foreach ($productos as $producto)
      @php $apartado = (int) (($reservado ?? [])[$producto->id] ?? 0); @endphp
      <option value="{{ $producto->id }}" data-precio="{{ $producto->precio }}"
              @if ($enPedido) data-stock="{{ $producto->stock }}" data-reservado="{{ $apartado }}" data-detalle="{{ implode(' · ', $detalles[$producto->id] ?? []) }}" @endif
              {{ $productoId === (string) $producto->id ? 'selected' : '' }}>
        {{ $producto->codigo ? $producto->codigo . ' · ' : '' }}{{ $producto->nombre }} ({{ $enPedido ? "stock {$producto->stock} · en reserva {$apartado}" : max(0, $producto->stock - $apartado) . ' disp.' . ($apartado > 0 ? " · {$apartado} en reserva" : '') }})
      </option>
      @endforeach
    </select>
  </div>
  <div class="field">
    <label @if ($i !== null) for="{{ $prefijo }}-cantidad-{{ $i }}" @endif data-venta-quantity-label>Cantidad</label>
    <input @if ($i !== null) id="{{ $prefijo }}-cantidad-{{ $i }}" name="productos[{{ $i }}][cantidad]" @endif
           type="number" value="{{ $cantidad }}" min="1" max="100000" required>
  </div>
  <button type="button" class="btn btn-outline btn-small" data-venta-product-remove @if ($unica ?? false) hidden @endif>Quitar</button>
  <div class="venta-modal-linea" data-venta-linea hidden></div>
</div>
