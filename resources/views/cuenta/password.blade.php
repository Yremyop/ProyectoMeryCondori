@extends('layouts.app')
@section('titulo', 'Cambiar contraseña')
@section('nav', 'cuenta')
@section('sub', 'Cuenta de ' . auth()->user()->nombre . ' · usuario ' . auth()->user()->usuario)

@section('contenido')
<div class="card cuenta-card">
  <div class="card-head"><h2>Cambiar mi contraseña</h2></div>
  <form method="POST" action="{{ route('cuenta.password.update') }}" class="card-body">
    @csrf @method('PUT')
    <div class="field">
      <label for="password_actual">Contraseña actual</label>
      <input id="password_actual" type="password" name="password_actual" autocomplete="current-password" required>
    </div>
    <div class="field">
      <label for="password">Nueva contraseña</label>
      <input id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
      <div class="hint">Mínimo 8 caracteres y distinta de la actual. Se guarda cifrada con bcrypt.</div>
    </div>
    <div class="field">
      <label for="password_confirmation">Confirmar nueva contraseña</label>
      <input id="password_confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Guardar nueva contraseña</button>
    </div>
  </form>
</div>
@endsection
