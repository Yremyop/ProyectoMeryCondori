<?php

namespace App\Models;

use App\Support\TextoBusqueda;
use Illuminate\Database\Eloquent\Model;

class Producto extends Model
{
    public const UPDATED_AT = null;

    public const CATEGORIAS = [
        'Esp. Aventureros', 'Esp. Conquistadores', 'Emblema Aventureros',
        'Emblema Conquistadores', 'Parches Personalizados',
    ];

    public const CATEGORIA_PERSONALIZADA = 'Parches Personalizados';

    public const COLORES = [
        'Rojo', 'Naranja', 'Azul', 'Azul Marino', 'Verde', 'Amarillo', 'Negro', 'Blanco',
        'violeta', 'ADRA', 'cafe', 'Guindo', 'Celeste', 'Dorado', 'Otro',
    ];

    /** Tono de cada color en la paleta del pedido personalizado (como .color-* en style.css). "Otro" no tiene tono. */
    public const TONOS = [
        'Rojo' => '#E53935', 'Naranja' => '#FB8C00', 'Azul' => '#1E88E5', 'Azul Marino' => '#0D2A5C', 'Verde' => '#43A047', 'Amarillo' => '#FDD835',
        'Negro' => '#212121', 'Blanco' => '#FFFFFF', 'violeta' => '#8E24AA', 'ADRA' => '#1976D2', 'cafe' => '#795548',
        'Guindo' => '#880E4F', 'Celeste' => '#4FC3F7', 'Dorado' => '#C9A227',
    ];

    /** Paleta completa del modo "Otro" del pedido personalizado: se guarda el código hexadecimal elegido. */
    public const PALETA_LIBRE = [
        '#E53935', '#D81B60', '#EC407A', '#FFCDD2', '#8E24AA', '#5E35B1', '#3949AB', '#1E88E5',
        '#039BE5', '#26C6DA', '#00897B', '#43A047', '#7CB342', '#C0CA33', '#FDD835', '#FFB300',
        '#FB8C00', '#F4511E', '#6D4C41', '#212121', '#757575', '#B0BEC5', '#FFFFFF', '#C9A227',
    ];

    public const HEX = '/^#[0-9A-Fa-f]{6}$/';

    public static function esHex(?string $color): bool
    {
        return preg_match(self::HEX, (string) $color) === 1;
    }

    /** Tipos de producto: clave => etiqueta. Se guardan en las banderas es_generico / es_personalizado. */
    public const TIPOS = [
        'catalogo' => 'Producto definido',
        'generico' => 'Producto genérico',
        'personalizado' => 'Producto personalizado',
    ];

    /** Sigla de cada categoría para el código automático ("Esp." y "Emblema" empiezan igual). */
    public const SIGLAS_CATEGORIA = [
        'Esp. Aventureros' => 'EA', 'Esp. Conquistadores' => 'EC', 'Emblema Aventureros' => 'EMA',
        'Emblema Conquistadores' => 'EMC', 'Parches Personalizados' => 'PP',
    ];

    protected $fillable = [
        'codigo', 'nombre', 'categoria', 'color', 'precio', 'stock', 'stock_minimo', 'imagen', 'activo', 'es_generico', 'es_personalizado',
    ];

    public function historialPrecios() { return $this->hasMany(PrecioHistorial::class); }

    public function ultimoCambioPrecio() { return $this->hasOne(PrecioHistorial::class)->latestOfMany(); }

    protected function casts(): array
    {
        return ['precio' => 'float', 'stock' => 'integer', 'stock_minimo' => 'integer', 'activo' => 'boolean', 'es_generico' => 'boolean', 'es_personalizado' => 'boolean'];
    }

    /** Código consecutivo por categoría + color: Esp. Aventureros + Rojo → EAROJ001, EAROJ002… */
    public static function siguienteCodigo(string $categoria, string $color): string
    {
        // Un color hexadecimal no da siglas legibles ("#E5"): usa las de "Otro".
        $prefijo = self::SIGLAS_CATEGORIA[$categoria] . (self::esHex($color) ? 'OTR' : mb_strtoupper(mb_substr($color, 0, 3)));
        // Incluye inactivos: el código es único en toda la tabla.
        // shortcut: dos altas simultáneas del mismo prefijo chocan con el unique; agregar un reintento si hay varios usuarios cargando productos a la vez.
        $ultimo = static::where('codigo', 'like', $prefijo . '%')->pluck('codigo')
            ->map(fn ($c) => (int) substr($c, strlen($prefijo)))->max() ?? 0;

        return $prefijo . str_pad((string) ($ultimo + 1), 3, '0', STR_PAD_LEFT);
    }

    public function scopeActivos($q) { return $q->where('activo', true); }

    /** Los personalizados se fabrican a pedido: solo se registran en el catálogo, sin stock ni cantidades. */
    public function scopeConStock($q) { return $q->where('es_personalizado', false); }

    public function scopeDisponiblesParaIngreso($q)
    {
        // Excepción para datos anteriores: un personalizado incluido en un pedido de producto definido abierto
        // necesita stock para poder entregarse.
        $enPedidoDefinido = PedidoItem::query()->select('producto_id')->whereNotNull('producto_id')
            ->whereHas('pedido', fn ($pedido) => $pedido->where('tipo_pedido', 'definido')->whereNotIn('estado', Pedido::FINALES));

        return $q->where('activo', true)->where(fn ($query) => $query
            ->where('es_personalizado', false)
            ->orWhereIn('id', $enPedidoDefinido));
    }

