{{-- Cambio de precio (solo Administrador). La acción y la etiqueta las pone el botón con data-abrir-dialogo="precio-modal". --}}
@can('catalogo.editar')
<dialog class="app-dialog" id="precio-modal" aria-labelledby="precio-titulo">
  <div class="app-dialog-head">
    <h3 id="precio-titulo">Cambiar precio</h3>
    <button type="button" class="app-dialog-close" data-cerrar-dialogo aria-label="Cerrar ventana" title="Cerrar">&times;</button>
  </div>
  <form method="POST" action="">
    @csrf
    <p class="hint" style="margin:0 0 12px;"><strong data-dialogo-etiqueta></strong></p>
    <div class="field">
      <label for="precio-nuevo">Precio nuevo (Bs)</label>
      <input id="precio-nuevo" type="number" name="precio" min="0.01" max="99999999" step="0.01" required>
    </div>
    <p class="hint" style="margin:0 0 12px;">Queda registrado con tu usuario y la fecha. Las ventas y pedidos ya registrados conservan su precio.</p>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary btn-block">Guardar precio</button>
    </div>
  </form>
</dialog>
@endcan
