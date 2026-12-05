<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClienteCambio extends Model
{
    protected $table = 'cliente_cambios';

    public const UPDATED_AT = null;

    protected $fillable = ['cliente_id', 'usuario_id', 'campo', 'anterior', 'nuevo'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function usuario() { return $this->belongsTo(Usuario::class); }
}
