{{-- Administrador: los tres botones (marcado el paso ya dado, deshabilitado lo que no corresponde) y quién actuó.
     Vendedor: rehace lo rechazado. --}}
@php
  $pendiente = $p->estado === 'Pendiente';
  $enProceso = $p->estado === 'EnProceso';
  $listo = in_array($p->estado, ['Listo', 'Entregado'], true);
  $aprobado = !$p->rechazado && ($enProceso || $p->aprobacion === 'aprobado');
@endphp
<div class="pedido-aprobacion">
  @if ($p->rechazado)
    <div class="pedido-motivo"><strong>Motivo del rechazo:</strong> {{ $p->aprobacion_motivo }}</div>
    @if ($p->reemplazo)
      <span class="pedido-traza">Se volvió a hacer: pedido Nº {{ $p->reemplazo->id }}</span>
    @else
      @can('pedidos.registrar')
        @if ($p->tipo_pedido === 'personalizado')
        <a class="btn btn-primary btn-small" href="{{ route('pedidos.index', ['registrar' => 'personalizado', 'rehacer' => $p->id]) }}">Volver a hacer el pedido</a>
        @else
        <form method="POST" action="{{ route('pedidos.rehacer', $p) }}">
          @csrf
          <button type="submit" class="btn btn-primary btn-small"
                  data-confirm="¿Volver a hacer el pedido Nº {{ $p->id }}? El carrito de pedidos se llenará con sus productos.">Volver a hacer el pedido</button>
        </form>
        @endif
      @endcan
    @endif
  @elseif ($p->pedido_origen_id)
    <span class="pedido-traza">Corrige el pedido rechazado Nº {{ $p->pedido_origen_id }}</span>
  @endif

  @can('pedidos.aprobar')
    <div class="pedido-acciones" role="group" aria-label="Acciones del pedido {{ $p->id }}">
      @if ($pendiente)
      <form method="POST" action="{{ route('pedidos.aprobar', $p) }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-small"
                data-confirm="¿Aprobar el pedido Nº {{ $p->id }}? El vendedor lo verá En proceso.">Aprobar</button>
      </form>
      @else
      <button type="button" class="btn btn-outline btn-small{{ $aprobado ? ' is-hecho' : '' }}" disabled>{{ $aprobado ? '✓ Aprobado' : 'Aprobar' }}</button>
      @endif

      @if ($pendiente)
      {{-- El motivo se escribe en la ventana "rechazar-modal" (al pie de Pedidos), que envía a esta misma ruta. --}}
      <button type="button" class="btn btn-wine btn-small" data-abrir-dialogo="rechazar-modal"
              data-accion="{{ route('pedidos.rechazar', $p) }}"
              data-etiqueta="Nº {{ $p->id }} · {{ $p->cliente->nombre ?? 'Cliente' }}">No aprobar</button>
      @else
      <button type="button" class="btn btn-outline btn-small{{ $p->rechazado ? ' is-rechazado' : '' }}" disabled>{{ $p->rechazado ? '✓ Rechazado' : 'No aprobar' }}</button>
      @endif

      @if ($enProceso)
      <form method="POST" action="{{ route('pedidos.entregar', $p) }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-small pedido-entregar"
                data-confirm="¿Entregar el pedido Nº {{ $p->id }} al vendedor? Quedará Listo y se podrá facturar.">Entregar</button>
      </form>
      @php $ingresoPendiente = session('pedido_ingreso_pendiente'); @endphp
      @if ($p->tipo_pedido !== 'personalizado' && is_array($ingresoPendiente) && (int) ($ingresoPendiente['pedido_id'] ?? 0) === $p->id)
        <div class="pedido-traza">
          Falta ingresar:
          @foreach ($ingresoPendiente['faltantes'] as $faltante)
            {{ $faltante['cantidad'] }}x {{ $faltante['nombre'] }}@if (!$loop->last), @endif
          @endforeach
        </div>
        <form method="POST" action="{{ route('pedidos.entregar', $p) }}">
          @csrf
          <input type="hidden" name="ingresar_faltante" value="1">
          <button type="submit" class="btn btn-wine btn-small pedido-entregar"
                  data-confirm="SEGUNDA CONFIRMACIÓN: ¿Registrar en inventario las unidades faltantes y entregar el pedido Nº {{ $p->id }}? El ingreso quedará registrado a tu nombre.">Ingresar faltante y entregar</button>
        </form>
      @endif
      @else
      <button type="button" class="btn btn-outline btn-small pedido-entregar{{ $listo ? ' is-hecho' : '' }}" disabled>{{ $listo ? '✓ Entregado' : 'Entregar' }}</button>
      @endif
    </div>

    @if ($p->estado === 'Cancelado' && !$p->rechazado)
      <span class="pedido-traza">Cancelado</span>
    @endif
    @if ($aprobado && $p->aprobado_at)
      <span class="pedido-traza">Aprobó {{ $p->aprobador->nombre ?? '—' }} · {{ fechaCorta($p->aprobado_at) }}</span>
    @elseif ($p->rechazado && $p->aprobado_at)
      <span class="pedido-traza">Rechazó {{ $p->aprobador->nombre ?? '—' }} · {{ fechaCorta($p->aprobado_at) }}</span>
    @endif
    @if ($listo && $p->listo_at)
      <span class="pedido-traza">{{ $p->listo_por ? 'Entregó ' . ($p->entregador->nombre ?? '—') : 'Listo automático por stock' }} · {{ fechaCorta($p->listo_at) }}</span>
    @endif
  @endcan

  {{-- Oculto a pedido: el botón "Facturar" no va en Pedidos; lo Listo se vende desde Ventas → Ventas por pedido. Para reponerlo, quitar este comentario.
  @can('ventas.registrar')
    @if ($p->estado === 'Listo')
    <a class="btn btn-primary btn-small" href="{{ route('ventas.index', ['modal_venta' => 'pedido', 'editar_pedido_id' => $p->id]) }}"
       target="_blank" rel="noopener noreferrer" title="Se abre en una pestaña nueva">Facturar</a>
    @endif
  @endcan
  --}}
</div>
