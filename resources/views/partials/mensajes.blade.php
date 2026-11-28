{{-- @once: los modales de ventas incluyen este parcial y el layout también; solo debe salir un diálogo. --}}
@once
@php
    $erroresDeCliente = ['cliente_nombre', 'cliente_documento', 'cliente_telefono', 'cliente_email'];
    $erroresSoloDeCliente = $errors->any()
        && count(array_diff($errors->getBag('default')->keys(), $erroresDeCliente)) === 0;
@endphp
@if (session('ok') || session('error') || ($errors->any() && empty($erroresEnFormulario) && !$erroresSoloDeCliente))
<dialog class="app-dialog feedback-dialog" aria-labelledby="feedback-modal-title"
        data-feedback-modal data-open-on-load>
  <div class="app-dialog-head">
    <h3 id="feedback-modal-title">Observación</h3>
    <button type="button" class="app-dialog-close" data-feedback-close
            aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  @if (session('ok'))
  <div class="alert alert-ok">{{ icono('check', 16) }}<span>{{ session('ok') }}</span></div>
  @endif
  @if (session('error'))
  <div class="alert alert-error">{{ icono('alerta', 16) }}<span>{{ session('error') }}</span></div>
  @endif
  @if ($errors->any() && empty($erroresEnFormulario) && !$erroresSoloDeCliente)
  <div class="alert alert-error">{{ icono('alerta', 16) }}<span>@foreach ($errors->all() as $e){{ $e }}@if (!$loop->last)<br>@endif @endforeach</span></div>
  @endif
  <div class="confirm-actions">
    <button type="button" class="btn btn-primary" data-feedback-close>Entendido</button>
  </div>
</dialog>
@endif

@endonce
