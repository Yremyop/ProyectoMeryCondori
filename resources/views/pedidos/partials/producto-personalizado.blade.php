{{-- Un producto del pedido personalizado. $i es su posición ("__i__" en la plantilla que clona app.js) y $d lo ya escrito. --}}
@php
    $campo = fn (string $n) => "productos[$i][$n]";
    $id = fn (string $n) => "pp-$i-$n";
    $tonos = \App\Models\Producto::TONOS;
    $colores = \App\Models\Producto::COLORES; // incluye "Otro"
    $partes = [
        ['color', 'principal', 'Color principal (el que predomina)', $colores],
        ['color_fondo', 'fondo', 'Color de fondo', $colores],
        ['color_borde', 'borde', 'Color de borde', [...$colores, \App\Models\Pedido::SIN_BORDE]],
    ];
    $tamano = $d['tamano'] ?? 'Pequeño';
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
      @foreach ($partes as [$n, $parte, $etiqueta, $opciones])
      @php $elegido = $d[$n] ?? ''; @endphp
      <div class="field" data-campo-color="{{ $parte }}">
        <label for="{{ $id($n) }}">{{ $etiqueta }}</label>
        <select id="{{ $id($n) }}" name="{{ $campo($n) }}" required>
          <option value="">Selecciona un color</option>
          @foreach ($opciones as $c)
          <option value="{{ $c }}" data-tono="{{ $tonos[$c] ?? '' }}" {{ $elegido === $c ? 'selected' : '' }}>{{ $c }}</option>
          @endforeach
        </select>
        <div class="paleta" role="group" aria-label="Paleta: {{ $etiqueta }}">
          @foreach ($opciones as $c)
          <button type="button" class="muestra{{ $c === 'Otro' ? ' muestra-otro' : ($c === \App\Models\Pedido::SIN_BORDE ? ' muestra-sin' : '') }}"
                  data-muestra="{{ $c }}" @isset($tonos[$c]) style="background:{{ $tonos[$c] }}" @endisset
                  title="{{ $c }}" aria-label="{{ $c }}" aria-pressed="false"></button>
          @endforeach
        </div>
        <input type="text" name="{{ $campo($n . '_otro') }}" value="{{ $d[$n . '_otro'] ?? '' }}" maxlength="40"
               placeholder="Especificar color..." aria-label="Especificar: {{ $etiqueta }}" data-color-texto
               @if ($elegido === 'Otro') required @else hidden @endif>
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
      @foreach (['Pequeño' => 5, 'Mediano' => 7, 'Grande' => 10, 'Otro' => 0] as $t => $precio)
      <option value="{{ $t }}" data-precio="{{ $precio }}" {{ $tamano === $t ? 'selected' : '' }}>{{ $t }} — {{ $precio ? $precio . ' Bs' : 'definir precio' }}</option>
      @endforeach
    </select>
  </div>
  <div class="field" data-precio-otro @if ($tamano !== 'Otro') hidden @endif>
    <label for="{{ $id('precio_otro') }}">Precio manual (Bs)</label>
    <input id="{{ $id('precio_otro') }}" type="number" name="{{ $campo('precio_otro') }}" value="{{ $d['precio_otro'] ?? '' }}" min="0.01" max="99999999" step="0.01">
    @error("productos.$i.precio_otro")<div class="field-error">{{ $message }}</div>@enderror
  </div>
  <div class="field">
    <label for="{{ $id('imagen') }}">Imagen de referencia (opcional)</label>
    <input id="{{ $id('imagen') }}" type="file" name="{{ $campo('imagen') }}" accept=".jpg,.jpeg,.png,.webp">
    <input type="hidden" name="{{ $campo('origen_item') }}" value="{{ $d['origen_item'] ?? '' }}">
    <div class="hint">JPG, PNG o WebP; máximo 2 MB cada una y 7 MB entre todas.{{ empty($d['origen_item']) ? '' : ' Si no eliges otra, se conserva la imagen que tenía.' }}</div>
    @error("productos.$i.imagen")<div class="field-error">{{ $message }}</div>@enderror
  </div>
</div>
