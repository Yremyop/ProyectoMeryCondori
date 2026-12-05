<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class Pedido extends Model
{
    public const UPDATED_AT = null;

    public const TIPOS = [
        'definido' => 'Producto definido',
        'personalizado' => 'Producto personalizado',
    ];

    public const ESTADOS = [
        'Pendiente' => 'Pendiente', 'EnProceso' => 'En proceso', 'Listo' => 'Listo',
        'Entregado' => 'Entregado', 'Cancelado' => 'Cancelado',
    ];

    /** Estados en producción: cuentan como pedidos activos y pueden atrasarse. */
    public const ACTIVOS = ['Pendiente', 'EnProceso'];

    /** Estados que se eligen a mano. "Entregado" solo se alcanza vendiendo el pedido (descuenta stock). */
    public const MANUALES = ['Pendiente', 'EnProceso', 'Listo'];

    /** Estados cerrados: el pedido ya no cambia de estado ni puede venderse. */
    public const FINALES = ['Entregado', 'Cancelado'];

    public const PRECIOS_TAMANOS = [
        'Pequeño' => 7,
        'Mediano' => 10,
        'Grande' => 15,
        'Super Grande' => 25,
    ];

    protected $fillable = [
        'cliente_id', 'producto_base_id', 'diseno', 'tamano', 'colores', 'fecha_entrega', 'adelanto', 'forma_pago_adelanto',
        'monto_adelanto_digital', 'monto_adelanto_efectivo', 'total_pedido', 'estado', 'created_at',
        'entregado_at', 'venta_id', 'tipo_pedido', 'priorizado',
        'aprobacion', 'aprobacion_motivo', 'aprobado_por', 'aprobado_at', 'color_fondo', 'pedido_origen_id', 'listo_por', 'listo_at',
    ];

    public const SIN_BORDE = 'Sin borde';

    /** Productos distintos que admite un pedido personalizado. */
    public const MAXIMO_PRODUCTOS = 20;

    protected function casts(): array
    {
        return [
            'fecha_entrega' => 'date', 'entregado_at' => 'date', 'created_at' => 'datetime', 'aprobado_at' => 'datetime', 'listo_at' => 'datetime',
            'adelanto' => 'float', 'monto_adelanto_digital' => 'float', 'monto_adelanto_efectivo' => 'float', 'total_pedido' => 'float',
            'priorizado' => 'boolean',
        ];
    }

    public function cliente() { return $this->belongsTo(Cliente::class); }

    public function productoBase() { return $this->belongsTo(Producto::class, 'producto_base_id'); }

    public function items() { return $this->hasMany(PedidoItem::class); }

    /** Quién aprobó o rechazó. */
    public function aprobador() { return $this->belongsTo(Usuario::class, 'aprobado_por'); }

    /** Quién lo entregó (Listo); nadie si pasó solo a Listo por stock. */
    public function entregador() { return $this->belongsTo(Usuario::class, 'listo_por'); }

    /** El pedido que se hizo de nuevo a partir de este (rechazado). */
    public function reemplazo() { return $this->hasOne(self::class, 'pedido_origen_id'); }

    /** Rechazado por el Administrador: se guarda como Cancelado (cerrado) con aprobacion "rechazado" y su motivo. */
    public function getRechazadoAttribute(): bool
    {
        return $this->aprobacion === 'rechazado';
    }

    public function getSePuedeRehacerAttribute(): bool
    {
        return $this->rechazado && !$this->reemplazo;
    }

    /** Clase CSS del estado que se muestra (estado-*). */
    public function getEstadoClaveAttribute(): string
    {
        return $this->rechazado ? 'Rechazado' : $this->estado;
    }

    /** Estado como se lee en pantalla: lo aprobado y aún no entregado es "Aprobado" para quien aprueba y "En proceso" para el resto. */
    public function getEstadoEtiquetaAttribute(): string
    {
        if ($this->rechazado) {
            return 'Rechazado';
        }
        if ($this->aprobacion === 'aprobado' && $this->estado === 'EnProceso' && Gate::allows('pedidos.aprobar')) {
            return 'Aprobado';
        }

        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function scopeActivos($q) { return $q->whereIn('estado', self::ACTIVOS); }

    /** Personalizados abiertos que esperan la decisión del Administrador. */
    public function scopePorAprobar($q)
    {
        return $q->where('tipo_pedido', 'personalizado')->where('aprobacion', 'pendiente')->whereNotIn('estado', self::FINALES);
    }

    /** Pedidos que aún no se entregaron ni cancelaron (incluye Listo). */
    public function scopeAbiertos($q) { return $q->whereNotIn('estado', self::FINALES); }

    /** @return string[] líneas "3x Parche logo" */
    public function getItemsListaAttribute(): array
    {
        return $this->items->map(fn ($i) => $i->cantidad . 'x ' . ($i->producto_nombre ?: 'Producto'))->all();
    }

    public function getCerradoAttribute(): bool
    {
        return in_array($this->estado, self::FINALES, true);
    }

    /** El adelanto mínimo es la mitad del total, redondeada hacia arriba al centavo. */
    public static function adelantoMinimo(float $total): float
    {
        return ceil(round($total * 50, 4)) / 100;
    }

    public function getSaldoAttribute(): float
    {
        return $this->total_pedido - $this->adelanto;
    }

    public function getDesgloseAdelantoAttribute(): ?string
    {
        if (!Venta::esFormaPagoMixta($this->forma_pago_adelanto)) {
            return null;
        }
        $digital = $this->forma_pago_adelanto === 'QR-Efectivo' ? 'QR' : 'Transacción';

        return $digital . ' + Efectivo (' . $digital . ': Bs ' . number_format((float) $this->monto_adelanto_digital, 2)
            . ' + Efectivo: Bs ' . number_format((float) $this->monto_adelanto_efectivo, 2) . ')';
    }

    /**
     * Mensaje de lo que falta para que un pedido pueda estar Listo, o null si el stock alcanza.
     * Descuenta lo que ya espera en otros pedidos Listo. La venta vuelve a verificar y bloquear el stock.
     *
     * @param array<int,int> $requerido producto_id => unidades
     */
    public static function faltanteParaListo(array $requerido, ?int $pedidoId = null, bool $bloquearProductos = false): ?string
    {
        ksort($requerido);
        foreach ($requerido as $productoId => $cantidad) {
            $producto = $bloquearProductos
                ? Producto::lockForUpdate()->find($productoId)
                : Producto::find($productoId);
            $comprometido = $producto ? $producto->comprometido($pedidoId) : 0;
            $disponible = max(0, ($producto->stock ?? 0) - $comprometido);
            if ($disponible < $cantidad) {
                return 'No hay stock suficiente para marcarlo como Listo: ' . ($producto->nombre ?? 'producto')
                    . " (disponible $disponible, pedido $cantidad). Actualiza el inventario primero.";
            }
        }

        return null;
    }

    /**
     * Pasa a Listo, solos, los pedidos abiertos (Pendiente o En proceso) con alguno de estos productos cuyo stock ya alcanza
     * para TODAS sus cantidades. Primero los prioritarios y los más antiguos, para repartir el stock con orden.
     * Llamar dentro de la transacción que cambió el stock.
     *
     * @param int[] $productoIds
     * @return int[] ids de los pedidos que pasaron a Listo
     */
    public static function promoverListos(array $productoIds): array
    {
        $productoIds = array_values(array_unique(array_filter($productoIds)));
        if ($productoIds === []) {
            return [];
        }

        $promovidos = [];
        $candidatos = static::whereIn('estado', ['Pendiente', 'EnProceso'])
            ->where('tipo_pedido', '<>', 'personalizado')
            ->whereHas('items', fn ($q) => $q->whereIn('producto_id', $productoIds))
            ->with('items')->lockForUpdate()
            ->orderByDesc('priorizado')->orderBy('created_at')->orderBy('id')->get();

        foreach ($candidatos as $pedido) {
            $requerido = $pedido->items->whereNotNull('producto_id')->groupBy('producto_id')
                ->map(fn ($lineas) => (int) $lineas->sum('cantidad'))->all();
            if ($requerido !== [] && static::faltanteParaListo($requerido, $pedido->id, true) === null) {
                $pedido->update(['estado' => 'Listo', 'listo_por' => null, 'listo_at' => now()]);
                $promovidos[] = $pedido->id;
            }
        }

        return $promovidos;
    }

    /** Texto para avisar al usuario de los pedidos que pasaron solos a Listo ('' si no hubo). */
    public static function avisoPromovidos(array $ids): string
    {
        return $ids === [] ? '' : ' Pasaron a Listo y ya se puede emitir su comprobante: pedido(s) Nº ' . implode(', ', $ids) . '.';
    }

    /** Lo que falta cobrar: 0 si el pedido ya se entregó (se cobró en la venta) o se canceló. */
    public function getSaldoPendienteAttribute(): float
    {
        return $this->cerrado ? 0.0 : max(0.0, $this->saldo);
    }

    public function getAtrasadoAttribute(): bool
    {
        return !$this->cerrado
            && $this->fecha_entrega && $this->fecha_entrega->lt(today());
    }

    /** Días que se entregó después de la fecha comprometida (0 si llegó a tiempo o no hay dato). */
    public function getDiasRetrasoAttribute(): int
    {
        if (!$this->entregado_at || !$this->fecha_entrega || $this->entregado_at->lte($this->fecha_entrega)) {
            return 0;
        }
        return (int) $this->fecha_entrega->diffInDays($this->entregado_at);
    }
}
