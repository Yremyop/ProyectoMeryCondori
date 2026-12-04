{{-- Pedidos personalizados: el Administrador aprueba o rechaza y luego entrega; el Vendedor factura lo Listo y rehace lo rechazado. --}}
@if ($p->tipo_pedido === 'personalizado' && (!$p->cerrado || $p->rechazado))
<div class="pedido-aprobacion">
  @if ($p->rechazado)
    <div class="pedido-motivo"><strong>Motivo del rechazo:</strong> {{ $p->aprobacion_motivo }}</div>
    @if ($p->reemplazo)
      <span class="muted" style="font-size:11px;">Se volvió a hacer: pedido Nº {{ $p->reemplazo->id }}</span>
    @else
      @can('pedidos.registrar')
      <a class="btn btn-primary btn-small" href="{{ route('pedidos.index', ['registrar' => 'personalizado', 'rehacer' => $p->id]) }}">Volver a hacer el pedido</a>
      @endcan
    @endif
  @else
    @if ($p->pedido_origen_id)
      <span class="muted" style="font-size:11px;">Corrige el pedido rechazado Nº {{ $p->pedido_origen_id }}</span>
    @endif

    @can('pedidos.aprobar')
      @if ($p->aprobacion === 'pendiente')
      <form method="POST" action="{{ route('pedidos.aprobar', $p) }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-small"
                data-confirm="¿Aprobar el pedido personalizado Nº {{ $p->id }}? El vendedor lo verá En proceso.">Aprobar</button>
      </form>
      {{-- El motivo se escribe en la ventana "rechazar-modal" (al pie de Pedidos), que envía a esta misma ruta. --}}
      <button type="button" class="btn btn-wine btn-small" data-abrir-dialogo="rechazar-modal"
              data-accion="{{ route('pedidos.rechazar', $p) }}"
              data-etiqueta="Nº {{ $p->id }} · {{ $p->cliente->nombre ?? 'Cliente' }}">No aprobar</button>
      @elseif ($p->estado === 'EnProceso')
      <form method="POST" action="{{ route('pedidos.entregar', $p) }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-small"
                data-confirm="¿Entregar el pedido Nº {{ $p->id }} al vendedor? Quedará Listo y se podrá facturar.">Entregar</button>
      </form>
      @endif
    @endcan

    @can('ventas.registrar')
      @if ($p->estado === 'Listo')
      <a class="btn btn-primary btn-small" href="{{ route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $p->id]) }}"
         target="_blank" rel="noopener noreferrer" title="Se abre en una pestaña nueva">Facturar</a>
      @else
      <button type="button" class="btn btn-outline btn-small" disabled>Facturar</button>
      <span class="muted" style="font-size:11px;">Se habilita cuando esté Listo</span>
      @endif
    @endcan
  @endif
</div>
@endif
