<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\PrecioHistorial;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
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
        return view('productos.show', [
            'producto' => $producto,
            // Datos que se llenaron al registrar el pedido del producto personalizado.
            'itemOrigen' => $producto->es_personalizado
                ? PedidoItem::where('producto_id', $producto->id)
                    ->whereHas('pedido', fn ($q) => $q->where('tipo_pedido', 'personalizado'))->latest('id')->first()
                : null,
            'historial' => Gate::allows('catalogo.editar')
                ? $producto->historialPrecios()->with('usuario')->latest('id')->paginate(15)->withQueryString()
                : collect(),
        ]);
    }

    /** Solo Administrador: cambia el precio de venta y deja registrado quién y cuándo. */
    public function cambiarPrecio(Request $request, Producto $producto)
    {
        // Validación manual: un error aquí no debe reabrir la ventana de producto del catálogo.
        $validador = Validator::make($request->all(), ['precio' => ['required', 'numeric', 'min:0.01', 'max:99999999']], [
            'precio.required' => 'Escribe el precio nuevo.',
            'precio.numeric' => 'El precio debe ser un número.',
            'precio.min' => 'El precio debe ser mayor a cero.',
            'precio.max' => 'El precio es demasiado grande.',
        ]);
        if ($validador->fails()) {
            return back()->with('error', $validador->errors()->first('precio'));
        }
        $nuevo = round((float) $request->input('precio'), 2);

        $cambio = DB::transaction(function () use ($producto, $nuevo, $request) {
            // Con bloqueo: el precio "anterior" que se registra debe ser el real, no el de la pantalla.
            $bloqueado = Producto::lockForUpdate()->findOrFail($producto->id);
            if (!PrecioHistorial::registrar($bloqueado->id, $bloqueado->precio, $nuevo, $request->user()->id)) {
                return false;
            }
            $bloqueado->update(['precio' => $nuevo]);

            return true;
        });

        return $cambio
            ? back()->with('ok', "Precio de {$producto->nombre} actualizado a " . dinero($nuevo) . '.')
            : back()->with('error', "{$producto->nombre} ya tiene ese precio: no se registró ningún cambio.");
    }

    private function vista(Request $request, ?Producto $editando)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $categoria = (string) $request->query('categoria', '');
        $color = trim((string) $request->query('color', ''));
        $tipo = $request->query('tipo') === 'regular' ? 'catalogo' : $request->query('tipo'); // "regular" era el nombre anterior
        // Filtro: Todos, definido o personalizado. Cualquier otro valor (p. ej. un enlace antiguo con "generico") muestra todos.
        $tipo = is_string($tipo) && array_key_exists($tipo, Producto::tiposElegibles()) ? $tipo : '';
        $orden = $request->query('orden') === 'desc' ? 'desc' : 'asc';

        return view('productos.index', [
            'productos' => Producto::activos()->filtrar($buscar, $categoria, $color, $orden)
                ->with('ultimoCambioPrecio.usuario')
                ->when($tipo === 'personalizado', fn ($query) => $query->personalizados())
                ->when($tipo === 'catalogo', fn ($query) => $query->deCatalogo())
                ->paginate(15)->withQueryString(),
            // Pedidos personalizados vigentes: desde ellos el administrador publica el producto. Los ya entregados,
            // mientras les quede algún producto sin publicar.
            'pedidosPersonalizados' => $editando || $request->ajax() || Gate::denies('catalogo.registrar') ? collect()
                : Pedido::where('tipo_pedido', 'personalizado')->where('estado', '!=', 'Cancelado')
                    ->where(fn ($q) => $q->abiertos()->orWhereHas('items.producto', fn ($p) => $p->where('activo', false)))
                    ->with(['cliente', 'productoBase', 'items.producto'])->latest('id')->get(),
            'tipos' => Producto::tiposElegibles(),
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
            'tipo' => ['nullable', Rule::in(array_keys(Producto::tiposElegibles()))],
            'pedido_origen_id' => [
                'nullable', 'integer', 'prohibited_unless:tipo,personalizado',
                Rule::exists('pedidos', 'id')->where('tipo_pedido', 'personalizado')->where(fn ($q) => $q->where('estado', '!=', 'Cancelado')),
            ],
        ], [
            'pedido_origen_id.exists' => 'El pedido personalizado elegido fue cancelado o rechazado. Actualiza la página.',
            'pedido_origen_id.prohibited_unless' => 'Solo un producto personalizado puede crearse desde un pedido.',
        ]);

        if ($request->filled('pedido_origen_id')) {
            return $this->completarDesdePedido($request);
        }

        $precio = $this->validarPrecio($request, true);
        $sinStock = $request->input('tipo') === 'personalizado';
        $datos = $this->validar($request, null, $sinStock);
        if ($sinStock) {
            $datos += ['stock' => 0, 'stock_minimo' => 0];
        }
        $datos += Producto::banderasDeTipo($request->input('tipo', 'catalogo'));
        $datos['codigo'] = Producto::siguienteCodigo($datos['categoria'], $datos['color']);
        $datos['imagen'] = $this->guardarImagen($request);
        DB::transaction(function () use ($datos, $precio, $request) {
            $producto = Producto::create($datos + ['precio' => $precio]);
            PrecioHistorial::registrar($producto->id, 0, $precio, $request->user()->id); // quién fijó el precio inicial
        });

        return redirect()->route('productos.index')->with('ok', 'Producto agregado correctamente.');
    }

    /**
     * Producto personalizado a partir de un pedido: el pedido ya tiene su producto (se creó al registrarlo, con stock 0),
     * así que se completa ese mismo producto en vez de duplicarlo. Nombre, categoría y color son los que registró el vendedor.
     */
    private function completarDesdePedido(Request $request)
    {
        $pedido = Pedido::with('items')->findOrFail($request->integer('pedido_origen_id'));
        // Un pedido puede traer varios productos: se completa el elegido en la lista.
        $item = $pedido->items->firstWhere('id', $request->integer('pedido_item_origen_id')) ?? $pedido->items->first();
        $producto = Producto::find($item?->producto_id);
        if (!$producto) {
            return back()->withInput()->with('error', "El pedido Nº {$pedido->id} no tiene un producto asociado.");
        }

        $request->merge($producto->only(['nombre', 'categoria', 'color']));
        $request->request->remove('otro_color');
        $precio = $this->validarPrecio($request);
        $datos = $this->validar($request, $producto->color, true);
        $datos['activo'] = true; // completarlo lo publica en el catálogo
        $anterior = $producto->imagen;
        if ($imagen = $this->guardarImagen($request)) {
            $datos['imagen'] = $imagen;
        }
        $promovidos = DB::transaction(function () use ($producto, $datos, $precio, $request) {
            $producto->update($this->conPrecio($producto, $datos, $precio, $request->user()->id));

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
                    return back()->withInput()->with('error', "No se puede cambiar el nombre, la categoría ni el color de {$producto->codigo}: ya tiene ventas o pedidos. Sí puedes cambiar el precio, el stock mínimo y la imagen.");
                }
            }
            $request->merge($fijos);
            $request->request->remove('otro_color');
        }
        $request->validate(['tipo' => ['nullable', Rule::in(array_keys(Producto::tiposElegibles($producto)))]]);
        $precio = $this->validarPrecio($request); // vacío o ausente: se conserva
        // El stock de un producto existente solo se cambia desde Inventario (ingresos y ajustes, con su registro).
        $datos = $this->validar($request, $producto->color, $request->input('tipo', $producto->tipo_clave) === 'personalizado', true);
        // Sin "tipo" en la petición se conserva el tipo actual.
        $datos += Producto::banderasDeTipo($request->input('tipo', $producto->tipo_clave));
        $anterior = $producto->imagen;
        if ($imagen = $this->guardarImagen($request)) {
            $datos['imagen'] = $imagen;
        }
        DB::transaction(function () use ($producto, $datos, $precio, $request) {
            $producto->update($this->conPrecio($producto, $datos, $precio, $request->user()->id));
        });

        // La imagen reemplazada ya no la usa nadie: se borra para no acumular archivos.
        if ($imagen && $anterior) {
            Storage::disk('public')->delete('productos/' . $anterior);
        }

        return redirect()->route('productos.index')->with('ok', 'Producto actualizado.');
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

    /** Precio enviado en el formulario (null si vino vacío y no es obligatorio). Ningún producto puede tener precio cero. */
    private function validarPrecio(Request $request, bool $obligatorio = false): ?float
    {
        $request->validate(['precio' => [$obligatorio ? 'required' : 'nullable', 'numeric', 'min:0.01', 'max:99999999']], [
            'precio.required' => 'Escribe el precio del producto.',
            'precio.numeric' => 'El precio debe ser un número.',
            'precio.min' => 'El precio debe ser mayor a cero.',
            'precio.max' => 'El precio es demasiado grande.',
        ]);

        return $request->filled('precio') ? round((float) $request->input('precio'), 2) : null;
    }

    /** Agrega el precio a los datos a guardar solo si cambia, y deja constancia de quién lo cambió. Va dentro de una transacción. */
    private function conPrecio(Producto $producto, array $datos, ?float $precio, int $usuarioId): array
    {
        if ($precio !== null) {
            // Con bloqueo: el precio "anterior" que se registra debe ser el real.
            $anterior = (float) Producto::whereKey($producto->id)->lockForUpdate()->value('precio');
            if (PrecioHistorial::registrar($producto->id, $anterior, $precio, $usuarioId)) {
                $datos['precio'] = $precio;
            }
        }

        return $datos;
    }

    private function validar(Request $request, ?string $colorActual = null, bool $sinStock = false, bool $editando = false): array
    {
        $coloresPermitidos = Producto::COLORES;
        if ($colorActual !== null && !in_array($colorActual, $coloresPermitidos, true)) {
            $coloresPermitidos[] = $colorActual;
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:150'],
            'categoria' => ['required', Rule::in(Producto::CATEGORIAS)],
            'color' => ['required', Rule::in($coloresPermitidos)],
            // "Otro" exige escribir el color; solo un producto antiguo que ya quedó como "Otro" puede seguir así.
            'otro_color' => ['exclude_unless:color,Otro', $colorActual === 'Otro' ? 'nullable' : 'required', 'string', 'min:2', 'max:40'],
            // Un personalizado no maneja stock, y el de un producto existente solo se cambia desde Inventario: lo que llegue se ignora.
            'stock' => $sinStock || $editando ? ['exclude'] : ['required', 'integer', 'min:0', 'max:100000'],
            'stock_minimo' => $sinStock ? ['exclude'] : ['required', 'integer', 'min:0', 'max:100000'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'nombre.min' => 'El nombre del producto debe tener al menos 2 caracteres.',
            'otro_color.required' => 'Escribe el nombre del color (elegiste "Otro").',
            'otro_color.min' => 'El nombre del color debe tener al menos 2 caracteres.',
            'stock.max' => 'El stock inicial no puede pasar de 100000 unidades.',
            'stock_minimo.max' => 'El stock mínimo no puede pasar de 100000 unidades.',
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
