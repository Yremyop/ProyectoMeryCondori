<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('titulo', 'Bordados Teo') · Bordados T&amp;O</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/style.css') }}?v=48">
</head>
<body class="@yield('body-class')">
@php
    $user = auth()->user();
    $activo = trim($__env->yieldContent('nav'));
    // Cada entrada del menú aparece solo si el rol tiene el permiso "<módulo>.ver" (config/permisos.php).
    $navPrincipal = collect([
        ['dashboard',  'Dashboard',  route('dashboard'),        'dashboard',  false],
        ['clientes',   'Clientes',   route('clientes.index'),   'clientes',   false],
        ['catalogo',   'Catálogo',   route('productos.index'),  'catalogo',   false],
        ['inventario', 'Inventario', route('inventario.index'), 'inventario', $alertas['stock_bajo'] > 0],
        ['ventas',     'Ventas',     route('ventas.index'),     'ventas',     $alertas['anulaciones'] > 0],
        ['pedidos',    'Pedidos',    route('pedidos.index'),    'pedidos',    $alertas['por_vencer'] > 0 || $alertas['por_aprobar'] > 0],
    ])->filter(fn ($item) => Gate::allows($item[3] . '.ver'))->all();
    $navAdmin = collect([
        ['reportes',  'Reportes',  route('reportes.index'),  'reportes'],
        ['usuarios',  'Usuarios',  route('usuarios.index'),  'usuarios'],
    ])->filter(fn ($item) => Gate::allows($item[3] . '.ver'))->all();
