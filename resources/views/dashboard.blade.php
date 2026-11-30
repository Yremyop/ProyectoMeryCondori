@extends('layouts.app')
@section('titulo', 'Dashboard')
@section('nav', 'dashboard')
@section('body-class', 'dashboard-page')
@section('sub', 'Resumen de la operación · ' . $mesActual)

@section('contenido')
@php
  $circunferencia = 226.2;
  $arcoDonut = round($circunferencia * $donut['porcentaje'] / 100, 2);
  $restoDonut = round($circunferencia - $arcoDonut, 2);
  $fechaInicioSerie = \Carbon\Carbon::parse($serie['items'][0]['fecha'])->format('d/m');
  $fechaFinSerie = \Carbon\Carbon::parse($serie['items'][6]['fecha'])->format('d/m/Y');
  $variacionSerie = $serie['totalAnterior'] > 0
      ? (int) round((($serie['totalActual'] - $serie['totalAnterior']) / $serie['totalAnterior']) * 100)
      : null;
@endphp

<section class="dashboard-kpis" aria-label="Métricas principales">
    <article class="dashboard-kpi dashboard-kpi-primary">
      <span class="dashboard-kpi-icon">{{ icono('ventas', 20) }}</span>
      <div class="dashboard-kpi-label">Ventas del mes</div>
      <div class="dashboard-kpi-value">{{ dinero($ventasMes) }}</div>
      @if ($variacionMes === null)
        <div class="dashboard-kpi-meta">Sin comparativo del mes previo</div>
      @elseif ($variacionMes >= 0)
        <div class="dashboard-kpi-meta">{{ '+' . $variacionMes }}% vs. mes anterior</div>
      @else
        <div class="dashboard-kpi-meta">{{ $variacionMes }}% vs. mes anterior</div>
      @endif
    </article>
    <article class="dashboard-kpi">
      <span class="dashboard-kpi-icon">{{ icono('pedidos', 20) }}</span>
      <div class="dashboard-kpi-label">Pedidos activos</div>
      <div class="dashboard-kpi-value">{{ number_format($pedidosActivos) }}</div>
      <div class="dashboard-kpi-meta">{{ $porVencer->count() }} con entrega próxima</div>
    </article>
    <article class="dashboard-kpi">
      <span class="dashboard-kpi-icon">{{ icono('caja', 20) }}</span>
      <div class="dashboard-kpi-label">Productos con stock</div>
      <div class="dashboard-kpi-value">{{ number_format($productosDisponibles) }}</div>
      <div class="dashboard-kpi-meta">Disponibles en inventario</div>
    </article>
    <article class="dashboard-kpi">
      <span class="dashboard-kpi-icon">{{ icono('alerta', 20) }}</span>
      <div class="dashboard-kpi-label">Productos sin stock</div>
      <div class="dashboard-kpi-value">{{ number_format($productosSinStock) }}</div>
      <div class="dashboard-kpi-meta">Revisar disponibilidad</div>
    </article>
</section>

