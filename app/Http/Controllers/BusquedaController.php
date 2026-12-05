<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Venta;
use App\Support\TextoBusqueda;
use Illuminate\Http\Request;

class BusquedaController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $res = $this->resultados($q);

        return view('busqueda.index', ['q' => $q, 'res' => $res, 'total' => collect($res)->sum(fn ($c) => $c->count())]);
    }

    public function sugerencias(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $res = $this->resultados($q);
        $items = collect();

        foreach ($res['clientes'] as $cliente) {
            $items->push([
                'titulo' => $cliente->nombre,
                'detalle' => 'Cliente · ' . ($cliente->documento ?: 'sin carnet/NIT'),
                'url' => route('clientes.edit', $cliente),
            ]);
        }

        foreach ($res['productos'] as $producto) {
            $items->push([
                'titulo' => $producto->nombre,
                'detalle' => 'Producto · ' . ($producto->codigo ?: 'sin código'),
                'url' => route('productos.show', $producto),
            ]);
        }

        foreach ($res['pedidos'] as $pedido) {
            $items->push([
                'titulo' => 'Pedido #' . $pedido->id,
                'detalle' => 'Pedido · ' . ($pedido->cliente->nombre ?? 'sin cliente'),
                'url' => route('pedidos.index'),
            ]);
        }

        foreach ($res['ventas'] as $venta) {
            $items->push([
                'titulo' => 'Venta #' . $venta->id,
                'detalle' => 'Venta · ' . ($venta->nombre_cliente ?? 'sin cliente'),
                'url' => route('facturas.show', $venta),
            ]);
        }

        return response()->json(['items' => $items->take(8)->values()]);
    }

    private function resultados(string $q): array
    {
        $res = ['clientes' => collect(), 'productos' => collect(), 'pedidos' => collect(), 'ventas' => collect()];
        if ($q === '') {
            return $res;
        }

        $like = '%' . TextoBusqueda::normalizar($q) . '%';
        $id = ctype_digit($q) ? (int) $q : 0;
        $nombreSql = TextoBusqueda::expresionSql('nombre');

        $res['clientes'] = Cliente::buscar($q)->orderBy('nombre')->limit(8)->get();
        $res['productos'] = Producto::activos()
            ->where(fn ($w) => $w->whereRaw(TextoBusqueda::expresionSql('nombre') . ' LIKE ?', [$like])
                ->orWhereRaw(TextoBusqueda::expresionSql('codigo') . ' LIKE ?', [$like]))
            ->orderBy('nombre')->limit(8)->get();
        $res['pedidos'] = Pedido::with('cliente')
            ->where(fn ($w) => $w->whereRaw(TextoBusqueda::expresionSql('diseno') . ' LIKE ?', [$like])
                ->orWhere('id', $id)
                ->orWhereHas('cliente', fn ($c) => $c->whereRaw($nombreSql . ' LIKE ?', [$like])))
            ->orderByDesc('id')->limit(8)->get();
        $res['ventas'] = Venta::with('cliente')
            ->where(fn ($w) => $w->where('id', $id)
                ->orWhereRaw(TextoBusqueda::expresionSql('cliente_nombre_snapshot') . ' LIKE ?', [$like]))
            ->orderByDesc('id')->limit(8)->get();

        return $res;
    }
}
