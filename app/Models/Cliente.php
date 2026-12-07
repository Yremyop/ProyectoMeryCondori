<?php

namespace App\Models;

use App\Support\Correo;
use App\Support\TextoBusqueda;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Cliente extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['nombre', 'documento', 'telefono', 'email'];

    /** Datos que se siguen en el historial: columna => etiqueta. */
    public const CAMPOS = ['nombre' => 'Nombre', 'documento' => 'CI/NIT', 'telefono' => 'Celular', 'email' => 'Email'];

    /** Solo texto: letras (con tildes y ñ), espacios y la puntuación de nombres y razones sociales. Sin números. */
    public const NOMBRE_VALIDO = '/^[\p{L}\p{M}\s.,\'’&()"-]+$/u';

    public const ERROR_NOMBRE = 'El nombre del cliente solo admite texto: sin números ni símbolos.';

    public const ERROR_NOMBRE_VACIO = 'Ingresa el apellido o el nombre completo del cliente.';

    /** CI o NIT: solo números, de 5 a 15 dígitos (los espacios y guiones se quitan antes de validar). */
    public const DOCUMENTO_VALIDO = '/^\d{5,15}$/';

    public const ERROR_DOCUMENTO = 'El CI/NIT debe tener solo números, de 5 a 15 dígitos.';

    public const TELEFONO_VALIDO = '/^[5-7]\d{7}$/';

    public const ERROR_TELEFONO = 'El celular debe tener 8 dígitos, de 50000000 a 79999999.';

    /** Limpia los datos del cliente escritos en el selector de una venta o un pedido, antes de validarlos. */
    public static function normalizarFormulario(Request $request): void
    {
        $nombre = $request->input('cliente_nombre');
        $documento = $request->input('cliente_documento');
        $telefono = $request->input('cliente_telefono');

        $request->merge([
            'cliente_nombre' => is_string($nombre) ? trim($nombre) : $nombre,
            'cliente_documento' => is_string($documento) ? (self::normalizarDocumento($documento) === '' ? null : self::normalizarDocumento($documento)) : $documento,
            'cliente_telefono' => is_string($telefono) ? (preg_replace('/[\s-]+/', '', $telefono) ?: null) : $telefono,
            'cliente_email' => Correo::normalizar($request->input('cliente_email')),
        ]);
    }

    /** Reglas del selector de cliente (venta directa y pedidos). */
    public static function reglasFormulario(): array
    {
        return [
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'cliente_corregir' => ['nullable', 'boolean'],
            'cliente_nombre' => ['nullable', 'required_without:cliente_id', 'string', 'min:2', 'max:150'],
            'cliente_documento' => ['nullable', 'required_without:cliente_id', 'string', 'regex:' . self::DOCUMENTO_VALIDO],
            'cliente_telefono' => ['nullable', 'regex:' . self::TELEFONO_VALIDO],
            'cliente_email' => Correo::reglas(),
        ];
    }

    public static function mensajesFormulario(): array
    {
        return [
            'cliente_id.exists' => 'El cliente seleccionado ya no existe.',
            'cliente_nombre.required_without' => self::ERROR_NOMBRE_VACIO,
            'cliente_nombre.min' => 'El nombre del cliente debe tener al menos 2 letras.',
            'cliente_documento.required_without' => 'Ingresa el CI/NIT del cliente.',
            'cliente_documento.regex' => self::ERROR_DOCUMENTO,
            'cliente_telefono.regex' => self::ERROR_TELEFONO,
            'cliente_email.email' => Correo::MENSAJE,
            'cliente_email.regex' => Correo::MENSAJE,
            'cliente_email.max' => 'El correo no puede pasar de 150 caracteres.',
        ];
    }

    /** Todo alta o cambio queda anotado, venga de Clientes, de una venta o de un pedido. */
    protected static function booted(): void
    {
        static::created(fn (self $c) => $c->anotar('registro', null, $c->nombre . ' · CI/NIT ' . $c->documento));
        static::updated(function (self $c) {
            foreach (array_intersect_key($c->getChanges(), self::CAMPOS) as $campo => $nuevo) {
                $c->anotar($campo, $c->getOriginal($campo), $nuevo);
            }
        });
    }

    private function anotar(string $campo, ?string $anterior, ?string $nuevo): void
    {
        $this->cambios()->create(['usuario_id' => auth()->id(), 'campo' => $campo, 'anterior' => $anterior,
            'nuevo' => $nuevo === null ? null : mb_substr($nuevo, 0, 255)]);
    }

    public function cambios() { return $this->hasMany(ClienteCambio::class); }

    private static function exigirNombreValido(string $nombre): void
    {
        if (!preg_match(self::NOMBRE_VALIDO, $nombre)) {
            throw ValidationException::withMessages(['cliente_nombre' => self::ERROR_NOMBRE]);
        }
    }

    /** Corrige los datos de este cliente con lo escrito en el selector de una venta o un pedido. */
    private function corregir(string $nombre, string $documento, array $datos): void
    {
        if ($nombre !== trim($this->nombre)) {
            self::exigirNombreValido($nombre);
            $this->nombre = $nombre;
        }
        if ($documento !== self::normalizarDocumento((string) $this->documento)) {
            $otro = self::query()->conDocumentoNormalizado($documento)->whereKeyNot($this->id)->first();
            if ($otro) {
                throw ValidationException::withMessages(['cliente_documento' => "Ese CI/NIT ya es de {$otro->nombre}. Elígelo en la búsqueda o corrige el número."]);
            }
            $this->documento = $documento;
        }
        $telefono = trim((string) ($datos['cliente_telefono'] ?? '')) ?: null;
        if ($telefono !== (preg_replace('/[\s-]+/', '', (string) $this->telefono) ?: null)) {
            $this->telefono = $telefono;
        }
        $email = trim((string) ($datos['cliente_email'] ?? '')) ?: null;
        if ($email !== (trim((string) $this->email) ?: null)) {
            $this->email = $email;
        }
        $this->save();
    }

    public function ventas() { return $this->hasMany(Venta::class); }

    public function pedidos() { return $this->hasMany(Pedido::class); }

    public function scopeConDocumentoNormalizado($query, string $documento)
    {
        return $query->whereRaw(
            "UPPER(REPLACE(REPLACE(documento, ' ', ''), '-', '')) = ?",
            [self::normalizarDocumento($documento)]
        );
    }

    public static function normalizarDocumento(string $documento): string
    {
        $normalizado = preg_replace('/[\s-]+/u', '', trim($documento));

        return strtoupper($normalizado ?? '');
    }

    public static function resolverDesdeFormulario(array $datos): self
    {
        $documento = self::normalizarDocumento((string) ($datos['cliente_documento'] ?? ''));
        $nombre = trim((string) ($datos['cliente_nombre'] ?? ''));

        // El selector marca "corregir" cuando se cambió algún dato del cliente elegido.
        if (!empty($datos['cliente_corregir']) && !empty($datos['cliente_id']) && $nombre !== '' && $documento !== '') {
            $cliente = self::query()->lockForUpdate()->findOrFail((int) $datos['cliente_id']);
            $cliente->corregir($nombre, $documento, $datos);

            return $cliente;
        }

        if ($documento !== '') {
            $existente = self::query()
                ->conDocumentoNormalizado($documento)
                ->lockForUpdate()
                ->first();

            if ($existente) {
                return $existente;
            }
        }

        $clienteId = (int) ($datos['cliente_id'] ?? 0);
        if ($clienteId > 0) {
            $seleccionado = self::query()->lockForUpdate()->findOrFail($clienteId);
            if ($documento === '' || self::normalizarDocumento($seleccionado->documento) === $documento) {
                return $seleccionado;
            }
        }

        $errores = [];
        if ($nombre === '') {
            $errores['cliente_nombre'] = self::ERROR_NOMBRE_VACIO;
        }
        if ($documento === '') {
            $errores['cliente_documento'] = 'Ingresa el CI/NIT del cliente.';
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
        self::exigirNombreValido($nombre);

        return self::create([
            'nombre' => $nombre,
            'documento' => $documento,
            'telefono' => trim((string) ($datos['cliente_telefono'] ?? '')) ?: null,
            'email' => trim((string) ($datos['cliente_email'] ?? '')) ?: null,
        ]);
    }

    public function scopeBuscar($q, ?string $texto)
    {
        if ($texto === null || $texto === '') {
            return $q;
        }
        $like = '%' . TextoBusqueda::normalizar($texto) . '%';
        return $q->where(fn ($w) => $w->whereRaw(TextoBusqueda::expresionSql('nombre') . ' LIKE ?', [$like])
            ->orWhereRaw(TextoBusqueda::expresionSql('documento') . ' LIKE ?', [$like])
            ->orWhereRaw(TextoBusqueda::expresionSql('telefono') . ' LIKE ?', [$like])
            ->orWhereRaw(TextoBusqueda::expresionSql('email') . ' LIKE ?', [$like]));
    }
}
