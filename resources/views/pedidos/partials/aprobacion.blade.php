{{-- Aprobación de pedidos personalizados: el Administrador aprueba u observa; el Vendedor reenvía lo observado. --}}
@if ($p->tipo_pedido === 'personalizado' && !$p->cerrado)
<div class="pedido-aprobacion">
  @if ($p->aprobacion === 'aprobado')
    <span class="chip chip-quiet">Aprobado</span>
  @elseif ($p->aprobacion === 'observado')
    <span class="chip chip-alert">Observado</span>
    <div class="muted" style="font-size:11px;">Motivo: {{ $p->aprobacion_motivo }}</div>
    @can('pedidos.editar')
    <form method="POST" action="{{ route('pedidos.reenviar', $p) }}">
      @csrf
      <button type="submit" class="btn btn-outline btn-small"
              data-confirm="¿Reenviar el pedido Nº {{ $p->id }} al administrador para su aprobación?">Reenviar a aprobación</button>
    </form>
    @endcan
  @else
    <span class="chip chip-warn">Por aprobar</span>
  @endif

  @can('pedidos.aprobar')
    @if ($p->aprobacion !== 'aprobado')
    <form method="POST" action="{{ route('pedidos.aprobar', $p) }}">
      @csrf
      <button type="submit" class="btn btn-primary btn-small"
              data-confirm="¿Aprobar el pedido personalizado Nº {{ $p->id }}? Quedará Listo para que el vendedor ejecute la venta.">Aprobar</button>
    </form>
    @endif
    @if ($p->aprobacion === 'pendiente')
    {{-- El motivo se escribe en la ventana "observar-modal" (al pie de Pedidos), que envía a esta misma ruta. --}}
    <button type="button" class="btn btn-wine btn-small" data-abrir-dialogo="observar-modal"
            data-accion="{{ route('pedidos.observar', $p) }}"
            data-etiqueta="Nº {{ $p->id }} · {{ $p->cliente->nombre ?? 'Cliente' }}">No aprobar</button>
    @endif
  @endcan
</div>
@endif