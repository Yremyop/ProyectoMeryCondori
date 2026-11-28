<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProductoController extends Controller
{
    public function index(Request $request)
    {
        return $this->vista($request, null);
    }

    public function edit(Request $request, Producto $producto)
    {
        return $this->vista($request, $producto);
    }

    public function show(Producto $producto)
    {
        return view('productos.show', ['producto' => $producto]);
    }

    private function vista(Request $request, ?Producto $editando)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $categoria = (string) $request->query('categoria', '');
        $color = trim((string) $request->query('color', ''));
        $tipo = $request->query('tipo') === 'regular' ? 'catalogo' : $request->query('tipo'); // "regular" era el nombre anterior
        $tipo = array_key_exists((string) $tipo, Producto::TIPOS) ? $tipo : '';
        $orden = $request->query('orden') === 'desc' ? 'desc' : 'asc';

        return view('productos.index', [
            'productos' => Producto::activos()->filtrar($buscar, $categoria, $color, $orden)
                ->when($tipo === 'generico', fn ($query) => $query->genericos())
                ->when($tipo === 'personalizado', fn ($query) => $query->personalizados())
                ->when($tipo === 'catalogo', fn ($query) => $query->deCatalogo())
                ->paginate(25)->withQueryString(),
            // Pedidos personalizados abiertos: el administrador completa a partir de ellos el producto personalizado.
            'pedidosPersonalizados' => $editando || $request->ajax() || Gate::denies('catalogo.registrar') ? collect()
                : Pedido::where('tipo_pedido', 'personalizado')->abiertos()
                    ->with(['cliente', 'productoBase', 'items.producto'])->latest('id')->get(),
            'tipos' => Producto::TIPOS,
            'colores' => $request->ajax() ? collect()
                : Producto::activos()->whereRaw("TRIM(COALESCE(color, '')) <> ''")->distinct()->orderBy('color')->pluck('color'),
            'buscar' => $buscar, 'categoriaFiltro' => $categoria, 'colorFiltro' => $color, 'tipoFiltro' => $tipo, 'orden' => $orden,
            'editando' => $editando,
            'bloqueado' => $editando?->tieneMovimientos() ?? false,
            'abrirModal' => !$editando && $request->boolean('nuevo'),
            'hayFiltros' => $buscar !== '' || $categoria !== '' || $color !== '' || $tipo !== '',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'tipo' => ['nullable', Rule::in(array_keys(Producto::TIPOS))],
            'pedido_origen_id' => [
                'nullable', 'integer', 'prohibited_unless:tipo,personalizado',
                Rule::exists('pedidos', 'id')->where('tipo_pedido', 'personalizado')->whereNotIn('estado', Pedido::FINALES),
            ],
        ], [
            'pedido_origen_id.exists' => 'El pedido personalizado elegido ya no está abierto. Actualiza la página.',
            'pedido_origen_id.prohibited_unless' => 'Solo un producto personalizado puede crearse desde un pedido.',
        ]);

        if ($request->filled('pedido_origen_id')) {
            return $this->completarDesdePedido($request);
        }

        $datos = $this->validar($request);
        $datos += Producto::banderasDeTipo($request->input('tipo', 'catalogo'));
        $datos['codigo'] = Producto::siguienteCodigo($datos['categoria'], $datos['color']);
        $datos['imagen'] = $this->guardarImagen($request);
        Producto::create($datos);

        return redirect()->route('productos.index')->with('ok', 'Producto agregado correctamente.');
    }

    /**
     * Producto personalizado a partir de un pedido: el pedido ya tiene su producto (se creó al registrarlo, con stock 0),
     * así que se completa ese mismo producto en vez de duplicarlo. Nombre, categoría y color son los que registró el vendedor.
     */
    private function completarDesdePedido(Request $request)
    {
        $pedido = Pedido::with('items')->findOrFail($request->integer('pedido_origen_id'));
        $producto = Producto::find($pedido->items->first()?->producto_id);
        if (!$producto) {
            return back()->withInput()->with('error', "El pedido Nº {$pedido->id} no tiene un producto asociado.");
        }

        $request->merge($producto->only(['nombre', 'categoria', 'color']));
        $request->request->remove('otro_color');
        $datos = $this->validar($request, $producto->color);
        $datos['activo'] = true; // completarlo lo publica en el catálogo
        $anterior = $producto->imagen;
        if ($imagen = $this->guardarImagen($request)) {
            $datos['imagen'] = $imagen;
        }
        $promovidos = DB::transaction(function () use ($producto, $datos) {
            $producto->update($datos);

            return Pedido::promoverListos([$producto->id]);
        });
        if ($imagen && $anterior) {
            Storage::disk('public')->delete('productos/' . $anterior);
        }

        return redirect()->route('productos.index')
            ->with('ok', "Producto personalizado «{$producto->nombre}» completado desde el pedido Nº {$pedido->id} y publicado en el catálogo." . Pedido::avisoPromovidos($promovidos));
    }

    public function update(Request $request, Producto $producto)
    {
        if ($producto->tieneMovimientos()) {
            $fijos = $producto->only(['nombre', 'categoria', 'color']);
            foreach ($fijos as $campo => $valor) {
                if ($request->filled($campo) && $request->input($campo) !== $valor) {
                    return back()->withInput()->with('error', "No se puede cambiar el nombre, la categoría ni el color de {$producto->codigo}: ya tiene ventas o pedidos. Sí puedes cambiar el stock, el stock mínimo y la imagen.");
                }
            }
            $request->merge($fijos);
            $request->request->remove('otro_color');
        }
        $request->validate(['tipo' => ['nullable', Rule::in(array_keys(Producto::TIPOS))]]);
        $datos = $this->validar($request, $producto->color);
        // Sin "tipo" en la petición se conserva el tipo actual.
        $datos += Producto::banderasDeTipo($request->input('tipo', $producto->tipo_clave));
        $anterior = $producto->imagen;
        if ($imagen = $this->guardarImagen($request)) {
            $datos['imagen'] = $imagen;
        }
        $promovidos = DB::transaction(function () use ($producto, $datos) {
            $subeStock = $datos['stock'] > $producto->stock;
            $producto->update($datos);

            return $subeStock ? Pedido::promoverListos([$producto->id]) : [];
        });

        // La imagen reemplazada ya no la usa nadie: se borra para no acumular archivos.
        if ($imagen && $anterior) {
            Storage::disk('public')->delete('productos/' . $anterior);
        }

        return redirect()->route('productos.index')->with('ok', 'Producto actualizado.' . Pedido::avisoPromovidos($promovidos));
    }

    /** Eliminación lógica: el producto queda inactivo para conservar el historial. */
    public function destroy(Producto $producto)
    {
        // Un pedido abierto con este producto no podría venderse (verificarStock exige producto activo).
        $pedidos = PedidoItem::where('producto_id', $producto->id)
            ->whereHas('pedido', fn ($q) => $q->whereNotIn('estado', Pedido::FINALES))
            ->pluck('pedido_id')->unique();
        if ($pedidos->isNotEmpty()) {
            return redirect()->route('productos.index')->with('error', 'No se puede desactivar ' . $producto->nombre
                . ': está en pedidos abiertos (Nº ' . $pedidos->sort()->implode(', ') . '). Véndelos o cancélalos primero.');
        }

        $producto->update(['activo' => false]);

        return redirect()->route('productos.index')->with('ok', 'Producto desactivado correctamente.');
    }

    private function validar(Request $request, ?string $colorActual = null): array
    {
        $coloresPermitidos = Producto::COLORES;
        if ($colorActual !== null && !in_array($colorActual, $coloresPermitidos, true)) {
            $coloresPermitidos[] = $colorActual;
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'categoria' => ['required', Rule::in(Producto::CATEGORIAS)],
            'color' => ['required', Rule::in($coloresPermitidos)],
            'otro_color' => ['nullable', 'string', 'max:40'],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_minimo' => ['required', 'integer', 'min:0'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $otroColor = trim((string) ($datos['otro_color'] ?? ''));
        if ($datos['color'] === 'Otro' && $otroColor !== '') {
            $datos['color'] = $otroColor;
        }
        unset($datos['otro_color']);

        return $datos;
    }

    /** Guarda la imagen con nombre único en storage/app/public/productos. */
    private function guardarImagen(Request $request): ?string
    {
        if (!$request->hasFile('imagen')) {
            return null;
        }
        $archivo = $request->file('imagen');
        $nombre = $archivo->hashName();
        $archivo->storeAs('productos', $nombre, 'public');

        return $nombre;
    }
}
