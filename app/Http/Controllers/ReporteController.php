<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Support\ReporteExportador;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class ReporteController extends Controller
{
    public function index(Request $request)
    {
        $desde = $this->fecha($request->query('desde'));
        $hasta = $this->fecha($request->query('hasta'));
        if ($desde && $hasta && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        // Tarjetas de periodo: semana del mes, mes, trimestre o año elegidos se traducen a desde/hasta.
        $seleccion = $this->seleccionPeriodo($request);
        if ($rango = $this->rangoPeriodo((string) $request->query('rango'), $seleccion)) {
            [$desde, $hasta] = $rango;
        }
        $tipo = in_array($request->query('tipo'), ['pedidos', 'inventario'], true)
            ? $request->query('tipo')
            : 'ventas';
        if ($tipo === 'inventario') {
            // La tabla va por páginas de 15; los totales cuentan todo el inventario.
            // Con ?imprimir=1 se muestra completo y se abre el diálogo de impresión.
            $consulta = Producto::activos()->conStock()->orderBy('nombre')->orderBy('id');
            $productosInventario = (clone $consulta)->get();
            $reservado = Producto::reservadoPorProducto();
            $imprimir = $request->boolean('imprimir');

            return view('reportes.inventario', [
                'productos' => $imprimir ? $productosInventario : $consulta->paginate(15)->withQueryString(),
                'imprimir' => $imprimir,
                'reservado' => $reservado,
                'generado' => now(),
                'totalProductos' => $productosInventario->count(),
                'totalUnidades' => (int) $productosInventario->sum('stock'),
                'totalReservado' => (int) $productosInventario->sum(fn ($p) => $reservado[$p->id] ?? 0),
                'totalDisponible' => (int) $productosInventario->sum(fn ($p) => max(0, $p->stock - ($reservado[$p->id] ?? 0))),
                'valorInventario' => (float) $productosInventario->sum(fn ($p) => $p->stock * $p->precio),
                'productosBajos' => $productosInventario->filter(fn ($p) => $p->stock === 0 || $p->stock < $p->stock_minimo)->count(),
            ]);
        }
        $clienteId = (int) $request->query('cliente', 0);
        $productoId = (int) $request->query('producto', 0);
        $categoria = trim((string) $request->query('categoria', ''));
        $color = trim((string) $request->query('color', ''));
        $vendedorId = $tipo === 'ventas' ? (int) $request->query('vendedor', 0) : 0; // los pedidos no guardan quién los registró
        $agrupar = $tipo === 'ventas' && array_key_exists((string) $request->query('agrupar'), self::AGRUPACIONES) ? (string) $request->query('agrupar') : '';
        $tituloReporte = $this->tituloReporte($desde, $hasta);
        $export = in_array($request->query('export'), ['pdf', 'excel'], true) ? $request->query('export') : '';
        $parametros = array_merge($request->query(), ['desde' => $desde, 'hasta' => $hasta]);
        unset($parametros['export'], $parametros['page'], $parametros['periodo'], $parametros['rango'],
            $parametros['mes'], $parametros['semana'], $parametros['anio'], $parametros['trimestre']);
        $parametros = array_filter($parametros, fn ($v) => $v !== null && $v !== '');

        $comunes = [
            'tipo' => $tipo,
            'tituloReporte' => $tituloReporte,
            'clientes' => Cliente::orderBy('nombre')->get(),
            'productos' => Producto::orderBy('nombre')->get(),
            'tiposPedido' => Pedido::TIPOS,
            'categorias' => Producto::CATEGORIAS,
            'colores' => Producto::whereRaw("TRIM(COALESCE(color, '')) <> ''")->distinct()->orderBy('color')->pluck('color'),
            'desde' => $desde, 'hasta' => $hasta,
            'vendedores' => Usuario::whereIn('id', Venta::select('usuario_id'))->orWhere('rol', 'Vendedor')->orderBy('nombre')->get(['id', 'nombre', 'usuario']),
            'seleccion' => $seleccion,
            'agrupar' => $agrupar,
            'agrupaciones' => self::AGRUPACIONES,
            'opcionesPeriodo' => $this->opcionesPeriodo($seleccion),
            'clienteId' => $clienteId, 'productoId' => $productoId, 'vendedorId' => $vendedorId,
            'categoriaFiltro' => $categoria, 'colorFiltro' => $color,
            'pdfLink' => route('reportes.index', array_merge($parametros, ['export' => 'pdf'])),
            'excelLink' => route('reportes.index', array_merge($parametros, ['export' => 'excel'])),
        ];

        $filtroProducto = function ($q) use ($productoId, $categoria, $color) {
            $q->when($productoId > 0, fn ($w) => $w->where('productos.id', $productoId))
              ->when($categoria !== '', fn ($w) => $w->where('productos.categoria', $categoria))
              ->when($color !== '', fn ($w) => $w->where('productos.color', $color));
        };
        $hayFiltroProducto = $productoId > 0 || $categoria !== '' || $color !== '';

        if ($tipo === 'pedidos') {
            $pedidos = Pedido::with(['cliente', 'productoBase', 'items.producto'])
                ->when($desde, fn ($q) => $q->whereDate('created_at', '>=', $desde))
                ->when($hasta, fn ($q) => $q->whereDate('created_at', '<=', $hasta))
                ->when($clienteId > 0, fn ($q) => $q->where('cliente_id', $clienteId))
                ->when($hayFiltroProducto, fn ($q) => $q->whereHas('items.producto', $filtroProducto))
                ->orderByDesc('id')->get();
            $vigentes = $pedidos->where('estado', '!=', 'Cancelado');

            // Resumen, tabla y exportaciones usan el mismo criterio: sin cancelados, y el saldo
            // solo cuenta pedidos abiertos (un pedido entregado ya se cobró en su venta).
            $datosVista = $comunes + [
                'pedidos' => $pedidos,
                'totalPedidos' => (float) $vigentes->sum('total_pedido'),
                'adelantos' => (float) $vigentes->sum('adelanto'),
                'saldoPendiente' => (float) $vigentes->sum(fn ($p) => $p->saldo_pendiente),
            ];
            $filas = $pedidos->map(fn ($p) => [
                $p->id,
                $p->created_at?->format('d/m/Y') ?? '',
                $p->fecha_entrega?->format('d/m/Y') ?? '',
                $p->cliente->nombre ?? '—',
                Pedido::TIPOS[$p->tipo_pedido] ?? $p->tipo_pedido,
                $p->priorizado ? 'Prioritario' : 'Normal',
                implode(' · ', $p->items_lista) . ($p->tipo_pedido === 'personalizado'
                    ? ' · Base genérica: ' . ($p->productoBase->nombre ?? 'Ninguna') . ' · ' . $p->items->map(fn ($i) => $i->producto_nombre . ': ' . $i->detalle . ' — ' . $i->diseno)->implode(' | ')
                    : ''),
                (float) ($p->total_pedido),
                (float) ($p->adelanto),
                (float) ($p->saldo_pendiente),
                $p->estado_etiqueta,
            ])->all();

            return $this->exportar($export, $tipo, $tituloReporte, [
                'Nº', 'Pedido', 'Entrega', 'Cliente', 'Tipo', 'Prioridad', 'Productos solicitados',
                'Total (Bs)', 'Adelanto (Bs)', 'Saldo (Bs)', 'Estado',
            ], $filas, [
                ['Pedidos', $pedidos->count()],
                ['Total pedidos no cancelados (Bs)', (float) ($datosVista['totalPedidos'])],
                ['Adelantos de pedidos no cancelados (Bs)', (float) ($datosVista['adelantos'])],
                ['Saldo pendiente (Bs)', (float) ($datosVista['saldoPendiente'])],
            ], [
                'TOTAL (sin cancelados)', '', '', '', '', '', '',
                (float) ($datosVista['totalPedidos']),
                (float) ($datosVista['adelantos']),
                (float) ($datosVista['saldoPendiente']),
                '',
            ], [34, 56, 56, 80, 74, 50, 112, 58, 58, 58, 62], $this->periodoTexto($desde, $hasta), [
                ['titulo' => 'Pedidos por estado', 'datos' => $pedidos->countBy(fn ($p) => $p->estado_etiqueta)->all()],
                ['titulo' => 'Pedidos por tipo', 'datos' => $pedidos->countBy(fn ($p) => Pedido::TIPOS[$p->tipo_pedido] ?? $p->tipo_pedido)->all()],
                ['titulo' => 'Cobrado y por cobrar (Bs)', 'datos' => [
                    'Adelantos cobrados' => $datosVista['adelantos'],
                    'Saldo por cobrar' => $datosVista['saldoPendiente'],
                ]],
            ]) ?? view('reportes.index', $datosVista);
        }

        $ventas = Venta::vigentes()->with('cliente')->has('detalles')
            ->when($desde, fn ($q) => $q->whereDate('fecha', '>=', $desde))
            ->when($hasta, fn ($q) => $q->whereDate('fecha', '<=', $hasta))
            ->when($clienteId > 0, fn ($q) => $q->where('cliente_id', $clienteId))
            ->when($vendedorId > 0, fn ($q) => $q->where('usuario_id', $vendedorId))
            ->when($hayFiltroProducto, fn ($q) => $q->whereHas('detalles.producto', $filtroProducto))
            ->get();

        // Las líneas respetan el filtro de producto. Los totales por venta/cliente/periodo salen
        // de la lista de ventas (una fila por venta) para no duplicar importes: el sistema PHP
        // original sumaba v.total sobre un JOIN con el detalle y contaba de más las ventas con
        // varias líneas.
        $lineas = VentaDetalle::with(['producto', 'venta.cliente', 'venta.usuario'])->whereIn('venta_id', $ventas->pluck('id'))
            ->when($hayFiltroProducto, fn ($q) => $q->whereHas('producto', $filtroProducto))
            ->get();

        $detalle = $lineas->sortByDesc('venta_id')->values();
        $datosVista = $comunes + [
            // Con filtro de producto solo cuentan las líneas filtradas (brutas); sin filtro, el neto de cada venta.
            'ingresos' => $hayFiltroProducto ? (float) $lineas->sum('subtotal') : (float) $ventas->sum('total'),
            'descuentos' => $hayFiltroProducto ? null : (float) $ventas->sum('descuento'),
            'numVentas' => $ventas->count(),
            'detalle' => $detalle,
        ];
        if ($agrupar !== '') {
            return $this->reporteAgrupado($agrupar, $detalle, $datosVista, $export, $tipo, $desde, $hasta);
        }

        $filas = $detalle->map(fn ($d) => [
            $d->venta->fecha?->format('d/m/Y') ?? '',
            $d->venta_id,
            $d->venta->nombre_cliente ?? '—',
            $d->producto->nombre ?? '—',
            $d->producto->categoria ?? '—',
            $d->producto->color ?? '—',
            $d->cantidad,
            (float) ($d->precio_unitario),
            (float) ($d->subtotal),
        ])->all();

        return $this->exportar($export, $tipo, $tituloReporte, [
            'Fecha', 'Nº venta', 'Cliente', 'Producto', 'Categoría', 'Color',
            'Cantidad', 'Precio unitario (Bs)', 'Subtotal (Bs)',
        ], $filas, [
            ['Ventas', $datosVista['numVentas']],
            ...($datosVista['descuentos'] !== null
                ? [['Descuentos otorgados (Bs)', (float) ($datosVista['descuentos'])]] : []),
            ['Ingresos totales (Bs)', (float) ($datosVista['ingresos'])],
        ], [
            'TOTAL', '', '', '', '', '',
            (int) $detalle->sum('cantidad'), '',
            (float) ($detalle->sum('subtotal')),
        ], [45, 40, 82, 135, 90, 50, 40, 65, 68], $this->periodoTexto($desde, $hasta), [
            ['titulo' => 'Ingresos por categoría (Bs)', 'datos' => $detalle->groupBy(fn ($d) => $d->producto->categoria ?? 'Sin categoría')->map->sum('subtotal')->all()],
            ['titulo' => 'Ingresos por forma de pago (Bs)', 'datos' => $detalle->groupBy(fn ($d) => $d->venta->forma_pago ?: 'Sin registrar')->map->sum('subtotal')->all()],
            ['titulo' => 'Productos más vendidos (unidades)', 'datos' => $detalle->groupBy(fn ($d) => $d->producto->nombre ?? '—')->map->sum('cantidad')->all()],
        ]) ?? view('reportes.index', $datosVista);
    }

    private const AGRUPACIONES = ['producto' => 'producto', 'categoria' => 'categoría', 'vendedor' => 'vendedor'];

    /**
     * Resumen de las líneas de venta filtradas por producto, categoría o vendedor, de mayor a menor ingreso.
     * Los importes son los subtotales de las líneas (antes del descuento global de cada venta).
     */
    private function reporteAgrupado(string $agrupar, $detalle, array $datosVista, string $export, string $tipo, ?string $desde, ?string $hasta)
    {
        $etiqueta = self::AGRUPACIONES[$agrupar];
        $totalIngresos = (float) $detalle->sum('subtotal');
        $porcentaje = fn (float $v) => number_format($totalIngresos > 0 ? $v * 100 / $totalIngresos : 0, 1, ',', '') . ' %';
        $vendedor = fn ($d) => $d->venta->usuario ? $d->venta->usuario->nombre . ' (' . $d->venta->usuario->usuario . ')' : 'Sin vendedor';

        $grupos = $detalle->groupBy(match ($agrupar) {
            'producto' => fn ($d) => $d->producto_id,
            'categoria' => fn ($d) => $d->producto->categoria ?? 'Sin categoría',
            'vendedor' => fn ($d) => $d->venta->usuario_id ?? 0,
        })->map(function ($ls) use ($agrupar, $vendedor) {
            $d = $ls->first();
            return [
                'nombre' => match ($agrupar) {
                    'producto' => $d->producto->nombre ?? '—',
                    'categoria' => $d->producto->categoria ?? 'Sin categoría',
                    'vendedor' => $vendedor($d),
                },
                'categoria' => $d->producto->categoria ?? '—',
                'productos' => $ls->pluck('producto_id')->unique()->count(),
                'unidades' => (int) $ls->sum('cantidad'),
                'ventas' => $ls->pluck('venta_id')->unique()->count(),
                'ingresos' => (float) $ls->sum('subtotal'),
            ];
        })->sortByDesc('ingresos')->values();

        $unidades = (int) $detalle->sum('cantidad');
        $numVentas = $detalle->pluck('venta_id')->unique()->count();
        [$columnas, $filas, $totales, $anchos] = match ($agrupar) {
            'producto' => [
                ['Producto', 'Categoría', 'Unidades', 'Nº ventas', 'Ingresos (Bs)', '% del total'],
                $grupos->map(fn ($g) => [$g['nombre'], $g['categoria'], $g['unidades'], $g['ventas'], $g['ingresos'], $porcentaje($g['ingresos'])]),
                ['TOTAL', '', $unidades, $numVentas, $totalIngresos, '100,0 %'],
                [210, 130, 60, 60, 90, 70],
            ],
            'categoria' => [
                ['Categoría', 'Productos distintos', 'Unidades', 'Nº ventas', 'Ingresos (Bs)', '% del total'],
                $grupos->map(fn ($g) => [$g['nombre'], $g['productos'], $g['unidades'], $g['ventas'], $g['ingresos'], $porcentaje($g['ingresos'])]),
                ['TOTAL', $detalle->pluck('producto_id')->unique()->count(), $unidades, $numVentas, $totalIngresos, '100,0 %'],
                [200, 90, 60, 60, 90, 70],
            ],
            'vendedor' => [
                ['Vendedor', 'Nº ventas', 'Unidades', 'Venta promedio (Bs)', 'Ingresos (Bs)', '% del total'],
                $grupos->map(fn ($g) => [$g['nombre'], $g['ventas'], $g['unidades'], round($g['ingresos'] / max(1, $g['ventas']), 2), $g['ingresos'], $porcentaje($g['ingresos'])]),
                ['TOTAL', $numVentas, $unidades, round($totalIngresos / max(1, $numVentas), 2), $totalIngresos, '100,0 %'],
                [200, 60, 60, 90, 90, 70],
            ],
        };
        $filas = $filas->all();
        $titulo = 'Ventas por ' . $etiqueta . ' — ' . $datosVista['tituloReporte'];
        $resumen = [
            ['Ventas', $numVentas],
            ['Unidades vendidas', $unidades],
            ['Ingresos de las líneas (Bs)', $totalIngresos],
            ...(($datosVista['descuentos'] ?? 0) > 0 ? [['Descuentos globales no repartidos (Bs)', (float) $datosVista['descuentos']]] : []),
        ];

        $datosVista['tituloReporte'] = $titulo;
        $datosVista['agrupado'] = compact('columnas', 'filas', 'totales', 'etiqueta');

        return $this->exportar($export, $tipo . '_por_' . $agrupar, $titulo, $columnas, $filas, $resumen, $totales, $anchos,
            $this->periodoTexto($desde, $hasta), [
                ['titulo' => 'Ingresos por ' . $etiqueta . ' (Bs)', 'datos' => $grupos->pluck('ingresos', 'nombre')->all()],
                ['titulo' => 'Unidades por ' . $etiqueta, 'datos' => $grupos->pluck('unidades', 'nombre')->all()],
            ]) ?? view('reportes.index', $datosVista);
    }

    private function tituloReporte(?string $desde, ?string $hasta): string
    {
        if (!$desde && !$hasta) {
            return 'Reporte General';
        }

        $inicio = $desde ? Carbon::parse($desde) : null;
        $fin = $hasta ? Carbon::parse($hasta) : null;
        if (!$inicio || !$fin) {
            return 'Reporte ' . ($inicio ? 'desde ' . $inicio->format('d/m/Y') : 'hasta ' . $fin->format('d/m/Y'));
        }
        $rango = $inicio->format('d/m/Y') . ' al ' . $fin->format('d/m/Y');
        $mismoAnio = $inicio->year === $fin->year;
        if ($mismoAnio && $inicio->format('m-d') === '01-01' && $fin->format('m-d') === '12-31') {
            return 'Reporte Anual ' . $inicio->year;
        }
        if ($mismoAnio && $inicio->day === 1 && $inicio->month % 3 === 1 && $fin->month === $inicio->month + 2 && $fin->day === $fin->daysInMonth) {
            $t = intdiv($inicio->month - 1, 3) + 1;
            return "Reporte trimestral T$t {$inicio->year} (" . self::MESES[$inicio->month] . ' a ' . self::MESES[$fin->month] . ')';
        }
        if ($mismoAnio && $inicio->month === $fin->month) {
            if ($inicio->day === 1 && $fin->day === $fin->daysInMonth) {
                return 'Reporte mensual mes de ' . self::MESES[$inicio->month];
            }
            if ($inicio->day % 7 === 1 && $fin->day === min($inicio->day + 6, $fin->daysInMonth)) {
                $n = intdiv($inicio->day - 1, 7) + 1;
                return "Reporte semanal: semana $n de " . self::MESES[$inicio->month] . " {$inicio->year} ($rango)";
            }
        }

        return ($inicio->diffInDays($fin) <= 6 ? 'Reporte semanal ' : 'Reporte del ') . $rango;
    }

    /** Valores elegidos en las tarjetas (o los actuales): mes AAAA-MM, semana del mes, año y trimestre. */
    private function seleccionPeriodo(Request $request): array
    {
        $hoy = Carbon::today();
        $mes = (string) $request->query('mes', '');
        $mes = preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', $mes) ? $mes : $hoy->format('Y-m');
        $semanas = self::semanasDelMes($mes);
        $semana = (int) $request->query('semana', $mes === $hoy->format('Y-m') ? intdiv($hoy->day - 1, 7) + 1 : 1);
        $anio = (int) $request->query('anio', $hoy->year);
        $trimestre = (int) $request->query('trimestre', $hoy->quarter);

        return [
            'mes' => $mes,
            'semana' => max(1, min($semanas, $semana)),
            'anio' => $anio >= 2000 && $anio <= 2100 ? $anio : $hoy->year,
            'trimestre' => max(1, min(4, $trimestre)),
        ];
    }

    /** @return array{0:string,1:string}|null */
    private function rangoPeriodo(string $rango, array $sel): ?array
    {
        $mes = Carbon::createFromFormat('Y-m-d', $sel['mes'] . '-01')->startOfDay();
        [$inicio, $fin] = match ($rango) {
            // Semanas del mes en bloques de 7 días: 1-7, 8-14, 15-21, 22-28 y 29 al fin de mes.
            'semana' => [$i = $mes->copy()->addDays(($sel['semana'] - 1) * 7), $i->copy()->addDays(6)->min($mes->copy()->endOfMonth())],
            'mes' => [$mes, $mes->copy()->endOfMonth()],
            'trimestre' => [$i = Carbon::create($sel['anio'], ($sel['trimestre'] - 1) * 3 + 1, 1), $i->copy()->addMonths(2)->endOfMonth()],
            'anio' => [Carbon::create($sel['anio'], 1, 1), Carbon::create($sel['anio'], 12, 31)],
            default => [null, null],
        };

        return $inicio ? [$inicio->format('Y-m-d'), $fin->format('Y-m-d')] : null;
    }

    private static function semanasDelMes(string $mes): int
    {
        return (int) ceil(Carbon::createFromFormat('Y-m-d', $mes . '-01')->daysInMonth / 7);
    }

    /** @return array<int,string> número de semana => "Semana 2 (08/11 al 14/11)" */
    public static function etiquetasSemanas(string $mes): array
    {
        $inicioMes = Carbon::createFromFormat('Y-m-d', $mes . '-01');
        $etiquetas = [];
        for ($n = 1; $n <= self::semanasDelMes($mes); $n++) {
            $i = $inicioMes->copy()->addDays(($n - 1) * 7);
            $f = $i->copy()->addDays(6)->min($inicioMes->copy()->endOfMonth());
            $etiquetas[$n] = "Semana $n (" . $i->format('d/m') . ' al ' . $f->format('d/m') . ')';
        }

        return $etiquetas;
    }

    private function opcionesPeriodo(array $sel): array
    {
        $hoy = Carbon::today()->startOfMonth();
        $primero = collect([Venta::min('fecha'), Pedido::min('created_at')])->filter()->map(fn ($d) => Carbon::parse($d)->startOfMonth())->min();
        $desde = ($primero && $primero->lt($hoy->copy()->subMonths(11))) ? $primero : $hoy->copy()->subMonths(11);
        $seleccionado = Carbon::createFromFormat('Y-m-d', $sel['mes'] . '-01');
        $desde = $desde->min($seleccionado)->copy();

        $meses = [];
        for ($m = $hoy->copy()->max($seleccionado)->copy(); $m->gte($desde); $m->subMonth()) {
            $meses[$m->format('Y-m')] = ucfirst(self::MESES[$m->month]) . ' ' . $m->year;
        }
        $anios = range(max($hoy->year, $sel['anio']), min($desde->year, $sel['anio']));

        return [
            'meses' => $meses,
            'semanas' => self::etiquetasSemanas($sel['mes']),
            'anios' => $anios,
            'trimestres' => [1 => 'T1 · enero a marzo', 2 => 'T2 · abril a junio', 3 => 'T3 · julio a septiembre', 4 => 'T4 · octubre a diciembre'],
        ];
    }

    private const MESES = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
        5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
        9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];

    private function exportar(
        string $formato,
        string $tipo,
        string $titulo,
        array $encabezados,
        array $filas,
        array $resumen,
        array $totales,
        array $anchos,
        string $periodo = '',
        array $graficos = []
    ): ?Response {
        if ($formato === '') {
            return null;
        }

        if ($formato === 'pdf') {
            $contenido = ReporteExportador::pdf($titulo, $encabezados, $filas, $resumen, $totales, $anchos);
            return response($contenido, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . ReporteExportador::nombreArchivo($tipo, $titulo, 'pdf') . '"',
            ]);
        }

        $contenido = ReporteExportador::excel($titulo, $periodo, $encabezados, $filas, $resumen, $totales, $graficos);
        return response($contenido, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . ReporteExportador::nombreArchivo($tipo, $titulo, 'xlsx') . '"',
        ]);
    }

    private function periodoTexto(?string $desde, ?string $hasta): string
    {
        $f = fn (string $d) => Carbon::parse($d)->format('d/m/Y');
        return match (true) {
            $desde && $hasta => $f($desde) . ' al ' . $f($hasta),
            (bool) $desde => 'Desde ' . $f($desde),
            (bool) $hasta => 'Hasta ' . $f($hasta),
            default => 'Todos los registros',
        };
    }

    private function fecha($valor): ?string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $valor)->format('Y-m-d') === $valor ? $valor : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
