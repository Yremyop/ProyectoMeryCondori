{{-- Botones para cambiar de reporte, en el encabezado junto al título. $tipo: ventas, pedidos o inventario. --}}
<div class="report-tipo appbar-report-tipo" role="group" aria-label="Tipo de reporte">
  @foreach (['ventas' => 'Ventas', 'pedidos' => 'Pedidos', 'inventario' => 'Inventario'] as $clave => $etiqueta)
  <a href="{{ route('reportes.index', ['tipo' => $clave]) }}" class="chip {{ $tipo === $clave ? 'is-on' : '' }}"
     @if ($tipo === $clave) aria-current="true" @endif>{{ $etiqueta }}</a>
  @endforeach
</div>
