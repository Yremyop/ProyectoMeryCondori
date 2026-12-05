<div data-pago-mixto-campos="{{ $selectId }}" hidden>
  <div class="form-row">
    <div class="field">
      <label for="{{ $selectId }}-digital"><span data-pago-digital-etiqueta>QR</span> (Bs)</label>
      <input id="{{ $selectId }}-digital" type="number" name="{{ $campoDigital }}" min="0.01" step="0.01"
             value="{{ old($campoDigital) }}" data-pago-digital>
    </div>
    <div class="field">
      <label for="{{ $selectId }}-efectivo">Efectivo (Bs)</label>
      <input id="{{ $selectId }}-efectivo" type="number" name="{{ $campoEfectivo }}" min="0.01" step="0.01"
             value="{{ old($campoEfectivo) }}" data-pago-efectivo>
    </div>
  </div>
  <div class="hint">La suma de ambos montos debe coincidir exactamente con el monto del pago.</div>
</div>
