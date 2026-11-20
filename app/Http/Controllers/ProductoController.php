<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\Http\Request;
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

    private function vista(Request $request, ?Producto $editando)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $categoria = (string) $request->query('categoria', '');
        $color = trim((string) $request->query('color', ''));
        $orden = $request->query('orden') === 'desc' ? 'desc' : 'asc';

        return view('productos.index', [
            'productos' => Producto::activos()->filtrar($buscar, $categoria, $color, $orden)->get(),
            'colores' => Producto::activos()->whereRaw("TRIM(COALESCE(color, '')) <> ''")->distinct()->orderBy('color')->pluck('color'),
            'buscar' => $buscar, 'categoriaFiltro' => $categoria, 'colorFiltro' => $color, 'orden' => $orden,
            'editando' => $editando,
            'bloqueado' => $editando?->tieneMovimientos() ?? false,
            'hayFiltros' => $buscar !== '' || $categoria !== '' || $color !== '',
        ]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $datos['es_generico'] = $request->boolean('es_generico');
        $datos['codigo'] = Producto::siguienteCodigo($datos['categoria'], $datos['color']);
        $datos['imagen'] = $this->guardarImagen($request);
        Producto::create($datos);

        return redirect()->route('productos.index')->with('ok', 'Producto agregado correctamente.');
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
        }
        $datos = $this->validar($request);
        $datos['es_generico'] = $request->boolean('es_generico');
        $anterior = $producto->imagen;
        if ($imagen = $this->guardarImagen($request)) {
            $datos['imagen'] = $imagen;
        }
        $producto->update($datos);

        // La imagen reemplazada ya no la usa nadie: se borra para no acumular archivos.
        if ($imagen && $anterior) {
            Storage::disk('public')->delete('productos/' . $anterior);
        }

        return redirect()->route('productos.index')->with('ok', 'Producto actualizado.');
    }

    /** Eliminación lógica: el producto queda inactivo para conservar el historial. */
    public function destroy(Producto $producto)
    {
        $producto->update(['activo' => false]);

        return redirect()->route('productos.index')->with('ok', 'Producto desactivado correctamente.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'categoria' => ['required', Rule::in(Producto::CATEGORIAS)],
            'color' => ['required', Rule::in(Producto::COLORES)],
            'stock' => ['required', 'integer', 'min:0'],
            'stock_minimo' => ['required', 'integer', 'min:0'],
            'es_generico' => ['sometimes', 'boolean'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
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
