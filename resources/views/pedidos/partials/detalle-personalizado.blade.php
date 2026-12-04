{{-- Diseño de cada producto de un pedido personalizado. $conImagen muestra el enlace a la imagen de referencia. --}}
@foreach ($pedido->items as $item)
  <div class="muted">@if ($pedido->items->count() > 1)<strong>{{ $item->producto_nombre }}:</strong> @endif{{-- Junto a cada código, su cuadro de color (el patrón solo admite #RRGGBB: no abre la puerta a HTML). --}}{!! preg_replace('/#[0-9A-F]{6}/', '<span class="color-dot color-hex" style="background:$0"></span>$0', e($item->detalle)) !!}</div>
  @if ($item->diseno)<div class="muted">{{ $item->diseno }}</div>@endif
  @if (($conImagen ?? false) && $item->producto?->imagen)
    <a href="{{ $item->producto->imagen_url }}" target="_blank" rel="noopener">Ver imagen de referencia</a>
  @endif
@endforeach
