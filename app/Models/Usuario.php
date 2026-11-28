<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    protected $table = 'usuarios';

    public const UPDATED_AT = null;
    /** Roles activos. Ver config/permisos.php para habilitar otro. */
    public const ROLES = ['Administrador', 'Vendedor'];

    protected $fillable = ['nombre', 'usuario', 'password', 'rol', 'estado'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    // La tabla original no tiene remember_token.
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function esAdmin(): bool
    {
        return $this->rol === 'Administrador';
    }

    /** Una cuenta con un rol que ya no está activo no puede operar aunque su estado sea Activo. */
    public function activo(): bool
    {
        return $this->estado === 'Activo' && in_array($this->rol, self::ROLES, true);
    }
}
