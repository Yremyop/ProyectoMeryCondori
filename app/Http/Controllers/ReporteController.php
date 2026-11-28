<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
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
        $tipo = $request->query('tipo') === 'pedidos' ? 'pedidos' : 'ventas';
        $clienteId = (int) $request->query('cliente', 0);
        $productoId = (int) $request->query('producto', 0);
        $categoria = trim((string) $request->query('categoria', ''));
        $color = trim((string) $request->query('color', ''));
        $tituloReporte = $this->tituloReporte($desde, $hasta);
        $export = in_array($request->query('export'), ['pdf', 'excel'], true) ? $request->query('export') : '';
        $parametros = $request->query();
        unset($parametros['export'], $parametros['page'], $parametros['periodo']);

        $comunes = [
            'tipo' => $tipo,
            'tituloReporte' => $tituloReporte,
            'clientes' => Cliente::orderBy('nombre')->get(),
            'productos' => Producto::orderBy('nombre')->get(),
            'tiposPedido' => Pedido::TIPOS,
            'estadosPedido' => Pedido::ESTADOS,
            'categorias' => Producto::CATEGORIAS,
            'colores' => Producto::whereRaw("TRIM(COALESCE(color, '')) <> ''")->distinct()->orderBy('color')->pluck('color'),
            'desde' => $desde, 'hasta' => $hasta,
            'clienteId' => $clienteId, 'productoId' => $productoId,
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
                    ? ' · Base genérica: ' . ($p->productoBase->nombre ?? 'Ninguna') . ' · ' . $p->tamano . ' · ' . $p->colores . ' · ' . $p->diseno
                    : ''),
                $this->numeroExcel($p->total_pedido),
                $this->numeroExcel($p->adelanto),
                $this->numeroExcel($p->saldo_pendiente),
                Pedido::ESTADOS[$p->estado] ?? $p->estado,
            ])->all();

            return $this->exportar($export, $tipo, $tituloReporte, [
                'Nº', 'Pedido', 'Entrega', 'Cliente', 'Tipo', 'Prioridad', 'Productos solicitados',
                'Total (Bs)', 'Adelanto (Bs)', 'Saldo (Bs)', 'Estado',
            ], $filas, [
                ['Pedidos', $pedidos->count()],
                ['Total pedidos no cancelados (Bs)', $this->numeroExcel($datosVista['totalPedidos'])],
                ['Adelantos de pedidos no cancelados (Bs)', $this->numeroExcel($datosVista['adelantos'])],
                ['Saldo pendiente (Bs)', $this->numeroExcel($datosVista['saldoPendiente'])],
            ], [
                'TOTAL (sin cancelados)', '', '', '', '', '', '',
                $this->numeroExcel($datosVista['totalPedidos']),
                $this->numeroExcel($datosVista['adelantos']),
                $this->numeroExcel($datosVista['saldoPendiente']),
                '',
            ], [34, 56, 56, 80, 74, 50, 112, 58, 58, 58, 62]) ?? view('reportes.index', $datosVista);
        }

        $ventas = Venta::vigentes()->with('cliente')->has('detalles')
            ->when($desde, fn ($q) => $q->whereDate('fecha', '>=', $desde))
            ->when($hasta, fn ($q) => $q->whereDate('fecha', '<=', $hasta))
            ->when($clienteId > 0, fn ($q) => $q->where('cliente_id', $clienteId))
            ->when($hayFiltroProducto, fn ($q) => $q->whereHas('detalles.producto', $filtroProducto))
            ->get();

        // Las líneas respetan el filtro de producto. Los totales por venta/cliente/periodo salen
        // de la lista de ventas (una fila por venta) para no duplicar importes: el sistema PHP
        // original sumaba v.total sobre un JOIN con el detalle y contaba de más las ventas con
        // varias líneas.
        $lineas = VentaDetalle::with(['producto', 'venta.cliente'])->whereIn('venta_id', $ventas->pluck('id'))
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
        $filas = $detalle->map(fn ($d) => [
            $d->venta->fecha?->format('d/m/Y') ?? '',
            $d->venta_id,
            $d->venta->cliente->nombre ?? '—',
            $d->producto->nombre ?? '—',
            $d->producto->categoria ?? '—',
            $d->producto->color ?? '—',
            $d->cantidad,
            $this->numeroExcel($d->precio_unitario),
            $this->numeroExcel($d->subtotal),
        ])->all();

        return $this->exportar($export, $tipo, $tituloReporte, [
            'Fecha', 'Nº venta', 'Cliente', 'Producto', 'Categoría', 'Color',
            'Cantidad', 'Precio unitario (Bs)', 'Subtotal (Bs)',
        ], $filas, [
            ['Ventas', $datosVista['numVentas']],
            ...($datosVista['descuentos'] !== null
                ? [['Descuentos otorgados (Bs)', $this->numeroExcel($datosVista['descuentos'])]] : []),
            ['Ingresos totales (Bs)', $this->numeroExcel($datosVista['ingresos'])],
        ], [
            'TOTAL', '', '', '', '', '',
            $detalle->sum('cantidad'), '',
            $this->numeroExcel($detalle->sum('subtotal')),
        ], [45, 40, 82, 135, 90, 50, 40, 65, 68]) ?? view('reportes.index', $datosVista);
    }

    private function tituloReporte(?string $desde, ?string $hasta): string
    {
        if (!$desde && !$hasta) {
            return 'Reporte General';
        }

        $inicio = $desde ? Carbon::parse($desde) : null;
        $fin = $hasta ? Carbon::parse($hasta) : null;
        if ($inicio && $fin && $inicio->year === $fin->year
            && $inicio->format('m-d') === '01-01' && $fin->format('m-d') === '12-31') {
            return 'Reporte Anual ' . $inicio->year;
        }
        if ($inicio && $fin && $inicio->year === $fin->year && $inicio->month === $fin->month
            && $inicio->day === 1 && $fin->day === $fin->daysInMonth) {
            $meses = [
                1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
                5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
                9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
            ];
            return 'Reporte mensual mes de ' . $meses[$inicio->month];
        }
        if ($inicio && $fin) {
            return 'Reporte semanal ' . $inicio->format('d/m/Y') . ' al ' . $fin->format('d/m/Y');
        }

        return 'Reporte semanal ' . ($inicio ? 'desde ' . $inicio->format('d/m/Y') : 'hasta ' . $fin->format('d/m/Y'));
    }

    private function exportar(
        string $formato,
        string $tipo,
        string $titulo,
        array $encabezados,
        array $filas,
        array $resumen,
        array $totales,
        array $anchos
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

        $contenido = ReporteExportador::excel($titulo, $encabezados, $filas, $resumen, $totales);
        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . ReporteExportador::nombreArchivo($tipo, $titulo, 'csv') . '"',
        ]);
    }

    private function numeroExcel(float|int $numero): string
    {
        return number_format((float) $numero, 2, ',', '');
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
