<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Support\Correo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClienteController extends Controller
{
    public function index(Request $request)
    {
        return $this->vista($request, null);
    }

    public function edit(Request $request, Cliente $cliente)
    {
        return $this->vista($request, $cliente);
    }

    private function vista(Request $request, ?Cliente $editando)
    {
        $buscar = trim((string) $request->query('buscar', ''));

        return view('clientes.index', [
            'clientes' => Cliente::buscar($buscar)->orderBy('nombre')->paginate(15)->withQueryString(),
            'buscar' => $buscar,
            'editando' => $editando,
        ]);
    }

    /** Quién cambió cada dato del cliente y cuándo, lo más reciente primero. */
    public function historial(Cliente $cliente)
    {
        return view('clientes.historial', [
            'cliente' => $cliente,
            'cambios' => $cliente->cambios()->with('usuario')->latest('id')->paginate(25),
        ]);
    }

    public function store(Request $request)
    {
        Cliente::create($this->validar($request));

        return redirect()->route('clientes.index')->with('ok', 'Cliente registrado correctamente.');
    }

    public function update(Request $request, Cliente $cliente)
    {
        $cliente->update($this->validar($request, $cliente));

        return redirect()->route('clientes.index', $request->only(['buscar', 'page']))
            ->with('ok', 'Cliente actualizado correctamente.');
    }

    public function destroy(Cliente $cliente)
    {
        try {
            $cliente->delete();
        } catch (QueryException $e) {
            return redirect()->route('clientes.index')
                ->with('error', 'No se puede eliminar a ' . $cliente->nombre . ': tiene ventas o pedidos registrados.');
        }

        return redirect()->route('clientes.index')->with('ok', 'Cliente eliminado.');
    }

    private function validar(Request $request, ?Cliente $actual = null): array
    {
        $request->merge([
            'documento' => Cliente::normalizarDocumento((string) $request->input('documento')),
            'telefono' => preg_replace('/[\s-]+/', '', (string) $request->input('telefono')) ?: null,
            'email' => Correo::normalizar($request->input('email')),
        ]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:150', function ($attr, $valor, $fail) use ($actual) {
                // Un nombre antiguo que no se toca no impide corregir los otros datos.
                if (trim($valor) !== trim((string) $actual?->nombre) && !preg_match(Cliente::NOMBRE_VALIDO, trim($valor))) {
                    $fail(Cliente::ERROR_NOMBRE);
                }
            }],
            'documento' => ['bail', 'required', 'string', 'regex:' . Cliente::DOCUMENTO_VALIDO, function ($attr, $valor, $fail) use ($actual) {
                $existe = Cliente::conDocumentoNormalizado($valor)
                    ->when($actual, fn ($q) => $q->where('id', '<>', $actual->id))->exists();
                if ($existe) {
                    $fail('El carnet/NIT ya está registrado para otro cliente.');
                }
            }],
            'telefono' => ['nullable', 'regex:' . Cliente::TELEFONO_VALIDO],
            'email' => Correo::reglas(),
        ], [
            'nombre.required' => Cliente::ERROR_NOMBRE_VACIO,
            'nombre.min' => 'El nombre del cliente debe tener al menos 2 letras.',
            'documento.required' => 'Ingresa el carnet/NIT del cliente.',
            'documento.regex' => Cliente::ERROR_DOCUMENTO,
            'telefono.regex' => Cliente::ERROR_TELEFONO,
            'email.email' => Correo::MENSAJE,
            'email.regex' => Correo::MENSAJE,
            'email.max' => 'El correo no puede pasar de 150 caracteres.',
        ]);

        $datos['nombre'] = trim($datos['nombre']);

        return $datos;
    }
}
