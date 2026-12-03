<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Restablecer contraseña · Bordados T&amp;O</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/style.css') }}?v=32">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-brand">
      {{ icono('hilo', 34) }}
      <h1>Bordados T&amp;O</h1>
      <p>Restablecer contraseña</p>
    </div>

    @include('partials.mensajes')

    <form method="POST" action="{{ route('password.update') }}" autocomplete="off">
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">
      <div class="field">
        <label for="usuario">Usuario</label>
        <input type="text" id="usuario" name="usuario" value="{{ old('usuario', $usuario) }}" autocapitalize="none" maxlength="50" required @if ($usuario === '') autofocus @else readonly @endif>
      </div>
      <div class="field">
        <label for="password">Nueva contraseña</label>
        <input type="password" id="password" name="password" minlength="8" required @if ($usuario !== '') autofocus @endif
               @if ($errors->has('password')) aria-invalid="true" @endif>
        <div class="hint">Mínimo 8 caracteres. Se guarda cifrada con bcrypt.</div>
        @error('password')<div class="field-error">{{ $message }}</div>@enderror
      </div>
      <div class="field">
        <label for="password_confirmation">Confirmar nueva contraseña</label>
        <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block btn-lg">Guardar nueva contraseña</button>
    </form>

    <a class="login-olvido" href="{{ route('login') }}">Volver al inicio de sesión</a>
  </div>
</div>
</body>
</html>
