<?php

namespace App\Models;

use App\Support\TextoBusqueda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Cliente extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['nombre', 'documento', 'telefono', 'email'];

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

        $nombre = trim((string) ($datos['cliente_nombre'] ?? ''));
        $errores = [];
        if ($nombre === '') {
            $errores['cliente_nombre'] = 'Ingresa el nombre completo del cliente.';
        }
        if ($documento === '') {
            $errores['cliente_documento'] = 'Ingresa el CI/NIT del cliente.';
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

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