    /** producto_id => unidades en reserva (pedidos Listo) de todos los productos, en una sola consulta. */
    public static function reservadoPorProducto(): \Illuminate\Support\Collection
    {
        return PedidoItem::whereNotNull('producto_id')
            ->whereHas('pedido', fn ($q) => $q->where('estado', 'Listo')->where('tipo_pedido', '<>', 'personalizado'))
            ->selectRaw('producto_id, SUM(cantidad) as total')->groupBy('producto_id')
            ->pluck('total', 'producto_id')->map(fn ($n) => (int) $n);
    }

    /** Pedidos Listo que tienen reservado este producto: "Pedido Nº 5 · Ana (3 u.)". */
    public function detalleReservas(): array
    {
        return static::detallesDeReserva($this->id)[$this->id] ?? [];
    }

    /** producto_id => líneas de detalle de lo reservado, de uno o de todos los productos, en una sola consulta. */
    public static function detallesDeReserva(?int $productoId = null): array
    {
        return PedidoItem::with('pedido.cliente')->whereNotNull('producto_id')
            ->when($productoId, fn ($q) => $q->where('producto_id', $productoId))
            ->whereHas('pedido', fn ($q) => $q->where('estado', 'Listo')->where('tipo_pedido', '<>', 'personalizado'))->orderBy('pedido_id')->get()
            ->groupBy('producto_id')
            ->map(fn ($items) => $items->map(fn ($i) => 'Pedido Nº ' . $i->pedido_id . ' · ' . ($i->pedido->cliente->nombre ?? '—') . ' (' . $i->cantidad . ' u.)')->all())
            ->all();
    }

    /** Unidades prometidas a pedidos Listo (sin contar uno, si se indica) que aún no salieron del stock. */
    public function comprometido(?int $exceptoPedidoId = null): int
    {
        return (int) PedidoItem::where('producto_id', $this->id)
            ->whereHas('pedido', fn ($q) => $q->where('estado', 'Listo')->where('tipo_pedido', '<>', 'personalizado')->when($exceptoPedidoId, fn ($w) => $w->whereKeyNot($exceptoPedidoId)))
            ->sum('cantidad');
    }

    public function scopeStockBajo($q) { return $q->whereColumn('stock', '<', 'stock_minimo'); }

    public static function buscarPersonalizadoIdentico(string $nombre, string $color, float $precio): ?self
    {
        $nombreNormalizado = self::normalizarNombreDuplicado($nombre);
        $productos = static::query()
            ->where('categoria', 'Parches Personalizados')
            ->where('color', $color)
            ->where('precio', number_format(round($precio, 2), 2, '.', ''))
            ->where('es_generico', false)
            ->orderByDesc('activo')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return $productos->first(fn (self $producto) =>
            self::normalizarNombreDuplicado($producto->nombre) === $nombreNormalizado);
    }

    public function scopeFiltrar($q, ?string $buscar, ?string $categoria, ?string $color, string $orden = 'asc')
    {
        if ($buscar !== null && $buscar !== '') {
            // Cada palabra debe aparecer en el nombre, código, categoría o color: "esp aventureros rojo" sí encuentra.
            foreach (preg_split('/\s+/u', TextoBusqueda::normalizar($buscar), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                $like = '%' . $palabra . '%';
                $q->where(function ($w) use ($like) {
                    foreach (['nombre', 'codigo', 'categoria', 'color'] as $columna) {
                        $w->orWhereRaw(TextoBusqueda::expresionSql($columna) . ' LIKE ?', [$like]);
                    }
                });
            }
        }
        if ($categoria) {
            $q->where('categoria', $categoria);
        }
        if ($color) {
            $q->where('color', $color);
        }
        return $q->orderBy('nombre', $orden === 'desc' ? 'desc' : 'asc')->orderBy('id');
    }

    public function scopeGenericos($q) { return $q->where('es_generico', true); }

    public function scopePersonalizados($q) { return $q->where('es_personalizado', true); }

    public function scopeDeCatalogo($q) { return $q->where('es_generico', false)->where('es_personalizado', false); }

    /** Banderas de la tabla para una clave de TIPOS. */
    /** Tipos que se pueden elegir al guardar. "Genérico" se retiró: solo lo mantiene un producto que ya lo era. */
    public static function tiposElegibles(?self $producto = null): array
    {
        return $producto?->es_generico ? self::TIPOS : array_diff_key(self::TIPOS, ['generico' => true]);
    }

    public static function banderasDeTipo(string $tipo): array
    {
        return ['es_generico' => $tipo === 'generico', 'es_personalizado' => $tipo === 'personalizado'];
    }

    public function getTipoClaveAttribute(): string
    {
        return $this->es_generico ? 'generico' : ($this->es_personalizado ? 'personalizado' : 'catalogo');
    }

    public function esGenerico(): bool { return (bool) $this->es_generico; }

    public function getTipoProductoAttribute(): string
    {
        return self::TIPOS[$this->tipo_clave];
    }

    /** Ya figura en ventas o pedidos: su nombre, categoría y color quedan fijos para no alterar el historial. */
    public function tieneMovimientos(): bool
    {
        return VentaDetalle::where('producto_id', $this->id)->exists()
            || PedidoItem::where('producto_id', $this->id)->exists()
            || Pedido::where('producto_base_id', $this->id)->exists();
    }

    public function getStockBajoAttribute(): bool
    {
        return $this->stock < $this->stock_minimo;
    }

    /** URL pública de la imagen (guardada en storage/app/public/productos). */
    public function getImagenUrlAttribute(): string
    {
        if (!$this->imagen || $this->imagen === 'sin-imagen.png') {
            return asset('img/sin-imagen.svg');
        }
        return asset('storage/productos/' . $this->imagen);
    }

    private static function normalizarNombreDuplicado(string $nombre): string
    {
        $nombre = preg_replace('/\s+/u', ' ', trim($nombre));

        return TextoBusqueda::normalizar($nombre ?? '');
    }
}
