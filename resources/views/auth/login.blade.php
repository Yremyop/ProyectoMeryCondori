<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Iniciar sesión · Bordados T&amp;O</title>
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
      <p>Sistema de Gestión de Ventas</p>
    </div>

    @include('partials.mensajes')

    <form method="POST" action="{{ route('login.store') }}" autocomplete="off">
      @csrf
      <div class="field">
        <label for="usuario">Usuario</label>
        <input type="text" id="usuario" name="usuario" value="{{ old('usuario') }}" placeholder="usuario" autocapitalize="none" required autofocus>
      </div>
      <div class="field">
        <label for="password">Contraseña</label>
        <input type="password" id="password" name="password" placeholder="••••••••" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block btn-lg">Ingresar al sistema</button>
    </form>

    <button type="button" class="login-olvido" data-abrir-dialogo="olvido-modal">¿Olvidaste tu contraseña?</button>

    <div class="login-note">
      Tras {{ $maxIntentos }} intentos fallidos la cuenta se bloquea {{ $bloqueoMin }} minutos.
    </div>
  </div>
</div>
<dialog class="app-dialog" id="olvido-modal" aria-labelledby="olvido-titulo">
  <div class="app-dialog-head">
    <h3 id="olvido-titulo">¿Olvidaste tu contraseña?</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  <p style="margin:0 0 14px;"><strong>Vendedor:</strong> solicita al administrador el restablecimiento de tu clave. Él te asignará una nueva contraseña para que vuelvas a ingresar.</p>
  <form method="POST" action="{{ route('password.email') }}" class="olvido-admin">
    @csrf
    <p style="margin:0 0 10px;"><strong>Administrador:</strong> escribe tu usuario y te enviaremos un enlace a tu correo de recuperación.</p>
    <div class="field">
      <label for="usuario_recuperacion">Usuario</label>
      <input type="text" id="usuario_recuperacion" name="usuario_recuperacion" placeholder="usuario" autocapitalize="none" maxlength="50" required>
    </div>
    <div class="confirm-actions">
      <button type="button" class="btn btn-outline" data-cerrar-dialogo>Cerrar</button>
      <button type="submit" class="btn btn-primary">Enviar enlace</button>
    </div>
  </form>
</dialog>
<script src="{{ asset('js/app.js') }}?v=29" defer></script>
</body>
</html>
