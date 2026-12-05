<?php

namespace App\Http\Controllers;

use App\Exceptions\VentaRechazada;
use App\Models\Cliente;
use App\Models\LogSeguridad;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Support\Pdfs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class VentaController extends Controller
{
    private const CARRITO = 'carrito_venta';

    public function index(Request $request)
    {
        $modalVenta = in_array($request->query('modal_venta'), ['directa', 'pedido'], true) && Gate::allows('ventas.registrar')
            ? $request->query('modal_venta') : null;
        $modo = $modalVenta ?? ($request->query('modo_venta') === 'pedido' ? 'pedido' : 'directa');
        $carrito = $request->session()->get(self::CARRITO, []);

        $pedidoEdicion = null;
        if ($modo === 'pedido' && $request->filled('editar_pedido_id')) {
            $pedidoEdicion = Pedido::with(['cliente', 'productoBase', 'items'])->where('estado', 'Listo')
                ->find((int) $request->query('editar_pedido_id'));
        }

        return view('ventas.index', [
            'modo' => $modo,
            'modalVenta' => $modalVenta,
            'carrito' => $carrito,
            'totalCarrito' => collect($carrito)->sum(fn ($l) => $l['cantidad'] * $l['precio']),
            'productos' => Producto::activos()->conStock()->orderBy('nombre')->get(),
            'clientes' => Cliente::orderBy('nombre')->get(),
            'pedidos' => $modo === 'pedido'
                // Primero los Listos y después los que faltan; dentro de cada grupo, la entrega más próxima (o atrasada) arriba.
                ? Pedido::with(['cliente', 'productoBase', 'items'])->whereIn('estado', Pedido::MANUALES)
                    ->orderByRaw("CASE WHEN estado = 'Listo' THEN 0 ELSE 1 END")
                    ->orderByRaw('fecha_entrega IS NULL')->orderBy('fecha_entrega')
                    ->orderByDesc('priorizado')->orderBy('id')->get()
                : collect(),
            'pedidoEdicion' => $pedidoEdicion,
            'historial' => Venta::with(['cliente', 'usuario', 'pedido', 'solicitante', 'detalles.producto'])->latest('id')->paginate(15)->withQueryString(),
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

        $carrito = $request->session()->get(self::CARRITO, []);
        $enCarrito = collect($carrito)->where('producto_id', $producto->id)->sum('cantidad');
        if ($producto->stock < $enCarrito + $datos['cantidad']) {
            return back()->with('error', "Stock insuficiente para {$producto->nombre}. Disponible: {$producto->stock}.");
        }

        $carrito[] = [
            'producto_id' => $producto->id,
            'nombre' => $producto->nombre,
            'cantidad' => (int) $datos['cantidad'],
            'precio' => (float) $producto->precio,
        ];
        $request->session()->put(self::CARRITO, $carrito);

        return back()->with('ok', 'Producto agregado a la venta.');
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

        $yaEnCarrito = collect($carrito)->where('producto_id', $producto->id)->sum('cantidad') - $carrito[$indice]['cantidad'];
        if ($producto->stock < $yaEnCarrito + $cantidad) {
            return back()->with('error', "Stock insuficiente para {$producto->nombre}. Disponible: {$producto->stock}.");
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

    /** Confirma la venta directa con el carrito de la sesión. */
    public function store(Request $request)
    {
        $this->normalizarDatosCliente($request);
        $datos = $request->validate([
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'cliente_corregir' => ['nullable', 'boolean'],
            'cliente_nombre' => ['nullable', 'required_without:cliente_id', 'string', 'max:150'],
            'cliente_documento' => ['nullable', 'required_without:cliente_id', 'string', 'max:50'],
            'cliente_telefono' => ['nullable', 'regex:/^[5-7]\d{7}$/'],
            'cliente_email' => ['nullable', 'email', 'max:150'],
            'descuento' => ['nullable', 'numeric', 'min:0'],
            'forma_pago' => ['nullable', Rule::in(Venta::FORMAS_PAGO)],
            'pago_digital' => ['nullable', 'numeric', 'min:0.01'],
            'pago_efectivo' => ['nullable', 'numeric', 'min:0.01'],
            'productos' => ['sometimes', 'array', 'min:1'],
            'productos.*' => ['required', 'array:producto_id,cantidad'],
            'productos.*.producto_id' => ['required', 'integer', 'exists:productos,id'],
            'productos.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
        ], [
            'cliente_id.exists' => 'El cliente seleccionado ya no existe.',
            'cliente_nombre.required_without' => 'Ingresa el nombre completo del cliente.',
            'cliente_documento.required_without' => 'Ingresa el CI/NIT del cliente.',
            'cliente_telefono.regex' => 'El celular debe tener 8 dígitos, de 50000000 a 79999999.',
        ]);

        $esVentaDesdeModal = array_key_exists('productos', $datos);
        $carrito = $esVentaDesdeModal
            ? array_map(fn ($linea) => [
                'producto_id' => (int) $linea['producto_id'],
                'cantidad' => (int) $linea['cantidad'],
            ], $datos['productos'])
            : $request->session()->get(self::CARRITO, []);
        if ($carrito === []) {
            return back()->with('error', 'Agrega al menos un producto a la venta.');
        }

        try {
            $venta = DB::transaction(function () use ($carrito, $datos, $request) {
                $productos = $this->verificarStock(collect($carrito)->groupBy('producto_id')
                    ->map(fn ($l) => $l->sum('cantidad'))->all());

                // Se cobra el precio vigente al confirmar, no el que tenía al agregarse al carrito.
                $subtotal = round(collect($carrito)->sum(fn ($l) => $l['cantidad'] * $productos[$l['producto_id']]->precio), 2);
                $cobro = $this->conDescuento($subtotal, $datos['descuento'] ?? null);
                if (!Venta::desglosePagoValido($datos['forma_pago'] ?? 'Efectivo', $datos['pago_digital'] ?? null, $datos['pago_efectivo'] ?? null, $cobro['total'])) {
                    throw new VentaRechazada('El desglose de pago debe sumar exactamente ' . dinero($cobro['total']) . ' entre QR o transacción y efectivo.');
                }
                $cliente = Cliente::resolverDesdeFormulario($datos);
                $venta = Venta::create([
                    'cliente_id' => $cliente->id,
                    'cliente_nombre_snapshot' => $cliente->nombre,
                    'cliente_documento_snapshot' => $cliente->documento,
                    'cliente_telefono_snapshot' => $cliente->telefono,
                    'cliente_email_snapshot' => $cliente->email,
                    'usuario_id' => $request->user()->id,
                    'fecha' => today(),
                    'forma_pago' => $datos['forma_pago'] ?? 'Efectivo',
                    'monto_pago_digital' => Venta::esFormaPagoMixta($datos['forma_pago'] ?? null) ? round((float) ($datos['pago_digital'] ?? 0), 2) : null,
                    'monto_pago_efectivo' => Venta::esFormaPagoMixta($datos['forma_pago'] ?? null) ? round((float) ($datos['pago_efectivo'] ?? 0), 2) : null,
                ] + $cobro);
                foreach ($carrito as $l) {
                    $this->registrarLinea($venta, $l['producto_id'], $l['cantidad'], $productos[$l['producto_id']]->precio);
                }
                return $venta;
            });
        } catch (VentaRechazada $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if (!$esVentaDesdeModal) {
            $request->session()->forget(self::CARRITO);
        }

        $destino = ['venta' => $venta];
        if ($request->query('modal_venta') === 'directa') {
            $destino['venta_directa'] = 1;
        }

        return redirect()->route('facturas.show', $destino)->with('ok', 'Venta registrada correctamente.');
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

    /** Convierte un pedido Listo en venta sin alterar sus cantidades. */
    public function venderPedido(Request $request, Pedido $pedido)
    {
        if ($request->hasAny(['cantidades', 'eliminar']) || $request->input('accion') === 'guardar') {
            return back()->with('error', 'Las cantidades de un pedido Listo no se pueden editar.');
        }

        $datos = $request->validate([
            'descuento' => ['nullable', 'numeric', 'min:0'],
            'forma_pago' => ['nullable', Rule::in(Venta::FORMAS_PAGO)],
            'pago_digital' => ['nullable', 'numeric', 'min:0.01'],
            'pago_efectivo' => ['nullable', 'numeric', 'min:0.01'],
            'saldo_cobrado' => ['sometimes', 'boolean'],
        ]);

        try {
            $venta = DB::transaction(function () use ($pedido, $datos, $request) {
                $pedido = Pedido::lockForUpdate()->findOrFail($pedido->id);
                if ($pedido->cerrado) {
                    throw new VentaRechazada('Este pedido ya fue ' . strtolower($pedido->estado) . ' y no puede venderse de nuevo.');
                }
                if ($pedido->estado !== 'Listo') {
                    throw new VentaRechazada('Solo se pueden vender pedidos en estado Listo. Este pedido está ' . strtolower(Pedido::ESTADOS[$pedido->estado]) . '.');
                }

                // Solo se venden las líneas que siguen ligadas a un producto del catálogo.
                $lineas = $pedido->items()->whereNotNull('producto_id')->get();
                if ($lineas->isEmpty()) {
                    throw new VentaRechazada('El pedido no tiene productos para vender.');
                }

                // Los personalizados se fabrican a pedido (los aprueba el administrador): no piden ni descuentan stock.
                $usaStock = $pedido->tipo_pedido !== 'personalizado';
                if ($usaStock) {
                    $this->verificarStock($lineas->groupBy('producto_id')->map(fn ($l) => $l->sum('cantidad'))->all());
                }

                $total = round($lineas->sum(fn ($l) => $l->cantidad * $l->precio_unitario), 2);
                $cobro = $this->conDescuento($total, $datos['descuento'] ?? null);
                // El adelanto ya está pagado: el neto facturado no puede quedar por debajo.
                if ($cobro['total'] < $pedido->adelanto) {
                    throw new VentaRechazada('El descuento deja el total (' . dinero($cobro['total'])
                        . ') por debajo del adelanto ya recibido (' . dinero($pedido->adelanto) . ').');
                }
                // La venta se ejecuta recién cuando se recibió el pago restante (total - descuento - adelanto).
                $saldo = round($cobro['total'] - $pedido->adelanto, 2);
                if (!Venta::desglosePagoValido($datos['forma_pago'] ?? 'Efectivo', $datos['pago_digital'] ?? null, $datos['pago_efectivo'] ?? null, $saldo)) {
                    throw new VentaRechazada('El desglose de pago debe sumar exactamente ' . dinero($saldo) . ' entre QR o transacción y efectivo.');
                }
                if ($saldo > 0 && !$request->boolean('saldo_cobrado')) {
                    throw new VentaRechazada('Antes de emitir el comprobante confirma que recibiste el pago restante: ' . dinero($saldo) . '.');
                }
                $venta = Venta::create([
                    'cliente_id' => $pedido->cliente_id,
                    'cliente_nombre_snapshot' => $pedido->cliente->nombre,
                    'cliente_documento_snapshot' => $pedido->cliente->documento,
                    'cliente_telefono_snapshot' => $pedido->cliente->telefono,
                    'cliente_email_snapshot' => $pedido->cliente->email,
                    'usuario_id' => $request->user()->id,
                    'fecha' => today(),
                    'forma_pago' => $datos['forma_pago'] ?? 'Efectivo',
                    'monto_pago_digital' => Venta::esFormaPagoMixta($datos['forma_pago'] ?? null) ? round((float) ($datos['pago_digital'] ?? 0), 2) : null,
                    'monto_pago_efectivo' => Venta::esFormaPagoMixta($datos['forma_pago'] ?? null) ? round((float) ($datos['pago_efectivo'] ?? 0), 2) : null,
                ] + $cobro);
                foreach ($lineas as $l) {
                    $this->registrarLinea($venta, $l->producto_id, $l->cantidad, (float) $l->precio_unitario, $usaStock);
                }

                $pedido->update([
                    'estado' => 'Entregado', 'total_pedido' => $total, 'entregado_at' => today(), 'venta_id' => $venta->id,
                ]);

                return $venta;
            });
        } catch (VentaRechazada $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $destino = ['venta' => $venta];
        if ($request->query('modal_venta') === 'pedido') {
            $destino['venta_pedido'] = 1;
        }

        return redirect()->route('facturas.show', $destino)->with('ok', 'Pedido convertido en venta y entregado.');
    }

    /** El Vendedor pide anular una venta; queda pendiente hasta que el Administrador decida. */
    public function solicitarAnulacion(Request $request, Venta $venta)
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:255']], [
            'motivo.required' => 'Indica el motivo de la anulación.',
        ]);

        try {
            DB::transaction(function () use ($venta, $datos, $request) {
                $venta = Venta::lockForUpdate()->findOrFail($venta->id);
                if ($venta->anulada) {
                    throw new VentaRechazada('La venta Nº ' . $venta->id . ' ya está anulada.');
                }
                if ($venta->anulacion_pendiente) {
                    throw new VentaRechazada('La venta Nº ' . $venta->id . ' ya tiene una solicitud de anulación pendiente.');
                }
                $venta->update([
                    'anulacion_solicitada_at' => now(),
                    'anulacion_solicitada_por' => $request->user()->id,
                    'anulacion_motivo' => trim($datos['motivo']),
                ]);
            });
        } catch (VentaRechazada $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Solicitud de anulación de la venta Nº ' . $venta->id . ' enviada al administrador.');
    }

    /** Solo Administrador: rechaza la solicitud; la venta sigue vigente. */
    public function rechazarAnulacion(Request $request, Venta $venta)
    {
        try {
            DB::transaction(function () use ($venta, $request) {
                $venta = Venta::lockForUpdate()->findOrFail($venta->id);
                if (!$venta->anulacion_pendiente) {
                    throw new VentaRechazada('La venta Nº ' . $venta->id . ' no tiene una solicitud de anulación pendiente.');
                }
                LogSeguridad::registrar('anulacion_rechazada', "{$request->user()->usuario}: venta {$venta->id} ({$venta->anulacion_motivo})");
                $venta->update(['anulacion_solicitada_at' => null, 'anulacion_solicitada_por' => null, 'anulacion_motivo' => null]);
            });
        } catch (VentaRechazada $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Solicitud de anulación de la venta Nº ' . $venta->id . ' rechazada: la venta sigue vigente.');
    }

    /** Solo Administrador, y solo con una solicitud pendiente: devuelve el stock, saca la venta de los reportes y reabre el pedido como Listo. */
    public function anular(Request $request, Venta $venta)
    {
        try {
            $promovidos = DB::transaction(function () use ($venta, $request) {
                $venta = Venta::lockForUpdate()->findOrFail($venta->id);
                if ($venta->anulada) {
                    throw new VentaRechazada('La venta Nº ' . $venta->id . ' ya estaba anulada.');
                }
                if (!$venta->anulacion_pendiente) {
                    throw new VentaRechazada('La venta Nº ' . $venta->id . ' no tiene una solicitud de anulación del vendedor.');
                }

                // La venta de un personalizado no descontó stock: tampoco se devuelve.
                $pedidoVenta = Pedido::where('venta_id', $venta->id)->first();
                $unidades = $pedidoVenta?->tipo_pedido === 'personalizado' ? collect()
                    : $venta->detalles()->get()->groupBy('producto_id')->map(fn ($l) => $l->sum('cantidad'));
                foreach ($unidades->sortKeys() as $productoId => $cantidad) {
                    Producto::lockForUpdate()->findOrFail($productoId)->increment('stock', $cantidad);
                }

                // El pedido vuelve a Listo (lo estaba antes de facturarse) para corregirlo y facturar de nuevo.
                Pedido::where('venta_id', $venta->id)->update([
                    'estado' => 'Listo', 'entregado_at' => null, 'venta_id' => null,
                ]);
                $venta->update(['anulada_at' => now(), 'anulada_por' => $request->user()->id]);

                return Pedido::promoverListos($unidades->keys()->all());
            });
        } catch (VentaRechazada $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Venta Nº ' . $venta->id . ' anulada: el stock volvió al inventario.' . Pedido::avisoPromovidos($promovidos));
    }

    /** Añade un producto al pedido antes de facturarlo (el stock se verifica al vender). */
    public function agregarItemPedido(Request $request, Pedido $pedido)
    {
        $datos = $request->validate([
            'producto_id' => ['required', 'integer', 'exists:productos,id'],
            'cantidad' => ['required', 'integer', 'min:1'],
        ]);

        $producto = Producto::activos()->conStock()->find($datos['producto_id']);
        if (!$producto) {
            return back()->with('error', 'Producto no válido.');
        }

        $subtotal = round($datos['cantidad'] * $producto->precio, 2);
        try {
            DB::transaction(function () use ($pedido, $producto, $datos, $subtotal) {
                $pedidoBloqueado = Pedido::lockForUpdate()->findOrFail($pedido->id);
                if ($pedidoBloqueado->cerrado) {
                    throw new VentaRechazada('Este pedido ya está cerrado.');
                }
                if ($pedidoBloqueado->tipo_pedido === 'personalizado') {
                    throw new VentaRechazada('Los pedidos personalizados no se pueden editar.');
                }
                if ($pedidoBloqueado->estado === 'Listo') {
                    throw new VentaRechazada('No se pueden agregar productos a un pedido Listo.');
                }

                $pedidoBloqueado->items()->create([
                    'producto_id' => $producto->id,
                    'producto_codigo' => (string) $producto->codigo,
                    'producto_nombre' => $producto->nombre,
                    'cantidad' => $datos['cantidad'],
                    'precio_unitario' => $producto->precio,
                    'subtotal' => $subtotal,
                ]);
                $pedidoBloqueado->increment('total_pedido', $subtotal);
            });
        } catch (VentaRechazada $e) {
            return back()->with('error', $e->getMessage());
        }

        $destino = $request->query('modal_venta') === 'pedido'
            ? ['modal_venta' => 'pedido', 'editar_pedido_id' => $pedido->id]
            : ['modo_venta' => 'pedido', 'editar_pedido_id' => $pedido->id];

        return redirect()->route('ventas.index', $destino)
            ->with('ok', 'Producto añadido al pedido.');
    }

    public function pdf()
    {
        $ventas = Venta::with(['cliente', 'detalles.producto'])->latest('id')->get();

        return response(Pdfs::historial($ventas), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="historial_ventas.pdf"',
        ]);
    }

    /**
     * @param array<int,int> $requerido producto_id => unidades. Debe llamarse dentro de una transacción.
     * @return array<int,Producto> productos bloqueados, por id
     */
    private function verificarStock(array $requerido): array
    {
        $productos = [];
        foreach ($requerido as $productoId => $cantidad) {
            $p = Producto::lockForUpdate()->find($productoId);
            if (!$p || !$p->activo) {
                throw new VentaRechazada('Uno de los productos ya no está disponible.');
            }
            if ($p->stock < $cantidad) {
                throw new VentaRechazada("Stock insuficiente para {$p->nombre}. Disponible: {$p->stock}.");
            }
            $productos[$productoId] = $p;
        }

        return $productos;
    }

    /** @return array{total: float, descuento: float} */
    private function conDescuento(float $subtotal, $descuento): array
    {
        $descuento = round((float) $descuento, 2);
        if ($descuento > $subtotal) {
            throw new VentaRechazada('El descuento no puede ser mayor al total de la venta (' . dinero($subtotal) . ').');
        }

        return ['total' => round($subtotal - $descuento, 2), 'descuento' => $descuento];
    }

    private function registrarLinea(Venta $venta, int $productoId, int $cantidad, float $precio, bool $descontarStock = true): void
    {
        VentaDetalle::create([
            'venta_id' => $venta->id,
            'producto_id' => $productoId,
            'cantidad' => $cantidad,
            'precio_unitario' => $precio,
            'subtotal' => round($cantidad * $precio, 2),
        ]);
        if ($descontarStock) {
            Producto::whereKey($productoId)->decrement('stock', $cantidad);
        }
    }
}
