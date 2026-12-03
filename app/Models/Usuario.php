<?php

namespace App\Models;

use App\Notifications\RestablecerPassword;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use Notifiable;

    protected $table = 'usuarios';

    public const UPDATED_AT = null;
    /** Roles activos. Ver config/permisos.php para habilitar otro. */
    public const ROLES = ['Administrador', 'Vendedor'];

    protected $fillable = ['nombre', 'usuario', 'password', 'rol', 'estado', 'correo_recuperacion', 'celular_recuperacion'];

    protected $hidden = ['password', 'correo_recuperacion', 'celular_recuperacion'];

    /** Recupera por correo toda cuenta activa que tenga uno (obligatorio en administradores, opcional en el resto). */
    public function puedeRecuperarPorCorreo(): bool
    {
        return $this->activo() && filled($this->correo_recuperacion);
    }

    // El restablecimiento usa el correo de recuperación (el acceso sigue siendo por nombre de usuario).
    public function getEmailForPasswordReset(): string
    {
        return (string) $this->correo_recuperacion;
    }

    public function routeNotificationForMail(): ?string
    {
        return $this->correo_recuperacion;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new RestablecerPassword($token));
    }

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