@endphp
<div class="shell">

  <aside class="rail no-print" id="rail">
    <a class="rail-brand" href="{{ route('dashboard') }}">
      {{ icono('hilo', 22) }}
      <span class="rail-label">Bordados T&amp;O</span>
    </a>

    <div class="rail-user">
      <div class="rail-user-avatar">{{ iniciales($user->nombre) }}</div>
      <strong class="rail-user-name">{{ $user->nombre }}</strong>
      <span class="rail-user-usuario">{{ $user->usuario }}</span>
      <span class="rail-user-role">{{ $user->rol }}</span>
      {{-- Oculto a pedido (la ruta /cuenta/password sigue activa):
      <a class="rail-user-link{{ $activo === 'cuenta' ? ' is-active' : '' }}" href="{{ route('cuenta.password') }}">Cambiar contraseña</a>
      --}}
    </div>

    <nav class="rail-nav">
      @foreach ($navPrincipal as [$ic, $texto, $href, $clave, $conAviso])
      <a class="rail-item{{ $activo === $clave ? ' is-active' : '' }}" href="{{ $href }}" title="{{ $texto }}">
        {{ icono($ic) }}
        <span class="rail-label">{{ $texto }}</span>
        @if ($conAviso)<span class="rail-dot"></span>@endif
      </a>
      @endforeach

      @if ($navAdmin)
      <div class="rail-sep"></div>
      @foreach ($navAdmin as [$ic, $texto, $href, $clave])
      <a class="rail-item{{ $activo === $clave ? ' is-active' : '' }}" href="{{ $href }}" title="{{ $texto }}">
        {{ icono($ic) }}
        <span class="rail-label">{{ $texto }}</span>
      </a>
      @endforeach
      @endif
    </nav>

    <div class="rail-foot">
      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="rail-item" title="Cerrar sesión">
          {{ icono('salir') }}
          <span class="rail-label">Cerrar sesión</span>
        </button>
      </form>
    </div>
  </aside>

  <div class="main">
    <header class="appbar no-print">
      <button class="appbar-burger" type="button" aria-label="Contraer o expandir menú" aria-expanded="true" aria-controls="rail">{{ icono('menu', 18) }}</button>

      <div class="appbar-title"><h1>@yield('titulo', 'Bordados Teo')</h1></div>

      @if (View::hasSection('buscador-encabezado'))
      @yield('buscador-encabezado') {{-- buscador propio del módulo (Clientes, Catálogo, Inventario) --}}
      @elseif (View::hasSection('encabezado-opciones'))
      @yield('encabezado-opciones') {{-- p. ej. los tipos de reporte --}}
      @elseif (!in_array($activo, ['reportes', 'dashboard'], true))
      <form class="appbar-search" method="GET" action="{{ route('buscar') }}" role="search"
            data-live-search-form data-live-target="busqueda" data-global-search
            data-suggestions-url="{{ route('buscar.sugerencias') }}">
        {{ icono('buscar', 15) }}
        <input type="search" name="q" placeholder="Buscar cliente, producto o pedido…"
               value="{{ request('q') }}" aria-label="Buscar en el sistema"
               data-global-search-input aria-controls="appbar-search-suggestions"
               aria-autocomplete="list" aria-expanded="false">
        <kbd>Ctrl K</kbd>
        <div class="appbar-search-suggestions" id="appbar-search-suggestions"
             data-global-search-results role="listbox" aria-live="polite" hidden></div>
      </form>
      @endif

      <div class="appbar-actions">
        @if ($activo === 'clientes')
          @can('clientes.registrar')
          <button type="button" class="btn btn-primary btn-small" data-cliente-modal-open
                  aria-haspopup="dialog" aria-controls="cliente-modal">Nuevo Cliente</button>
          @endcan
        @elseif (in_array($activo, ['catalogo', 'buscar'], true))
          @if (Gate::allows('catalogo.registrar') && $activo === 'catalogo' && empty($editando))
          <button type="button" class="btn btn-primary btn-small" data-product-modal-open
                  aria-haspopup="dialog" aria-controls="producto-modal">Nuevo producto</button>
          @elseif (Gate::allows('catalogo.registrar') && $activo === 'buscar')
          <a class="btn btn-primary btn-small" href="{{ route('productos.index', ['nuevo' => 1]) }}">Nuevo producto</a>
          @endif
        @elseif ($activo === 'inventario')
          @can('inventario.registrar')
          <button type="button" class="btn btn-primary btn-small" data-inventario-ingreso-open
                  aria-haspopup="dialog" aria-controls="inventario-ingreso-modal">Ingresar productos</button>
          @endcan
        @elseif ($activo === 'ventas')
          @can('ventas.registrar')
          <a class="btn btn-primary btn-small" href="{{ route('ventas.index', ['modal_venta' => 'directa']) }}">
            {{ icono('ventas', 15) }}<span>Venta directa</span>
          </a>
          <a class="btn btn-outline btn-small" href="{{ route('ventas.index', ['modal_venta' => 'pedido']) }}">
            {{ icono('caja', 15) }}<span>Ventas por pedido</span>
          </a>
          @endcan
        @elseif ($activo === 'usuarios')
          @can('usuarios.registrar')
          <button type="button" class="btn btn-primary btn-small" data-abrir-dialogo="usuario-modal"
                  aria-haspopup="dialog" aria-controls="usuario-modal">+ Nuevo usuario</button>
          @endcan
        @elseif ($activo === 'pedidos')
          @can('pedidos.registrar')
          <a class="btn btn-primary btn-small" href="{{ route('pedidos.index', ['registrar' => 'definido']) }}">
            {{ icono('caja', 15) }}<span>Producto definido</span>
          </a>
          <a class="btn btn-outline btn-small" href="{{ route('pedidos.index', ['registrar' => 'personalizado']) }}">
            {{ icono('ventas', 15) }}<span>Producto personalizado</span>
          </a>
          @endcan
        @endif
        <div class="avatar" title="{{ $user->nombre }} · {{ $user->rol }}">{{ iniciales($user->nombre) }}</div>
      </div>
    </header>

    <main class="content">
      @hasSection('sub')
      <div class="page-head">
        <div class="sub">@yield('sub')</div>
        @hasSection('acciones')<div class="page-head-actions">@yield('acciones')</div>@endif
      </div>
      @endif

      @if (!in_array(request()->query('modal_venta'), ['directa', 'pedido'], true))
      @include('partials.mensajes', ['erroresEnFormulario' => $activo === 'clientes' && empty($editando)])
      @endif

      @yield('contenido')
    </main>
  </div>
</div>
<script src="{{ asset('js/app.js') }}?v=49" defer></script>
</body>
</html>
