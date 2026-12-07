<?php

namespace App\Http\Controllers;

use App\Models\InventarioIngreso;
use App\Models\LogSeguridad;
use App\Models\Pedido;
use App\Models\PrecioHistorial;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioController extends Controller
{
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $categoria = (string) $request->query('categoria', '');
        $color = trim((string) $request->query('color', ''));
        $orden = $request->query('orden') === 'desc' ? 'desc' : 'asc';
        $estado = $request->query('estado', '');
        $estado = in_array($estado, ['ok', 'sin stock'], true) ? $estado : '';

        return view('inventario.index', [
            'productos' => Producto::activos()->conStock()->filtrar($buscar, $categoria, $color, $orden)
                ->when($estado === 'ok', fn ($query) => $query->where('stock', '>', 0))
                ->when($estado === 'sin stock', fn ($query) => $query->where('stock', '<=', 0))
                ->paginate(15)->withQueryString(),
            // Unidades apartadas por pedidos Listo: siguen en stock hasta facturar; si el pedido se cancela, dejan de estar reservadas.
            'reservado' => Producto::reservadoPorProducto(),
            'historialPrecios' => PrecioHistorial::with(['producto', 'usuario'])->latest('id')
                ->paginate(15, ['*'], 'pagina_precios')->withQueryString(),
            'ingresos' => InventarioIngreso::with(['producto', 'usuario'])->latest('id')
                ->paginate(15, ['*'], 'pagina_ingresos')->withQueryString(),
            'productosParaIngreso' => Producto::disponiblesParaIngreso()
                ->orderBy('nombre')->get(['id', 'codigo', 'nombre', 'activo']),
            'colores' => Producto::activos()->whereRaw("TRIM(COALESCE(color, '')) <> ''")->distinct()->orderBy('color')->pluck('color'),
            'buscar' => $buscar, 'categoriaFiltro' => $categoria, 'colorFiltro' => $color, 'orden' => $orden, 'estadoFiltro' => $estado,
            'hayFiltros' => $buscar !== '' || $categoria !== '' || $color !== '' || $estado !== '',
        ]);
    }

    public function ajustar(Request $request, Producto $producto)
    {
        if ($producto->es_personalizado) {
            return back()->with('error', "{$producto->nombre} es un producto personalizado: no maneja stock. Su precio se cambia desde el Catálogo.");
        }
        $datos = $request->validate([
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'precio' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
        ], [
            'precio.min' => 'El precio debe ser mayor a cero.',
            'precio.max' => 'El precio es demasiado grande.',
            'stock.max' => 'El stock no puede pasar de 100000 unidades.',
        ]);

        $promovidos = DB::transaction(function () use ($producto, $datos, $request) {
            // Se relee con bloqueo: el precio y el stock "anteriores" deben ser los reales, no los de la pantalla.
            $producto = Producto::lockForUpdate()->findOrFail($producto->id);
            $comprometido = $producto->comprometido();
            if ($datos['stock'] < $comprometido) {
                throw ValidationException::withMessages([
                    'stock' => "No puedes dejar {$producto->nombre} con {$datos['stock']} u.: hay {$comprometido} u. prometidas a pedidos Listo.",
                ]);
            }

            $anterior = $producto->precio;
            $stockAnterior = $producto->stock;
            $producto->update($datos);
            PrecioHistorial::registrar($producto->id, $anterior, (float) $datos['precio'], $request->user()->id);
            if ($stockAnterior !== (int) $datos['stock']) {
                LogSeguridad::registrar('ajuste_stock', "{$request->user()->usuario}: {$producto->codigo} stock {$stockAnterior} → {$datos['stock']}");
            }

            return $datos['stock'] > $stockAnterior ? Pedido::promoverListos([$producto->id]) : [];
        });

        return back()->with('ok', 'Inventario de ' . $producto->nombre . ' actualizado.' . Pedido::avisoPromovidos($promovidos));
    }

    public function ingresar(Request $request, Producto $producto)
    {
        $datos = $request->validate([
            'cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $promovidos = DB::transaction(function () use ($producto, $datos, $request) {
            // Mismo criterio que el ingreso múltiple: incluye el producto interno de un pedido personalizado.
            $productoBloqueado = Producto::disponiblesParaIngreso()->whereKey($producto->id)->lockForUpdate()->firstOrFail();
            if ($productoBloqueado->stock > 100000 - $datos['cantidad']) {
                throw ValidationException::withMessages([
                    'cantidad' => 'La entrada supera el máximo de stock permitido (100000 unidades).',
                ]);
            }
            if (!$productoBloqueado->activo) {
                $productoBloqueado->update(['activo' => true]);
            }

            $productoBloqueado->increment('stock', $datos['cantidad']);
            InventarioIngreso::create([
                'producto_id' => $productoBloqueado->id,
                'usuario_id' => $request->user()->id,
                'cantidad' => $datos['cantidad'],
            ]);

            return Pedido::promoverListos([$productoBloqueado->id]);
        });

        return back()->with('ok', "Entrada de {$datos['cantidad']} u. registrada para {$producto->nombre}." . Pedido::avisoPromovidos($promovidos));
    }

    public function ingresarVarios(Request $request)
    {
        $datos = $request->validate([
            'entradas' => ['required', 'array', 'min:1'],
            'entradas.*' => ['required', 'array:producto_id,cantidad'],
            'entradas.*.producto_id' => [
                'bail', 'required', 'integer',
                function ($attribute, $value, $fail) {
                    if (!Producto::disponiblesParaIngreso()->whereKey($value)->exists()) {
                        $fail('El producto ya no está disponible para ingreso. Actualiza la página e inténtalo de nuevo.');
                    }
                },
            ],
            'entradas.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $promovidos = DB::transaction(function () use ($datos, $request) {
            $ids = collect($datos['entradas'])->pluck('producto_id')->unique()->all();
            $productos = Producto::whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($datos['entradas'] as $indice => $entrada) {
                $producto = $productos->get((int) $entrada['producto_id']);
                if (!$producto || !Producto::disponiblesParaIngreso()->whereKey($producto->id)->exists()) {
                    throw ValidationException::withMessages([
                        "entradas.{$indice}.producto_id" => 'El producto ya no está disponible para ingreso. Actualiza la página e inténtalo de nuevo.',
                    ]);
                }

                $cantidad = (int) $entrada['cantidad'];
                if ($producto->stock > 100000 - $cantidad) {
                    throw ValidationException::withMessages([
                        "entradas.{$indice}.cantidad" => 'La entrada supera el máximo de stock permitido (100000 unidades).',
                    ]);
                }

                if (!$producto->activo) {
                    $producto->update(['activo' => true]);
                }
                $producto->increment('stock', $cantidad);
                InventarioIngreso::create([
                    'producto_id' => $producto->id,
                    'usuario_id' => $request->user()->id,
                    'cantidad' => $cantidad,
                ]);
            }

            return Pedido::promoverListos($ids);
        });

        return back()->with('ok', 'Ingresos registrados para ' . count($datos['entradas']) . ' producto(s).' . Pedido::avisoPromovidos($promovidos));
    }
}