<section class="dashboard-overview" aria-label="Gráficos y resumen">
  <div class="dashboard-chart-stack">
    <article class="card dashboard-chart-card">
      <div class="dashboard-card-head">
        <div>
          <h2>Ingresos por día</h2>
          <p>Comparación de los últimos siete días con la semana anterior</p>
        </div>
        <a class="dashboard-filter-link" href="{{ Gate::allows('reportes.ver') ? route('reportes.index') : route('ventas.index') }}">
          {{ Gate::allows('reportes.ver') ? 'Ver reportes' : 'Ver ventas' }}
          {{ icono('flecha', 15) }}
        </a>
      </div>
      <div class="dashboard-chart-legend">
        <span><i class="legend-dot legend-navy"></i>Semana actual</span>
        <span><i class="legend-dot legend-orange"></i>Semana anterior</span>
      </div>
      <div class="dashboard-svg-wrap">
        <svg class="dashboard-bars-chart" viewBox="0 0 460 158" role="img" aria-label="Comparación diaria de {{ $tipoSerie }} entre semanas">
          <line x1="20" y1="118" x2="440" y2="118" class="chart-grid-line"/>
          <line x1="20" y1="77" x2="440" y2="77" class="chart-grid-line"/>
          <line x1="20" y1="36" x2="440" y2="36" class="chart-grid-line"/>
          @foreach ($serie['items'] as $dato)
            <rect x="{{ $dato['xBarra'] }}" y="{{ 118 - $dato['altoActual'] }}" width="14" height="{{ $dato['altoActual'] }}" rx="4" class="chart-bar-navy"/>
            <rect x="{{ $dato['xBarra'] + 17 }}" y="{{ 118 - $dato['altoAnterior'] }}" width="14" height="{{ $dato['altoAnterior'] }}" rx="4" class="chart-bar-orange"/>
            <text x="{{ $dato['xBarra'] + 15 }}" y="145" text-anchor="middle" class="chart-axis-label">{{ $dato['etiqueta'] }}</text>
          @endforeach
        </svg>
      </div>
    </article>

    <article class="card dashboard-chart-card dashboard-area-card">
      <div class="dashboard-card-head">
        <div>
          <h2>Tendencia semanal</h2>
          <p>Evolución diaria de ingresos</p>
        </div>
        <span class="dashboard-period-tag">{{ $fechaInicioSerie }} — {{ $fechaFinSerie }}</span>
      </div>
      <div class="dashboard-area-layout">
        <div class="dashboard-svg-wrap">
          <svg class="dashboard-area-chart" viewBox="0 0 460 158" role="img" aria-label="Tendencia de {{ $tipoSerie }} durante los últimos siete días">
            <defs>
              <linearGradient id="areaNavy" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stop-color="#16734D" stop-opacity=".24"/>
                <stop offset="100%" stop-color="#16734D" stop-opacity=".01"/>
              </linearGradient>
              <linearGradient id="areaOrange" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stop-color="#F59E0B" stop-opacity=".22"/>
                <stop offset="100%" stop-color="#F59E0B" stop-opacity=".01"/>
              </linearGradient>
            </defs>
            <line x1="20" y1="118" x2="440" y2="118" class="chart-grid-line"/>
            <path d="{{ $serie['areaAnterior'] }}" fill="url(#areaOrange)" class="chart-area-outline-orange"/>
            <path d="{{ $serie['areaActual'] }}" fill="url(#areaNavy)" class="chart-area-outline-navy"/>
            @foreach ($serie['items'] as $dato)
              <text x="{{ $dato['x'] }}" y="145" text-anchor="middle" class="chart-axis-label">{{ $dato['etiqueta'] }}</text>
            @endforeach
          </svg>
        </div>
        <aside class="dashboard-date-summary">
          <span class="dashboard-summary-overline">Últimos 7 días</span>
          <strong>{{ $fechaInicioSerie }} — {{ $fechaFinSerie }}</strong>
          <div class="dashboard-summary-total">
            <span>Esta semana</span>
            <b>{{ dinero($serie['totalActual']) }}</b>
          </div>
          <div class="dashboard-summary-total">
            <span>Semana anterior</span>
            <b>{{ dinero($serie['totalAnterior']) }}</b>
          </div>
          @if ($variacionSerie !== null)
            <span class="dashboard-summary-change{{ $variacionSerie < 0 ? ' is-down' : '' }}">
              {{ $variacionSerie >= 0 ? '+' : '' }}{{ $variacionSerie }}% frente a la semana previa
            </span>
          @else
            <span class="dashboard-summary-change">Sin comparativo previo</span>
          @endif
        </aside>
      </div>
    </article>
  </div>

  <aside class="card dashboard-donut-card">
    <div class="dashboard-card-head">
      <div>
        <h2>Estado de pedidos</h2>
        <p>Pedidos no cancelados</p>
      </div>
      <span class="dashboard-donut-icon">{{ icono('pedidos', 18) }}</span>
    </div>
    <div class="dashboard-donut-wrap">
      <svg viewBox="0 0 100 100" role="img" aria-label="{{ $donut['porcentaje'] }} por ciento: {{ $donut['primario'] }}">
        <circle cx="50" cy="50" r="36" class="donut-track"/>
        <circle cx="50" cy="50" r="36" class="donut-value" stroke-dasharray="{{ $arcoDonut }} {{ $restoDonut }}"/>
      </svg>
      <div class="dashboard-donut-center">
        <strong>{{ $donut['porcentaje'] }}%</strong>
        <span>{{ $donut['primario'] }}</span>
      </div>
    </div>
    <div class="dashboard-donut-total">
      <span>Total considerado</span>
      <strong>{{ number_format($donut['total']) }}</strong>
    </div>
    <div class="dashboard-donut-legend">
      <div><i class="legend-dot legend-navy"></i><span>{{ $donut['primario'] }}</span><b>{{ number_format($donut['primarioCantidad']) }}</b></div>
      <div><i class="legend-dot legend-orange"></i><span>{{ $donut['secundario'] }}</span><b>{{ number_format($donut['secundarioCantidad']) }}</b></div>
    </div>
    <p class="dashboard-donut-note">{{ number_format($donut['nota']) }} {{ $donut['notaTexto'] }}</p>
    <a class="btn dashboard-cta" href="{{ route('pedidos.index') }}">
      Revisar pedidos
      {{ icono('flecha', 15) }}
    </a>
  </aside>
