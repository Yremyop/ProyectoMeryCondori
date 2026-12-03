<div class="grid grid-4 report-summary">
  <div class="stat-card">
    <div class="label">Nº de pedidos</div>
    <div class="value">{{ $pedidos->count() }}</div>
  </div>
  <div class="stat-card">
    <div class="label">Total pedidos (sin cancelados)</div>
    <div class="value">{{ dinero($totalPedidos) }}</div>
  </div>
  <div class="stat-card">
    <div class="label">Adelantos cobrados</div>
    <div class="value">{{ dinero($adelantos) }}</div>
  </div>
  <div class="stat-card">
    <div class="label">Saldo por cobrar</div>
    <div class="value">{{ dinero($saldoPendiente) }}</div>
  </div>
</div>

<div class="card card-flush report-print-table">
  <div class="card-head">
    <h2>Detalle de pedidos</h2>
    <span class="chip">{{ $pedidos->count() }} pedido(s)</span>
  </div>
  <div class="table-responsive">
    <table>
      <thead>
        <tr>
          <th>Nº</th><th class="nowrap">Pedido</th><th class="nowrap">Entrega</th><th>Cliente</th><th>Tipo</th><th>Prioridad</th><th>Items</th>
          <th class="right">Total</th><th class="right">Adelanto</th><th class="right">Saldo</th><th>Estado</th>
        </tr>
      </thead>
      <tbody>
        @forelse ($pedidos as $p)
        <tr>
          <td class="num muted">{{ $p->id }}</td>
          <td class="num muted nowrap">{{ fechaCorta($p->created_at) }}</td>
          <td class="num muted nowrap">{{ fechaCorta($p->fecha_entrega) }}</td>
          <td><strong>{{ $p->cliente->nombre ?? '—' }}</strong></td>
          <td>{{ $tiposPedido[$p->tipo_pedido] ?? $p->tipo_pedido }}</td>
          <td>{{ $p->priorizado ? 'Prioritario' : 'Normal' }}</td>
          <td class="muted">
            {{ implode(' · ', $p->items_lista) ?: 'Sin items' }}
            @if ($p->tipo_pedido === 'personalizado')
              <div>Base genérica: {{ $p->productoBase->nombre ?? 'Ninguna' }}</div>
              <div>{{ $p->tamano }} · {{ $p->colores }}@if ($p->color_fondo) · Fondo: {{ $p->color_fondo }}@endif — {{ $p->diseno }}</div>
            @endif
          </td>
          <td class="right">{{ dinero($p->total_pedido) }}</td>
          <td class="right muted">{{ dinero($p->adelanto) }}</td>
          <td class="right">{{ dinero($p->saldo_pendiente) }}</td>
          <td class="nowrap"><span class="estado-tag estado-{{ $p->estado }}">{{ $estadosPedido[$p->estado] ?? $p->estado }}</span></td>
        </tr>
        @empty
        <tr class="table-empty"><td colspan="11">No hay pedidos con los filtros seleccionados.</td></tr>
        @endforelse
      </tbody>
      <tfoot>
        <tr>
          <td colspan="7"><strong>Totales del reporte (sin cancelados)</strong></td>
          <td class="right"><strong>{{ dinero($totalPedidos) }}</strong></td>
          <td class="right"><strong>{{ dinero($adelantos) }}</strong></td>
          <td class="right"><strong>{{ dinero($saldoPendiente) }}</strong></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>
