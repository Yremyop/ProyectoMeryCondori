@php
    $prefijoCliente = $prefijoCliente ?? 'cliente';
    $formId = $formId ?? null;
    $clienteIdAntiguo = old('cliente_id');
    $clienteIdAntiguo = is_scalar($clienteIdAntiguo) ? (int) $clienteIdAntiguo : 0;
    $clienteSeleccionado = $clientes->firstWhere('id', $clienteIdAntiguo);
    $nombreCliente = old('cliente_nombre', $clienteSeleccionado->nombre ?? '');
    $documentoCliente = old('cliente_documento', $clienteSeleccionado->documento ?? '');
    $telefonoCliente = old('cliente_telefono', $clienteSeleccionado->telefono ?? '');
    $emailCliente = old('cliente_email', $clienteSeleccionado->email ?? '');
    $busquedaCliente = old('cliente_buscar', $clienteSeleccionado
        ? trim($clienteSeleccionado->nombre . ' — ' . $clienteSeleccionado->documento)
        : '');
    $nombreCliente = is_scalar($nombreCliente) ? $nombreCliente : '';
    $documentoCliente = is_scalar($documentoCliente) ? $documentoCliente : '';
    $telefonoCliente = is_scalar($telefonoCliente) ? $telefonoCliente : '';
    $emailCliente = is_scalar($emailCliente) ? $emailCliente : '';
    $busquedaCliente = is_scalar($busquedaCliente) ? $busquedaCliente : '';
    $idClienteFormulario = is_scalar(old('cliente_id', $clienteSeleccionado->id ?? ''))
        ? old('cliente_id', $clienteSeleccionado->id ?? '')
        : '';
@endphp
<div class="cliente-selector" data-cliente-selector>
  <div class="field cliente-selector-busqueda">
    <label for="{{ $prefijoCliente }}-buscar">Buscar por nombre o CI/NIT</label>
    <input id="{{ $prefijoCliente }}-buscar" type="search" data-cliente-search
           value="{{ $busquedaCliente }}" placeholder="Escribe nombre o CI/NIT…" autocomplete="off"
           aria-label="Buscar cliente por nombre o CI/NIT" aria-controls="{{ $prefijoCliente }}-sugerencias">
    <div id="{{ $prefijoCliente }}-sugerencias" class="cliente-sugerencias"
         data-cliente-sugerencias role="listbox" hidden>
      <p class="hint" data-cliente-sin-resultados hidden>
        No hay coincidencias. Completa nombre y CI/NIT para registrar un cliente nuevo al confirmar.
      </p>
      @foreach ($clientes as $cliente)
      <button type="button" class="cliente-sugerencia" data-cliente-opcion
              data-cliente-opcion-id="{{ $cliente->id }}"
              data-cliente-opcion-nombre="{{ $cliente->nombre }}"
              data-cliente-opcion-documento="{{ $cliente->documento }}"
              data-cliente-opcion-telefono="{{ $cliente->telefono }}"
              data-cliente-opcion-email="{{ $cliente->email }}"
              data-cliente-opcion-historial="{{ route('clientes.historial', $cliente) }}"
              role="option">
        <strong>{{ $cliente->nombre }}</strong>
        <span>CI/NIT: {{ $cliente->documento }}</span>
      </button>
      @endforeach
    </div>
    @error('cliente_id')<div class="field-error">{{ $message }}</div>@enderror
  </div>
  <input type="hidden" name="cliente_id" value="{{ $idClienteFormulario }}" data-cliente-id
         @if ($formId) form="{{ $formId }}" @endif>

  <input type="hidden" name="cliente_corregir" value="{{ is_scalar(old('cliente_corregir')) ? old('cliente_corregir') : '' }}" data-cliente-corregir
         @if ($formId) form="{{ $formId }}" @endif>
  {{-- Oculto a pedido: el recuadro de corrección. Los cambios se guardan igual y quedan en el historial. Para verlo, quitar el "hidden" de fuera. --}}
  <div hidden data-cliente-aviso>
  <div class="cliente-elegido" data-cliente-elegido hidden>
    <p data-cliente-elegido-texto aria-live="polite"></p>
    <div class="cliente-elegido-acciones">
      <button type="button" class="btn btn-outline btn-small" data-cliente-deshacer hidden>Deshacer cambios</button>
      <button type="button" class="btn btn-outline btn-small" data-cliente-quitar>Elegir otro cliente</button>
      <a class="btn btn-outline btn-small" data-cliente-historial target="_blank" rel="noopener">Ver historial</a>
    </div>
  </div>
  </div>

  <div class="form-row cliente-selector-campos">
    <div class="field">
      <label for="{{ $prefijoCliente }}-nombre">Apellido o nombre completo</label>
      <input id="{{ $prefijoCliente }}-nombre" type="text" name="cliente_nombre" minlength="2" maxlength="150"
             value="{{ $nombreCliente }}" data-cliente-nombre data-solo-texto title="Solo texto, sin números" autocomplete="name"
             @if ($formId) form="{{ $formId }}" @endif
             @if ($errors->has('cliente_nombre')) aria-invalid="true" @endif>
      @error('cliente_nombre')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="{{ $prefijoCliente }}-documento">CI / NIT</label>
      <input id="{{ $prefijoCliente }}-documento" type="text" name="cliente_documento" inputmode="numeric" minlength="5" maxlength="15" pattern="[0-9]{5,15}" title="Solo números, de 5 a 15 dígitos"
             value="{{ $documentoCliente }}" data-cliente-documento autocomplete="off"
             @if ($formId) form="{{ $formId }}" @endif
             @if ($errors->has('cliente_documento')) aria-invalid="true" @endif>
      @error('cliente_documento')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="{{ $prefijoCliente }}-telefono">Celular</label>
      <input id="{{ $prefijoCliente }}-telefono" type="tel" name="cliente_telefono" maxlength="9" pattern="[5-7][0-9]{3}[ \-]?[0-9]{4}" title="8 dígitos, de 50000000 a 79999999"
             value="{{ $telefonoCliente }}" data-cliente-telefono inputmode="tel" placeholder="70000000"
             @if ($formId) form="{{ $formId }}" @endif
             @if ($errors->has('cliente_telefono')) aria-invalid="true" @endif>
      @error('cliente_telefono')<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="{{ $prefijoCliente }}-email">Email</label>
      <input id="{{ $prefijoCliente }}-email" type="text" name="cliente_email" maxlength="150" pattern="{{ \App\Support\Correo::PATRON_HTML }}" title="Un correo como nombre@gmail.com: con @, sin espacios y con un dominio como .com o .bo"
             value="{{ $emailCliente }}" data-cliente-email inputmode="email" autocomplete="email"
             @if ($formId) form="{{ $formId }}" @endif
             @if ($errors->has('cliente_email')) aria-invalid="true" @endif>
      @error('cliente_email')<div class="field-error">{{ $message }}</div>@enderror
    </div>
  </div>
</div>