</section>

  <section class="grid grid-2 dashboard-details">
    <div class="stack">
      <article class="card">
        <div class="section-head">
          <h2>Pedidos en curso</h2>
          <a href="{{ route('pedidos.index') }}" class="chip">Abrir tablero</a>
        </div>
        <div class="pipeline">
          @foreach ($estados as $clave => $etiqueta)
            <div class="pipe-col pipe-{{ $clave }}">
              <div class="pipe-head">
                <span class="name">{{ $etiqueta }}</span>
                <span class="count">{{ $conteoEstados[$clave] }}</span>
              </div>
              @foreach ($tarjetas[$clave] as $pedido)
                <div class="pipe-card">
                  <div class="title">{{ $pedido->cliente->nombre ?? '—' }}</div>
                  <div class="meta">
                    @php $resumen = trim((string) $pedido->diseno); @endphp
                    {{ $resumen !== '' ? mb_strimwidth($resumen, 0, 34, '…') : 'Sin detalle' }}
                    · {{ fechaCorta($pedido->fecha_entrega) }}
                  </div>
                </div>
              @endforeach
              @php $restantes = $conteoEstados[$clave] - $tarjetas[$clave]->count(); @endphp
              @if ($restantes > 0)
                <div class="pipe-more">+{{ $restantes }} más</div>
              @elseif ($conteoEstados[$clave] === 0)
                <div class="pipe-more">Sin pedidos</div>
              @endif
            </div>
          @endforeach
        </div>
      </article>

      <article class="card card-flush">
        <div class="card-head">
          <h2>Últimas ventas</h2>
          <a href="{{ route('ventas.index') }}" class="chip">Ver las {{ $ventasTotales }}</a>
        </div>
        <div class="table-responsive">
          <table>
            <thead>
              <tr><th>Nº</th><th>Cliente</th><th>Vendedor</th><th>Fecha</th><th class="right">Total</th><th class="nowrap">Comprobante</th></tr>
            </thead>
            <tbody>
              @forelse ($ultimasVentas as $v)
                <tr>
                  <td class="num muted">{{ $v->id }}</td>
                  <td><strong>{{ $v->cliente->nombre ?? '—' }}</strong></td>
                  <td class="muted">{{ $v->usuario->nombre ?? '—' }}</td>
                  <td class="num muted nowrap">{{ fechaCorta($v->fecha) }}</td>
                  <td class="right"><strong>{{ dinero($v->total) }}</strong></td>
                  <td class="nowrap">
                    <div class="row-actions">
                      <a class="btn btn-outline btn-small" href="{{ route('facturas.show', $v) }}">{{ icono('documento', 14) }} Factura</a>
                    </div>
                  </td>
                </tr>
              @empty
                <tr class="table-empty"><td colspan="6">Aún no hay ventas registradas.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </article>
    </div>

    <div class="stack" id="atencion">
      <article class="card">
        <div class="section-head"><h2>Requiere atención</h2></div>
        @if ($productosBajos->isEmpty() && $porVencer->isEmpty() && $conSaldo->isEmpty())
          <div class="empty">{{ icono('check', 30) }}No hay pendientes: stock por encima del mínimo y sin entregas próximas.</div>
        @else
          <div class="attn">
            @if ($productosBajos->isNotEmpty())
              <div class="attn-item is-alert">
                <div class="attn-head">
                  <span style="color:var(--wine);">{{ icono('alerta', 16) }}</span>
                  <div>
                    <div class="attn-title">{{ $stockBajoTotal }} producto{{ $stockBajoTotal === 1 ? '' : 's' }} bajo el mínimo</div>
                    <div class="attn-meta">
                      @php $codigos = $productosBajos->map(fn ($p) => $p->codigo ?: $p->nombre)->all(); @endphp
                      {{ implode(', ', $codigos) }}@if ($stockBajoTotal > count($codigos)) y {{ $stockBajoTotal - count($codigos) }} más @endif
                    </div>
                  </div>
                </div>
                <a href="{{ route('inventario.index') }}" class="btn btn-wine btn-small btn-block">Ver inventario</a>
              </div>
            @endif
            @if ($porVencer->isNotEmpty())
              <div class="attn-item is-warn">
                <div class="attn-head">
                  <span style="color:var(--gold);">{{ icono('reloj', 16) }}</span>
                  <div>
                    <div class="attn-title">{{ $porVencer->count() }} pedido{{ $porVencer->count() === 1 ? '' : 's' }} vence{{ $porVencer->count() === 1 ? '' : 'n' }} esta semana</div>
                    <div class="attn-meta">El más próximo: {{ $porVencer->first()->cliente->nombre ?? '—' }}, {{ fechaCorta($porVencer->first()->fecha_entrega) }}</div>
                  </div>
                </div>
                <a href="{{ route('pedidos.index') }}" class="btn btn-outline btn-small btn-block">Revisar pedidos</a>
              </div>
            @endif
            @if ($conSaldo->isNotEmpty())
              <div class="attn-item">
                <div class="attn-head">
                  <span style="color:var(--ink-soft);">{{ icono('sobre', 16) }}</span>
                  <div>
                    <div class="attn-title">{{ $conSaldo->count() }} pedido{{ $conSaldo->count() === 1 ? '' : 's' }} con saldo por cobrar</div>
                    <div class="attn-meta">{{ dinero($saldoTotal) }} en total · mayor: {{ $conSaldo->first()->cliente->nombre ?? '—' }}</div>
                  </div>
                </div>
                <a href="{{ route('pedidos.index') }}" class="btn btn-outline btn-small btn-block">Ver saldos</a>
              </div>
            @endif
          </div>
        @endif
      </article>

      <article class="card">
        <div class="section-head"><h2>Accesos rápidos</h2></div>
        <div class="quick-grid">
          @can('ventas.registrar')<a href="{{ route('ventas.index') }}" class="btn btn-outline btn-small">Nueva venta</a>@endcan
          @can('pedidos.registrar')<a href="{{ route('pedidos.index') }}" class="btn btn-outline btn-small">Nuevo pedido</a>@endcan
          @can('clientes.registrar')<a href="{{ route('clientes.index') }}" class="btn btn-outline btn-small">Nuevo cliente</a>@endcan
          <a href="{{ route('productos.index') }}" class="btn btn-outline btn-small">Catálogo</a>
          @can('reportes.ver')
            <a href="{{ route('reportes.index') }}" class="btn btn-outline btn-small">Reportes</a>
          @endcan
        </div>
      </article>
    </div>
  </section>
@endsection
