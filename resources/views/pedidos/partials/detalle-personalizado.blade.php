{{-- Diseño de cada producto de un pedido personalizado. $conImagen muestra el enlace a la imagen de referencia. --}}
@foreach ($pedido->items as $item)
  <div class="muted">@if ($pedido->items->count() > 1)<strong>{{ $item->producto_nombre }}:</strong> @endif{{ $item->detalle }}</div>
  @if ($item->diseno)<div class="muted">{{ $item->diseno }}</div>@endif
  @if (($conImagen ?? false) && $item->producto?->imagen)
    <a href="{{ $item->producto->imagen_url }}" target="_blank" rel="noopener">Ver imagen de referencia</a>
  @endif
@endforeach
