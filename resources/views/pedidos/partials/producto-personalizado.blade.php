{{-- Un producto del pedido personalizado. $i es su posición ("__i__" en la plantilla que clona app.js) y $d lo ya escrito. --}}
@php
    $campo = fn (string $n) => "productos[$i][$n]";
    $id = fn (string $n) => "pp-$i-$n";
    $tonos = \App\Models\Producto::TONOS;
    $colores = \App\Models\Producto::COLORES; // incluye "Otro"
    $partes = [
        ['color_borde', 'borde', 'Color de borde (obligatorio)', $colores, true],
        ['color_fondo', 'fondo', 'Color de fondo (opcional)', $colores, false],
        ['color', 'principal', 'Color principal (opcional)', $colores, false],
    ];
    $tamano = $d['tamano'] ?? 'Pequeño';
    if (!is_string($tamano) || !array_key_exists($tamano, \App\Models\Pedido::PRECIOS_TAMANOS)) $tamano = '';
@endphp
<div class="producto-bloque" data-producto role="group" aria-labelledby="{{ $id('titulo') }}">
  <div class="producto-bloque-head">
    <h4 id="{{ $id('titulo') }}" data-producto-titulo>Producto {{ is_numeric($i) ? $i + 1 : '' }}</h4>
    <button type="button" class="btn btn-wine btn-small" data-eliminar-producto>Eliminar</button>
  </div>

  <div class="form-row">
    <div class="field">
      <label for="{{ $id('nombre') }}">Nombre del producto</label>
      <input id="{{ $id('nombre') }}" type="text" name="{{ $campo('nombre') }}" value="{{ $d['nombre'] ?? '' }}" maxlength="150" required data-nombre>
      @error("productos.$i.nombre")<div class="field-error">{{ $message }}</div>@enderror
    </div>
    <div class="field">
      <label for="{{ $id('cantidad') }}">Cantidad</label>
      <input id="{{ $id('cantidad') }}" type="number" name="{{ $campo('cantidad') }}" value="{{ $d['cantidad'] ?? 1 }}" min="1" max="100000" required data-cantidad>
      @error("productos.$i.cantidad")<div class="field-error">{{ $message }}</div>@enderror
    </div>
  </div>

  <div class="producto-colores">
    <div class="parche-vista">
      <div class="parche" data-parche aria-hidden="true"><div class="parche-fondo"><span class="parche-motivo"></span></div></div>
      <div class="parche-nombre" data-vista-nombre></div>
      <div class="hint" data-vista-leyenda></div>
    </div>
    <div>
      @foreach ($partes as [$n, $parte, $etiqueta, $opciones, $obligatorio])
      @php $elegido = $d[$n] ?? ''; @endphp
      <div class="field" data-campo-color="{{ $parte }}">
        <label for="{{ $id($n) }}">{{ $etiqueta }}</label>
        <select id="{{ $id($n) }}" name="{{ $campo($n) }}" @if ($obligatorio) required @endif>
          <option value="">Selecciona un color</option>
          @foreach ($opciones as $c)
          <option value="{{ $c }}" data-tono="{{ $tonos[$c] ?? '' }}" {{ $elegido === $c ? 'selected' : '' }}>{{ $c }}</option>
          @endforeach
        </select>
        <div class="paleta" role="group" aria-label="Paleta: {{ $etiqueta }}">
          @foreach ($opciones as $c)
          <button type="button" class="muestra{{ $c === 'Otro' ? ' muestra-otro' : '' }}"
                  data-muestra="{{ $c }}" @isset($tonos[$c]) style="background:{{ $tonos[$c] }}" @endisset
                  title="{{ $c }}" aria-label="{{ $c }}" aria-pressed="false"></button>
          @endforeach
        </div>
        {{-- Solo con "Otro": paleta completa, selector libre y código. Se envía el hexadecimal (#RRGGBB). --}}
        @php $hex = (string) ($d[$n . '_otro'] ?? ''); @endphp
        <div class="paleta-libre" data-paleta-libre @if ($elegido !== 'Otro') hidden @endif>
          <div class="paleta" role="group" aria-label="Paleta completa: {{ $etiqueta }}">
            @foreach (\App\Models\Producto::PALETA_LIBRE as $c)
            <button type="button" class="muestra" data-hex="{{ $c }}" style="background:{{ $c }}" title="{{ $c }}" aria-label="{{ $c }}" aria-pressed="false"></button>
            @endforeach
          </div>
          <div class="paleta-libre-campos">
            <input type="color" data-color-libre value="{{ \App\Models\Producto::esHex($hex) ? strtolower($hex) : '#fb8c00' }}" aria-label="Selector de color libre: {{ $etiqueta }}" title="Elegir otro color">
            <input type="text" name="{{ $campo($n . '_otro') }}" value="{{ $hex }}" maxlength="7" pattern="#[0-9A-Fa-f]{6}" title="Código hexadecimal, por ejemplo #FB8C00"
                   placeholder="#RRGGBB" aria-label="Código hexadecimal: {{ $etiqueta }}" data-color-texto autocomplete="off" spellcheck="false"
                   @if ($elegido === 'Otro') required @else disabled @endif>
          </div>
          @if (!empty($d[$n . '_antes']))<div class="hint">Antes decía «{{ $d[$n . '_antes'] }}»: elígelo en la paleta.</div>@endif
        </div>
        @error("productos.$i.$n")<div class="field-error">{{ $message }}</div>@enderror
        @error("productos.$i.{$n}_otro")<div class="field-error">{{ $message }}</div>@enderror
      </div>
      @endforeach
    </div>
  </div>

  <div class="field">
    <label for="{{ $id('descripcion') }}">Descripción</label>
    <textarea id="{{ $id('descripcion') }}" name="{{ $campo('descripcion') }}" rows="2" maxlength="200" required>{{ $d['descripcion'] ?? '' }}</textarea>
    @error("productos.$i.descripcion")<div class="field-error">{{ $message }}</div>@enderror
  </div>
  <div class="field">
    <label for="{{ $id('tamano') }}">Tamaño y precio unitario</label>
    <select id="{{ $id('tamano') }}" name="{{ $campo('tamano') }}" required data-precio-size>
      <option value="" @selected($tamano === '')>Selecciona un tamaño</option>
      @foreach (\App\Models\Pedido::PRECIOS_TAMANOS as $t => $precio)
      <option value="{{ $t }}" data-precio="{{ $precio }}" {{ $tamano === $t ? 'selected' : '' }}>{{ $t }} — {{ $precio }} Bs</option>
      @endforeach
    </select>
    @error("productos.$i.tamano")<div class="field-error">{{ $message }}</div>@enderror
  </div>
  <div class="field">
    <label for="{{ $id('imagen') }}">Imagen de referencia (opcional)</label>
    <input id="{{ $id('imagen') }}" type="file" name="{{ $campo('imagen') }}" accept=".jpg,.jpeg,.png,.webp">
    <input type="hidden" name="{{ $campo('origen_item') }}" value="{{ $d['origen_item'] ?? '' }}">
    <div class="hint">JPG, PNG o WebP; máximo 2 MB cada una y 7 MB entre todas.{{ empty($d['origen_item']) ? '' : ' Si no eliges otra, se conserva la imagen que tenía.' }}</div>
    @error("productos.$i.imagen")<div class="field-error">{{ $message }}</div>@enderror
  </div>
  <div class="field">
    <label class="checkbox-field">
      <input id="{{ $id('catalogo') }}" type="checkbox" name="{{ $campo('catalogo') }}" value="1" @checked(!empty($d['catalogo']))>
      Guardar también en el Catálogo
    </label>
    <div class="hint">Sin marcar, el producto queda solo en este pedido; el Administrador puede publicarlo después desde Catálogo.</div>
  </div>
</div>
