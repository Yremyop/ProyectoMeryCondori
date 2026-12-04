<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\InventarioIngreso;
use App\Models\LogSeguridad;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PedidoController extends Controller
{
    private const CARRITO = 'carrito_pedido';

    public function index(Request $request)
    {
        $carrito = $request->session()->get(self::CARRITO, []);
        $totalCarrito = collect($carrito)->sum(fn ($l) => $l['cantidad'] * $l['precio']);
        $registro = $request->query('registrar');
        if (!in_array($registro, ['definido', 'personalizado'], true) || Gate::denies('pedidos.registrar')) {
            $registro = null;
        }

        if ($registro && $request->filled('rehacer')) {
            $rechazado = Pedido::with('items')->find($request->integer('rehacer'));
            if (!$rechazado?->se_puede_rehacer || $rechazado->tipo_pedido !== $registro) {
                return redirect()->route('pedidos.index')->with('error', 'Ese pedido no se puede volver a hacer: no está rechazado o ya se hizo de nuevo.');
            }
            // Salvo que se vuelva de un envío con errores, el formulario se abre con los datos del rechazado (los lee old()).
            if (!$request->session()->hasOldInput()) {
                $request->session()->now('_old_input', $registro === 'personalizado' ? $this->formularioDesde($rechazado) : [
                    'pedido_origen_id' => $rechazado->id, 'cliente_id' => $rechazado->cliente_id, 'adelanto' => $rechazado->adelanto,
                    'forma_pago_adelanto' => $rechazado->forma_pago_adelanto,
                    'fecha_entrega' => $rechazado->fecha_entrega?->gte(today()) ? $rechazado->fecha_entrega->toDateString() : '',
                    'priorizado' => $rechazado->priorizado,
                ]);
            }
        }

        $nuevo = (int) $request->session()->get('pedido_nuevo', 0);
        $reservado = Producto::reservadoPorProducto();
        // Por cada producto del carrito: stock, lo que otros pedidos ya tienen en reserva y si este pedido alcanzaría.
        $detalleReserva = collect($carrito)->groupBy('producto_id')->map(function ($lineas, $productoId) use ($reservado) {
            $producto = Producto::find($productoId);
            if (!$producto) {
                return null;
            }
            $pedido = (int) $lineas->sum('cantidad');
            $enReserva = (int) ($reservado[$productoId] ?? 0);
            $disponible = max(0, $producto->stock - $enReserva);

            return [
                'producto' => $producto, 'pedido' => $pedido, 'stock' => $producto->stock,
                'reservado' => $enReserva, 'disponible' => $disponible, 'falta' => max(0, $pedido - $disponible),
                'detalle' => $enReserva > 0 ? $producto->detalleReservas() : [],
            ];
        })->filter();

        return view('pedidos.index', [
            'registro' => $registro,
            'reservado' => $reservado,
            'detalleReserva' => $detalleReserva,
            // Por fecha de entrega: la más próxima arriba; los cerrados (entregados/cancelados) al final.
            // Un rechazado que aún no se volvió a hacer sigue arriba: le falta una acción del vendedor.
            'nuevo' => $nuevo,
            'pedidos' => Pedido::with(['cliente', 'productoBase', 'items.producto', 'reemplazo', 'aprobador', 'entregador'])
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$nuevo])
                ->orderByRaw("CASE WHEN estado = 'Entregado' OR (estado = 'Cancelado' AND (COALESCE(aprobacion, '') <> 'rechazado'"
                    . ' OR id IN (SELECT pedido_origen_id FROM pedidos WHERE pedido_origen_id IS NOT NULL))) THEN 1 ELSE 0 END')
                ->orderBy('fecha_entrega')
                ->orderByDesc('priorizado')
                ->orderByDesc('id')->paginate(15),
            'clientes' => Cliente::orderBy('nombre')->get(),
            'productos' => Producto::activos()->conStock()->orderBy('nombre')->get(),
            'productosGenericos' => Producto::activos()->genericos()->orderBy('nombre')->get(),
            'colores' => Producto::COLORES,
            'tiposPedido' => Pedido::TIPOS,
            'carrito' => $carrito,
            'totalCarrito' => $totalCarrito,
            'minimoAdelanto' => Pedido::adelantoMinimo(round($totalCarrito, 2)),
            'minimoPersonalizado' => Pedido::adelantoMinimo(5),
        ]);
    }

    public function agregar(Request $request)
    {
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', 'exists:productos,id'],
            'cantidad' => ['required', 'integer', 'min:1'],
        ]);

        $producto = Producto::activos()->conStock()->find($datos['producto_id']);
        if (!$producto) {
            return back()->with('error', 'Producto no válido.');
        }

        // El pedido no reserva stock: se descuenta al convertirlo en venta.
        $carrito = $request->session()->get(self::CARRITO, []);
        $carrito[] = $this->lineaCarrito($producto, (int) $datos['cantidad']);
        $request->session()->put(self::CARRITO, $carrito);

        return back()->with('ok', 'Producto agregado al pedido.');
    }

    private function lineaCarrito(Producto $producto, int $cantidad): array
    {
        return [
            'producto_id' => $producto->id,
            'codigo' => (string) $producto->codigo,
            'nombre' => $producto->nombre,
            'cantidad' => $cantidad,
            'precio' => (float) $producto->precio,
        ];
    }

    /** Vendedor: llena el carrito con los productos de un pedido definido rechazado, para corregirlo y enviarlo de nuevo. */
    public function rehacer(Request $request, Pedido $pedido)
    {
        if ($pedido->tipo_pedido !== 'definido' || !$pedido->se_puede_rehacer) {
            return redirect()->route('pedidos.index')->with('error', 'Ese pedido no se puede volver a hacer: no está rechazado o ya se hizo de nuevo.');
        }
        $carrito = [];
        $faltan = [];
        foreach ($pedido->items as $item) {
            $producto = Producto::activos()->conStock()->find($item->producto_id);
            if ($producto) {
                $carrito[] = $this->lineaCarrito($producto, $item->cantidad); // con el precio vigente
            } else {
                $faltan[] = $item->producto_nombre;
            }
        }
        $request->session()->put(self::CARRITO, $carrito);
        $destino = redirect()->route('pedidos.index', ['registrar' => 'definido', 'rehacer' => $pedido->id]);

        return $faltan ? $destino->with('error', 'Ya no está disponible y no se copió: ' . implode(', ', $faltan) . '.') : $destino;
    }

    public function actualizarCarrito(Request $request, int $indice)
    {
        $datos = $request->validate([
            'cantidad' => ['required', 'integer', 'min:0'],
        ]);

        $carrito = $request->session()->get(self::CARRITO, []);
        if (!isset($carrito[$indice])) {
            return back()->with('error', 'La línea del carrito ya no existe.');
        }

        $cantidad = (int) $datos['cantidad'];
        if ($cantidad <= 0) {
            unset($carrito[$indice]);
            $request->session()->put(self::CARRITO, array_values($carrito));
            return back()->with('ok', 'Producto quitado del carrito.');
        }

        $producto = Producto::activos()->find($carrito[$indice]['producto_id']);
        if (!$producto) {
            unset($carrito[$indice]);
            $request->session()->put(self::CARRITO, array_values($carrito));
            return back()->with('error', 'Producto no válido.');
        }

        $carrito[$indice]['cantidad'] = $cantidad;
        $request->session()->put(self::CARRITO, array_values($carrito));

        return back()->with('ok', 'Cantidad actualizada.');
    }

    public function quitar(Request $request, int $indice)
    {
        $carrito = $request->session()->get(self::CARRITO, []);
        unset($carrito[$indice]);
        $request->session()->put(self::CARRITO, array_values($carrito));

        return back();
    }

    public function store(Request $request)
    {
        $this->normalizarDatosCliente($request);
        $datos = $request->validate([
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'cliente_nombre' => ['nullable', 'required_without:cliente_id', 'string', 'max:150'],
            'cliente_documento' => ['nullable', 'required_without:cliente_id', 'string', 'max:50'],
            'cliente_telefono' => ['nullable', 'regex:/^[67]\d{7}$/'],
            'cliente_email' => ['nullable', 'email', 'max:150'],
            'fecha_pedido' => ['nullable', 'date'],
            'fecha_entrega' => ['required', 'date', Rule::when($request->filled('fecha_pedido'), 'after_or_equal:fecha_pedido')],
            'estado' => ['required', Rule::in(['Pendiente', 'Listo'])], // "En proceso" lo decide el Administrador
            'adelanto' => ['nullable', 'numeric', 'min:0'],
            'forma_pago_adelanto' => ['nullable', Rule::in(Venta::FORMAS_PAGO)],
            'priorizado' => ['sometimes', 'boolean'],
            'pedido_origen_id' => ['nullable', 'integer'], // pedido rechazado que se vuelve a hacer
        ], [
            'cliente_id.exists' => 'El cliente seleccionado ya no existe.',
            'cliente_nombre.required_without' => 'Ingresa el nombre completo del cliente.',
            'cliente_documento.required_without' => 'Ingresa el CI/NIT del cliente.',
            'cliente_telefono.regex' => 'El celular debe tener 8 dígitos, de 60000000 a 79999999 (empieza con 6 o 7).',
            'fecha_entrega.required' => 'Indica la fecha de entrega.',
            'fecha_entrega.after_or_equal' => 'La fecha de entrega no puede ser anterior a la fecha del pedido.',
        ]);

        $carrito = $request->session()->get(self::CARRITO, []);
        if ($carrito === []) {
            return back()->withInput()->with('error', 'Agrega al menos un producto al pedido.');
        }

        // El carrito vive en sesión: un producto pudo desactivarse desde que se agregó.
        $inactivos = Producto::whereIn('id', collect($carrito)->pluck('producto_id'))->where('activo', false)->pluck('nombre');
        if ($inactivos->isNotEmpty()) {
            return back()->withInput()->with('error', 'Ya no está disponible: ' . $inactivos->implode(', ') . '. Quítalo del carrito para continuar.');
        }

        // Redondeado a centavos: sin esto, 0.7 + 0.1 da 0.7999… y un adelanto de 0.80 se rechazaría.
        $total = round(collect($carrito)->sum(fn ($l) => $l['cantidad'] * $l['precio']), 2);
        $adelanto = round((float) ($datos['adelanto'] ?? 0), 2);
        if ($adelanto > $total) {
            return back()->withInput()->with('error', 'El adelanto no puede ser mayor al total del pedido.');
        }
        $minimo = Pedido::adelantoMinimo($total);
        if ($adelanto < $minimo) {
            return back()->withInput()->with('error', 'El adelanto debe ser al menos el 50 % del total: Bs ' . number_format($minimo, 2) . '.');
        }
        $requerido = collect($carrito)->groupBy('producto_id')
            ->map(fn ($l) => $l->sum('cantidad'))->all();
        $resumen = collect($carrito)->map(fn ($l) => $l['cantidad'] . 'x ' . $l['nombre'])->implode(', ');
        $priorizado = $request->boolean('priorizado');

        $resultado = DB::transaction(function () use ($datos, $carrito, $total, $adelanto, $resumen, $priorizado, $requerido) {
            $origenId = $datos['pedido_origen_id'] ?? null;
            if ($origenId) {
                $origen = Pedido::lockForUpdate()->find($origenId);
                if ($origen?->tipo_pedido !== 'definido' || !$origen->se_puede_rehacer) {
                    return ['error' => 'Ese pedido rechazado ya se volvió a hacer o no existe.', 'estado' => null];
                }
            }
            $faltante = $this->faltanteParaListo($requerido, null, true);
            if ($datos['estado'] === 'Listo' && $faltante) {
                return ['error' => $faltante, 'estado' => null];
            }

            $estado = $datos['estado'];
            if ($estado === 'Pendiente' && $faltante === null) {
                $estado = 'Listo';
            }

            $cliente = Cliente::resolverDesdeFormulario($datos);
            $pedido = new Pedido([
                'cliente_id' => $cliente->id,
                'diseno' => Str::limit($resumen, 200, '…'),
                'tamano' => '',
                'colores' => '',
                'fecha_entrega' => $datos['fecha_entrega'],
                'adelanto' => $adelanto,
                'forma_pago_adelanto' => $datos['forma_pago_adelanto'] ?? 'Efectivo',
                'total_pedido' => $total,
                'estado' => $estado,
                'listo_at' => $estado === 'Listo' ? now() : null,
                'tipo_pedido' => 'definido',
                'priorizado' => $priorizado,
                'pedido_origen_id' => $origenId,
            ]);
            if (!empty($datos['fecha_pedido'])) {
                $pedido->created_at = Carbon::parse($datos['fecha_pedido'])->startOfDay();
            }
            $pedido->save();

            foreach ($carrito as $l) {
                $pedido->items()->create([
                    'producto_id' => $l['producto_id'],
                    'producto_codigo' => $l['codigo'],
                    'producto_nombre' => $l['nombre'],
                    'cantidad' => $l['cantidad'],
                    'precio_unitario' => $l['precio'],
                    'subtotal' => round($l['cantidad'] * $l['precio'], 2),
                ]);
            }

            return ['error' => null, 'estado' => $estado, 'id' => $pedido->id];
        });

        if ($resultado['error']) {
            return back()->withInput()->with('error', $resultado['error']);
        }

        $request->session()->forget(self::CARRITO);

        $mensaje = $resultado['estado'] === 'Listo'
            ? 'Pedido registrado y marcado como Listo porque hay stock disponible.'
            : 'Pedido registrado correctamente. Quedó pendiente por falta de stock: pasará solo a Listo cuando el inventario alcance.';

        return redirect()->to(route('pedidos.index') . '#pedidos-registrados')
            ->with('ok', $mensaje)->with('pedido_nuevo', $resultado['id']);
    }

    public function storePersonalizado(Request $request)
    {
        $this->normalizarDatosCliente($request);
        $datos = $request->validate([
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'cliente_nombre' => ['nullable', 'required_without:cliente_id', 'string', 'max:150'],
            'cliente_documento' => ['nullable', 'required_without:cliente_id', 'string', 'max:50'],
            'cliente_telefono' => ['nullable', 'regex:/^[67]\d{7}$/'],
            'cliente_email' => ['nullable', 'email', 'max:150'],
            // El campo está oculto en el formulario: vacío equivale a "Ninguna".
            'producto_base_id' => [
                'nullable',
                Rule::when(
                    $request->input('producto_base_id') === 'ninguna',
                    Rule::in(['ninguna']),
                    ['integer', Rule::exists('productos', 'id')->where(fn ($query) => $query->where('activo', true)->where('es_generico', true))]
                ),
            ],
            'fecha_pedido' => ['nullable', 'date'],
            'fecha_entrega' => ['required', 'date', Rule::when($request->filled('fecha_pedido'), 'after_or_equal:fecha_pedido')],
            'estado' => ['required', Rule::in(['Pendiente', 'Listo'])], // "En proceso" lo decide el Administrador
            'adelanto' => ['nullable', 'numeric', 'min:0'],
            'forma_pago_adelanto' => ['nullable', Rule::in(Venta::FORMAS_PAGO)],
            'productos' => ['required', 'array', 'min:1', 'max:' . Pedido::MAXIMO_PRODUCTOS],
            'productos.*' => ['array'],
            'productos.*.nombre' => ['required', 'string', 'max:150'],
            'productos.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'productos.*.color' => ['nullable', Rule::in(Producto::COLORES)],
            'productos.*.color_otro' => ['exclude_unless:productos.*.color,Otro', 'required', 'regex:' . Producto::HEX],
            'productos.*.color_fondo' => ['nullable', Rule::in(Producto::COLORES)],
            'productos.*.color_fondo_otro' => ['exclude_unless:productos.*.color_fondo,Otro', 'required', 'regex:' . Producto::HEX],
            'productos.*.color_borde' => ['required', Rule::in(Producto::COLORES)],
            'productos.*.color_borde_otro' => ['exclude_unless:productos.*.color_borde,Otro', 'required', 'regex:' . Producto::HEX],
            'productos.*.descripcion' => ['required', 'string', 'max:200'],
            'productos.*.tamano' => ['required', Rule::in(array_keys(Pedido::PRECIOS_TAMANOS))],
            'productos.*.imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'pedido_origen_id' => ['nullable', 'integer'], // pedido rechazado que se vuelve a hacer
            'productos.*.origen_item' => ['nullable', 'integer'],
            'productos.*.catalogo' => ['nullable', 'boolean'], // casilla "Guardar también en el Catálogo"
        ], [
            'cliente_id.exists' => 'El cliente seleccionado ya no existe.',
            'cliente_nombre.required_without' => 'Ingresa el nombre completo del cliente.',
            'cliente_documento.required_without' => 'Ingresa el CI/NIT del cliente.',
            'cliente_telefono.regex' => 'El celular debe tener 8 dígitos, de 60000000 a 79999999 (empieza con 6 o 7).',
            'producto_base_id.required' => 'Selecciona un producto genérico como base.',
            'producto_base_id.exists' => 'El producto base seleccionado ya no está activo o no es genérico.',
            'fecha_entrega.required' => 'Indica la fecha de entrega.',
            'fecha_entrega.after_or_equal' => 'La fecha de entrega no puede ser anterior a la fecha del pedido.',
            'productos.required' => 'Agrega al menos un producto al pedido.',
            'productos.max' => 'Un pedido admite como máximo ' . Pedido::MAXIMO_PRODUCTOS . ' productos.',
            'productos.*.nombre.required' => 'Producto :position: ingresa el nombre.',
            'productos.*.cantidad.required' => 'Producto :position: indica la cantidad.',
            'productos.*.color_borde.required' => 'Producto :position: elige el color de borde.',
            'productos.*.color.in' => 'Producto :position: elige un color principal de la lista.',
            'productos.*.color_fondo.in' => 'Producto :position: elige un color de fondo de la lista.',
            'productos.*.color_borde.in' => 'Producto :position: elige un color de borde de la lista.',
            'productos.*.color_otro.required' => 'Producto :position: elige el color principal en la paleta.',
            'productos.*.color_fondo_otro.required' => 'Producto :position: elige el color de fondo en la paleta.',
            'productos.*.color_borde_otro.required' => 'Producto :position: elige el color de borde en la paleta.',
            'productos.*.color_otro.regex' => 'Producto :position: el color principal debe ser un código como #FB8C00.',
            'productos.*.color_fondo_otro.regex' => 'Producto :position: el color de fondo debe ser un código como #FB8C00.',
            'productos.*.color_borde_otro.regex' => 'Producto :position: el color de borde debe ser un código como #FB8C00.',
            'productos.*.descripcion.required' => 'Producto :position: escribe la descripción.',
            'productos.*.tamano.required' => 'Producto :position: elige un tamaño.',
            'productos.*.tamano.in' => 'Producto :position: elige un tamaño de la lista.',
            'productos.*.imagen.image' => 'Producto :position: la imagen debe ser JPG, PNG o WebP.',
            'productos.*.imagen.max' => 'Producto :position: la imagen no puede pasar de 2 MB.',
        ]);

        $datos['producto_base_id'] = ($datos['producto_base_id'] ?? null) === 'ninguna'
            ? null
            : ($datos['producto_base_id'] ?? null);

        if ($datos['estado'] === 'Listo') {
            return back()->withInput()->with('error', 'Un pedido personalizado queda Listo cuando el administrador lo entrega.');
        }

        $origen = null;
        if (!empty($datos['pedido_origen_id'])) {
            $origen = Pedido::with('items.producto')->find($datos['pedido_origen_id']);
            if ($origen?->tipo_pedido !== 'personalizado' || !$origen->se_puede_rehacer) {
                return redirect()->route('pedidos.index')->with('error', 'Ese pedido rechazado ya se volvió a hacer o no existe.');
            }
        }

        $lineas = [];
        foreach ($datos['productos'] as $clave => $p) {
            $color = fn (string $campo) => ($p[$campo] ?? null) === 'Otro' ? strtoupper($p[$campo . '_otro']) : ($p[$campo] ?? null);
            $precio = (float) Pedido::PRECIOS_TAMANOS[$p['tamano']];
            $lineas[] = [
                'nombre' => $p['nombre'], 'cantidad' => (int) $p['cantidad'], 'precio' => $precio,
                'subtotal' => round($p['cantidad'] * $precio, 2), 'tamano' => $p['tamano'], 'diseno' => $p['descripcion'],
                'color' => $color('color'), 'color_fondo' => $color('color_fondo'), 'color_borde' => $color('color_borde'),
                'imagen' => $request->file("productos.$clave.imagen"),
                'publicar' => !empty($p['catalogo']),
                // Al rehacer: la imagen que ya tenía ese producto, si no se elige otra.
                'imagen_previa' => $origen?->items->firstWhere('id', (int) ($p['origen_item'] ?? 0))?->producto?->imagen,
            ];
        }

        $total = round(array_sum(array_column($lineas, 'subtotal')), 2);
        if ($total > 99999999.99) {
            return back()->withInput()->withErrors(['productos' => 'El total del pedido supera el máximo permitido.']);
        }

        $adelanto = round((float) ($datos['adelanto'] ?? 0), 2);
        if ($adelanto > $total) {
            return back()->withInput()->with('error', 'El adelanto no puede ser mayor al total del pedido.');
        }
        $minimo = Pedido::adelantoMinimo($total);
        if ($adelanto < $minimo) {
            return back()->withInput()->with('error', 'El adelanto debe ser al menos el 50 % del total: Bs ' . number_format($minimo, 2) . '.');
        }

        $registrado = DB::transaction(function () use ($datos, $lineas, $total, $adelanto, $origen) {
            // Con bloqueo: dos envíos a la vez no deben crear dos reemplazos del mismo rechazado.
            if ($origen && !Pedido::lockForUpdate()->findOrFail($origen->id)->se_puede_rehacer) {
                return false;
            }
            if ($datos['producto_base_id'] !== null) {
                Producto::activos()->genericos()->whereKey($datos['producto_base_id'])
                    ->lockForUpdate()->firstOrFail();
            }
            $cliente = Cliente::resolverDesdeFormulario($datos);
            // El diseño de cada producto vive en su línea; el pedido guarda un resumen (y los datos sueltos si hay uno solo).
            $unica = count($lineas) === 1 ? $lineas[0] : null;

            $pedido = new Pedido([
                'cliente_id' => $cliente->id,
                'producto_base_id' => $datos['producto_base_id'],
                'diseno' => mb_strimwidth(implode(' · ', array_column($lineas, 'diseno')), 0, 200, '…'),
                'tamano' => $unica['tamano'] ?? null,
                'colores' => $unica['color'] ?? null,
                'color_fondo' => $unica['color_fondo'] ?? null,
                'fecha_entrega' => $datos['fecha_entrega'],
                'adelanto' => $adelanto,
                'forma_pago_adelanto' => $datos['forma_pago_adelanto'] ?? 'Efectivo',
                'total_pedido' => $total,
                'estado' => $datos['estado'],
                'tipo_pedido' => 'personalizado',
                'priorizado' => false,
                'aprobacion' => 'pendiente',
                'pedido_origen_id' => $origen?->id,
            ]);
            if (!empty($datos['fecha_pedido'])) {
                $pedido->created_at = Carbon::parse($datos['fecha_pedido'])->startOfDay();
            }
            $pedido->save();

            foreach ($lineas as $linea) {
                $producto = $this->productoPersonalizado($linea);
                $pedido->items()->create([
                    'producto_id' => $producto->id,
                    'producto_codigo' => (string) $producto->codigo,
                    'producto_nombre' => $producto->nombre,
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio'],
                    'subtotal' => $linea['subtotal'],
                    'color' => $linea['color'],
                    'color_fondo' => $linea['color_fondo'],
                    'color_borde' => $linea['color_borde'],
                    'tamano' => $linea['tamano'],
                    'diseno' => $linea['diseno'],
                ]);
            }

            return $pedido->id;
        });

        if (!$registrado) {
            return redirect()->route('pedidos.index')->with('error', 'Ese pedido rechazado ya se volvió a hacer.');
        }

        return redirect()->to(route('pedidos.index') . '#pedidos-registrados')
            ->with('ok', 'Pedido personalizado registrado. Queda Pendiente hasta que el administrador lo apruebe; podrás facturarlo cuando lo entregue (Listo).')
            ->with('pedido_nuevo', $registrado);
    }

    /** Un pedido rechazado escrito como los campos del formulario, para corregirlo y enviarlo como pedido nuevo. */
    private function formularioDesde(Pedido $pedido): array
    {
        $productos = $pedido->items->map(function (PedidoItem $item) {
            $tamano = (string) $item->tamano;
            $fila = ['origen_item' => $item->id, 'nombre' => $item->producto_nombre, 'cantidad' => $item->cantidad,
                'descripcion' => $item->diseno,
                'tamano' => array_key_exists($tamano, Pedido::PRECIOS_TAMANOS) ? $tamano : ''];
            $listas = ['color' => Producto::COLORES, 'color_fondo' => Producto::COLORES, 'color_borde' => Producto::COLORES];
            foreach ($listas as $campo => $opciones) {
                $valor = (string) $item->$campo;
                $enLista = $valor === '' || in_array($valor, $opciones, true);
                $fila[$campo] = $enLista ? $valor : 'Otro';
                // Un color antes escrito a mano ("Turquesa") hay que elegirlo ahora en la paleta.
                $fila[$campo . '_otro'] = !$enLista && Producto::esHex($valor) ? $valor : '';
                $fila[$campo . '_antes'] = $enLista || Producto::esHex($valor) ? '' : $valor;
            }

            return $fila;
        });
        $baseVigente = Producto::activos()->genericos()->whereKey($pedido->producto_base_id)->exists();

        return [
            'pedido_origen_id' => $pedido->id,
            'cliente_id' => $pedido->cliente_id,
            'producto_base_id' => $baseVigente ? $pedido->producto_base_id : 'ninguna',
            'fecha_entrega' => $pedido->fecha_entrega?->gte(today()) ? $pedido->fecha_entrega->toDateString() : '',
            'adelanto' => $pedido->adelanto,
            'forma_pago_adelanto' => $pedido->forma_pago_adelanto,
            'productos' => $productos->values()->all(),
        ];
    }

    /**
     * Ficha del producto de una línea (la necesita la factura), o la idéntica que ya exista (mismo nombre, color principal
     * y precio). Solo aparece en el Catálogo (activo) si se marcó la casilla; si no, el Administrador puede publicarla luego.
     */
    private function productoPersonalizado(array $linea): Producto
    {
        $color = $linea['color'] ?? 'Otro';
        $guardar = function () use ($linea): ?string {
            if ($archivo = $linea['imagen']) {
                $nombre = $archivo->hashName();
                $archivo->storeAs('productos', $nombre, 'public');

                return $nombre;
            }
            $previa = $linea['imagen_previa'];
            if (!$previa || !Storage::disk('public')->exists('productos/' . $previa)) {
                return null;
            }
            // Copia propia: al cambiar la imagen de un producto se borra el archivo anterior.
            $nombre = Str::random(40) . '.' . pathinfo($previa, PATHINFO_EXTENSION);
            Storage::disk('public')->copy('productos/' . $previa, 'productos/' . $nombre);

            return $nombre;
        };

        $producto = Producto::buscarPersonalizadoIdentico($linea['nombre'], $color, $linea['precio']);
        if ($producto) {
            $cambios = $linea['publicar'] && !$producto->activo ? ['activo' => true] : [];
            // Si ningún pedido vigente usa la ficha (rechazado o cancelado), se admite la imagen corregida.
            $sinUso = !$producto->activo && !PedidoItem::where('producto_id', $producto->id)
                ->whereHas('pedido', fn ($q) => $q->where('estado', '!=', 'Cancelado'))->exists();
            if ((!$producto->imagen || ($sinUso && $linea['imagen'])) && ($imagen = $guardar())) {
                $cambios['imagen'] = $imagen;
            }
            if ($cambios) {
                $producto->update($cambios);
            }

            return $producto;
        }

        return Producto::create([
            'codigo' => Producto::siguienteCodigo(Producto::CATEGORIA_PERSONALIZADA, $color),
            'nombre' => $linea['nombre'],
            'categoria' => Producto::CATEGORIA_PERSONALIZADA,
            'color' => $color,
            'precio' => $linea['precio'],
            'stock' => 0,
            'stock_minimo' => 0,
            'imagen' => $guardar(),
            'activo' => $linea['publicar'],
            'es_generico' => false,
            'es_personalizado' => true,
        ]);
    }

    private function normalizarDatosCliente(Request $request): void
    {
        $nombre = $request->input('cliente_nombre');
        $documento = $request->input('cliente_documento');
        $telefono = $request->input('cliente_telefono');
        $email = $request->input('cliente_email');

        $request->merge([
            'cliente_nombre' => is_string($nombre) ? trim($nombre) : $nombre,
            'cliente_documento' => is_string($documento) ? Cliente::normalizarDocumento($documento) : $documento,
            'cliente_telefono' => is_string($telefono)
                ? (preg_replace('/[\s-]+/', '', $telefono) ?: null)
                : $telefono,
            'cliente_email' => is_string($email) ? trim($email) : $email,
        ]);
    }

    /** Solo Vendedor: cancela un pedido que aún no se facturó. */
    public function cancelar(Pedido $pedido)
    {
        [$error, $promovidos] = DB::transaction(function () use ($pedido) {
            $p = Pedido::lockForUpdate()->findOrFail($pedido->id);
            if ($p->cerrado) {
                return ['El pedido #' . $p->id . ' ya fue ' . mb_strtolower($p->estado_etiqueta) . ' y no puede cancelarse.', []];
            }

            return [null, $this->cerrarSinVenta($p, ['estado' => 'Cancelado'])];
        });

        return redirect()->route('pedidos.index')
            ->with($error ? 'error' : 'ok', $error ?? 'Pedido Nº ' . $pedido->id . ' cancelado.' . Pedido::avisoPromovidos($promovidos));
    }

    /**
     * Cierra un pedido que no se venderá (cancelado o rechazado): retira sus productos personalizados o, si era un
     * definido Listo, deja su reserva para los que esperaban stock. Llamar dentro de una transacción.
     *
     * @return int[] pedidos que pasaron solos a Listo
     */
    private function cerrarSinVenta(Pedido $pedido, array $cambios): array
    {
        $reservaba = $pedido->estado === 'Listo' && $pedido->tipo_pedido !== 'personalizado';
        $pedido->update($cambios);
        if ($pedido->tipo_pedido === 'personalizado') {
            $this->retirarProductoPersonalizado($pedido);

            return [];
        }

        return $reservaba ? Pedido::promoverListos($pedido->items()->whereNotNull('producto_id')->pluck('producto_id')->all()) : [];
    }

    /** Desactiva el producto creado para un pedido personalizado cancelado si nadie más lo usa y no tiene stock. */
    private function retirarProductoPersonalizado(Pedido $pedido): void
    {
        foreach ($pedido->items()->whereNotNull('producto_id')->pluck('producto_id') as $productoId) {
            $producto = Producto::lockForUpdate()->find($productoId);
            if (!$producto || $producto->stock > 0 || VentaDetalle::where('producto_id', $productoId)->exists()) {
                continue;
            }
            $enOtroPedido = PedidoItem::where('producto_id', $productoId)->where('pedido_id', '<>', $pedido->id)
                ->whereHas('pedido', fn ($q) => $q->abiertos())->exists();
            if (!$enOtroPedido) {
                $producto->update(['activo' => false]);
            }
        }
    }

    /** Solo Administrador: aprueba un pedido Pendiente; el vendedor lo ve "En proceso" hasta que se entregue. */
    public function aprobar(Request $request, Pedido $pedido)
    {
        return $this->decidirAprobacion($pedido, function (Pedido $p) use ($request) {
            if ($p->estado !== 'Pendiente') {
                return 'Solo se puede aprobar un pedido Pendiente.';
            }
            $p->update([
                'estado' => 'EnProceso', 'aprobacion' => 'aprobado',
                'aprobado_por' => $request->user()->id, 'aprobado_at' => now(),
            ]);

            return null;
        }, 'Pedido Nº ' . $pedido->id . ' aprobado: el vendedor lo ve En proceso. Pulsa Entregar cuando esté terminado.');
    }

    /** Solo Administrador: no lo aprueba. Queda cerrado como Rechazado con su motivo; el vendedor puede hacerlo de nuevo. */
    public function rechazar(Request $request, Pedido $pedido)
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:255']], [
            'motivo.required' => 'Indica el motivo para el vendedor.',
        ]);

        [$error, $promovidos] = DB::transaction(function () use ($pedido, $datos, $request) {
            $p = Pedido::lockForUpdate()->findOrFail($pedido->id);
            if ($p->cerrado) {
                return ['El pedido Nº ' . $p->id . ' ya fue ' . mb_strtolower($p->estado_etiqueta) . '.', []];
            }
            if ($p->estado !== 'Pendiente') {
                return ['El pedido Nº ' . $p->id . ' ya fue aprobado o entregado: no se puede rechazar.', []];
            }

            return [null, $this->cerrarSinVenta($p, [
                'estado' => 'Cancelado', 'aprobacion' => 'rechazado', 'aprobacion_motivo' => trim($datos['motivo']),
                'aprobado_por' => $request->user()->id, 'aprobado_at' => now(),
            ])];
        });

        return redirect()->route('pedidos.index')->with($error ? 'error' : 'ok',
            $error ?? 'Pedido Nº ' . $pedido->id . ' rechazado: el vendedor verá el motivo.' . Pedido::avisoPromovidos($promovidos));
    }

    /** Solo Administrador: entrega al vendedor el pedido aprobado; queda Listo y recién entonces se puede facturar. */
    public function entregar(Request $request, Pedido $pedido)
    {
        $confirmarIngreso = $request->boolean('ingresar_faltante');
        $resultado = DB::transaction(function () use ($pedido, $request, $confirmarIngreso) {
            $p = Pedido::lockForUpdate()->findOrFail($pedido->id);
            if ($p->cerrado) {
                return ['error' => 'El pedido Nº ' . $p->id . ' ya fue ' . mb_strtolower($p->estado_etiqueta) . '.', 'confirmacion' => null];
            }
            if ($p->estado !== 'EnProceso') {
                return ['error' => 'Solo se puede entregar un pedido aprobado que aún no está Listo.', 'confirmacion' => null];
            }

            $unidadesIngresadas = 0;
            if ($p->tipo_pedido !== 'personalizado') {
                $requerido = $p->items()->whereNotNull('producto_id')->get()
                    ->groupBy('producto_id')->map(fn ($l) => $l->sum('cantidad'))->all();
                ksort($requerido);
                $productos = Producto::whereIn('id', array_keys($requerido))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $faltantes = [];

                foreach ($requerido as $productoId => $cantidad) {
                    $producto = $productos->get((int) $productoId);
                    if (!$producto) {
                        return ['error' => "El producto del pedido Nº {$p->id} ya no existe; no se puede entregar.", 'confirmacion' => null];
                    }

                    $disponible = max(0, $producto->stock - $producto->comprometido($p->id));
                    $faltante = max(0, (int) $cantidad - $disponible);
                    if ($faltante === 0) {
                        continue;
                    }
                    if ($producto->stock > 100000 - $faltante) {
                        return ['error' => 'No se puede registrar el faltante de ' . $producto->nombre . ': superaría el máximo de 100000 unidades.', 'confirmacion' => null];
                    }
                    $faltantes[] = ['producto_id' => $producto->id, 'nombre' => $producto->nombre, 'cantidad' => $faltante];
                }

                if ($faltantes && !$confirmarIngreso) {
                    $detalle = collect($faltantes)->map(fn ($f) => $f['cantidad'] . 'x ' . $f['nombre'])->implode(', ');

                    return [
                        'error' => 'No hay stock suficiente para entregar el pedido Nº ' . $p->id . '. Falta: ' . $detalle . '. Confirma el ingreso automático para continuar.',
                        'confirmacion' => ['pedido_id' => $p->id, 'faltantes' => $faltantes],
                    ];
                }

                foreach ($faltantes as $faltante) {
                    $producto = $productos->get($faltante['producto_id']);
                    $cantidad = $faltante['cantidad'];
                    if (!$producto->activo) {
                        $producto->update(['activo' => true]);
                    }
                    $producto->increment('stock', $cantidad);
                    InventarioIngreso::create([
                        'producto_id' => $producto->id,
                        'usuario_id' => $request->user()->id,
                        'cantidad' => $cantidad,
                    ]);
                    LogSeguridad::registrar('ingreso_stock_pedido', "Pedido Nº {$p->id}: {$request->user()->usuario} ingresó {$cantidad} u. de {$producto->codigo} para entregar el pedido.");
                    $unidadesIngresadas += $cantidad;
                }
            }
            $p->update(['estado' => 'Listo', 'listo_por' => $request->user()->id, 'listo_at' => now()]);

            return ['error' => null, 'confirmacion' => null, 'unidades_ingresadas' => $unidadesIngresadas];
        });

        if ($resultado['error']) {
            $respuesta = redirect()->route('pedidos.index')->with('error', $resultado['error']);
            if ($resultado['confirmacion']) {
                $respuesta->with('pedido_ingreso_pendiente', $resultado['confirmacion']);
            }

            return $respuesta;
        }

        $mensaje = 'Pedido Nº ' . $pedido->id . ' entregado: quedó Listo para que el vendedor lo facture.';
        if ($resultado['unidades_ingresadas'] > 0) {
            $mensaje .= ' Se registró el ingreso de ' . $resultado['unidades_ingresadas'] . ' unidad(es) faltantes en el inventario.';
        }

        return redirect()->route('pedidos.index')->with('ok', $mensaje);
    }

    /** @param callable(Pedido): ?string $accion devuelve un mensaje de error o null si se aplicó */
    private function decidirAprobacion(Pedido $pedido, callable $accion, string $ok)
    {
        $error = DB::transaction(function () use ($pedido, $accion) {
            $p = Pedido::lockForUpdate()->findOrFail($pedido->id);
            if ($p->cerrado) {
                return 'El pedido Nº ' . $p->id . ' ya fue ' . mb_strtolower($p->estado_etiqueta) . '.';
            }

            return $accion($p);
        });

        return redirect()->route('pedidos.index')->with($error ? 'error' : 'ok', $error ?? $ok);
    }

    private function faltanteParaListo(array $requerido, ?int $pedidoId = null, bool $bloquearProductos = false): ?string
    {
        return Pedido::faltanteParaListo($requerido, $pedidoId, $bloquearProductos);
    }
}
