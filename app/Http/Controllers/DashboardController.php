<?php

namespace App\Http\Controllers;

use App\Models\InventarioIngreso;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Venta;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $hoy = today();
        $periodoActualDesde = $hoy->copy()->subDays(6)->startOfDay();
        $periodoAnteriorDesde = $hoy->copy()->subDays(13)->startOfDay();
        $periodoAnteriorHasta = $hoy->copy()->subDays(7)->endOfDay();

        $ventasActuales = Venta::vigentes()->whereBetween('fecha', [$periodoActualDesde->toDateString(), $hoy->toDateString()])
            ->selectRaw('DATE(fecha) as dia, SUM(total) as total')
            ->groupBy('dia')->pluck('total', 'dia')->all();
        $ventasAnteriores = Venta::vigentes()->whereBetween('fecha', [$periodoAnteriorDesde->toDateString(), $periodoAnteriorHasta->toDateString()])
            ->selectRaw('DATE(fecha) as dia, SUM(total) as total')
            ->groupBy('dia')->pluck('total', 'dia')->all();
        $serie = $this->serieSieteDias($hoy, $ventasActuales, $ventasAnteriores);

        $ventasMes = (float) Venta::vigentes()->whereYear('fecha', $hoy->year)->whereMonth('fecha', $hoy->month)->sum('total');
        $ventasMesPrevio = (float) Venta::vigentes()->where('fecha', '>=', $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString())
            ->where('fecha', '<', $hoy->copy()->startOfMonth()->toDateString())->sum('total');
        $variacionMes = $ventasMesPrevio > 0 ? (int) round((($ventasMes - $ventasMesPrevio) / $ventasMesPrevio) * 100) : null;

        $productosDisponibles = Producto::activos()->conStock()->where('stock', '>', 0)->count();
        $productosSinStock = Producto::activos()->conStock()->where('stock', '<=', 0)->count();

        $estados = Arr::except(Pedido::ESTADOS, 'Cancelado');
        $conteo = Pedido::select('estado', DB::raw('COUNT(*) as n'))->groupBy('estado')->pluck('n', 'estado');
        $conteoEstados = [];
        $tarjetas = [];
        foreach (array_keys($estados) as $e) {
            $conteoEstados[$e] = (int) ($conteo[$e] ?? 0);
            $tarjetas[$e] = Pedido::with('cliente')->where('estado', $e)
                ->orderBy('fecha_entrega')->orderByDesc('id')->limit(2)->get();
        }

        $productosBajos = Producto::activos()->conStock()->stockBajo()->orderByRaw('(stock_minimo - stock) DESC')->limit(4)->get();
        $porVencer = Pedido::with('cliente')->abiertos()
            ->whereDate('fecha_entrega', '<=', $hoy->copy()->addDays(7))->orderBy('fecha_entrega')->get();
        $conSaldo = Pedido::with('cliente')->whereNotIn('estado', Pedido::FINALES)
            ->whereColumn('total_pedido', '>', 'adelanto')->get()
            ->sortByDesc(fn ($p) => $p->saldo)->values();
        $pedidosOperativos = Pedido::whereNotIn('estado', Pedido::FINALES)->count();
        $pedidosEntregados = Pedido::where('estado', 'Entregado')->count();
        $pedidosCancelados = Pedido::where('estado', 'Cancelado')->count();
        $pedidosEvaluados = $pedidosOperativos + $pedidosEntregados;

        return view('dashboard', [
            'mesActual' => ucfirst($hoy->translatedFormat('F Y')),
            'serie' => $serie,
            'tipoSerie' => 'ingresos',
            'ventasMes' => $ventasMes,
            'variacionMes' => $variacionMes,
            'pedidosActivos' => Pedido::activos()->count(),
            'productosDisponibles' => $productosDisponibles,
            'productosSinStock' => $productosSinStock,
            'estados' => $estados,
            'conteoEstados' => $conteoEstados,
            'tarjetas' => $tarjetas,
            'ultimasVentas' => Venta::vigentes()->with(['cliente', 'usuario'])->latest('id')->limit(6)->get(),
            'ventasTotales' => Venta::vigentes()->count(),
            'productosBajos' => $productosBajos,
            'stockBajoTotal' => Producto::activos()->conStock()->stockBajo()->count(),
            'porVencer' => $porVencer,
            'conSaldo' => $conSaldo,
            'saldoTotal' => $conSaldo->sum(fn ($p) => $p->saldo),
            'donut' => [
                'porcentaje' => $pedidosEvaluados > 0 ? (int) round($pedidosEntregados / $pedidosEvaluados * 100) : 0,
                'primario' => 'Entregados',
                'primarioCantidad' => $pedidosEntregados,
                'secundario' => 'En operación',
                'secundarioCantidad' => $pedidosOperativos,
                'nota' => $pedidosCancelados,
                'notaTexto' => 'cancelados',
                'total' => $pedidosEvaluados,
            ],
        ]);
    }

    /**
     * Prepara los valores y coordenadas SVG de los últimos siete días frente a la semana previa.
     */
    private function serieSieteDias($hoy, array $valoresActuales, array $valoresAnteriores): array
    {
        $items = [];
        for ($indice = 0; $indice < 7; $indice++) {
            $fecha = $hoy->copy()->subDays(6 - $indice);
            $anterior = $fecha->copy()->subDays(7);
            $items[] = [
                'fecha' => $fecha->toDateString(),
                'etiqueta' => mb_strtolower($fecha->locale('es')->translatedFormat('D')),
                'actual' => (float) ($valoresActuales[$fecha->toDateString()] ?? 0),
                'anterior' => (float) ($valoresAnteriores[$anterior->toDateString()] ?? 0),
            ];
        }

        $maximo = max(1, ...array_merge(
            array_column($items, 'actual'),
            array_column($items, 'anterior')
        ));

        foreach ($items as $indice => &$item) {
            $item['x'] = 30 + ($indice * 66);
            $item['altoActual'] = round($item['actual'] / $maximo * 82, 2);
            $item['altoAnterior'] = round($item['anterior'] / $maximo * 82, 2);
            $item['yActual'] = round(118 - ($item['actual'] / $maximo * 82), 2);
            $item['yAnterior'] = round(118 - ($item['anterior'] / $maximo * 82), 2);
            $item['xBarra'] = 28 + ($indice * 58);
        }
        unset($item);

        $primero = $items[0];
        $ultimo = $items[count($items) - 1];
        $areaActual = 'M ' . $primero['x'] . ' 118';
        $areaAnterior = 'M ' . $primero['x'] . ' 118';
        $lineaActual = '';
        $lineaAnterior = '';
        foreach ($items as $item) {
            $lineaActual .= ' L ' . $item['x'] . ' ' . $item['yActual'];
            $lineaAnterior .= ' L ' . $item['x'] . ' ' . $item['yAnterior'];
        }
        $areaActual .= $lineaActual . ' L ' . $ultimo['x'] . ' 118 Z';
        $areaAnterior .= $lineaAnterior . ' L ' . $ultimo['x'] . ' 118 Z';

        return [
            'items' => $items,
            'totalActual' => array_sum(array_column($items, 'actual')),
            'totalAnterior' => array_sum(array_column($items, 'anterior')),
            'areaActual' => $areaActual,
            'areaAnterior' => $areaAnterior,
        ];
    }
}
