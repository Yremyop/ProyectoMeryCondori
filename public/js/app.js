/**
 * assets/app.js
 * Comportamientos de interfaz. Va en un archivo externo porque la CSP
 * del sistema usa script-src 'self' y bloquea scripts y handlers inline.
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    initRail();
    initLiveSearchForms();
    initGlobalSearchSuggestions();
    initClienteSelectors();
    initClientModal();
    initConfirm();
    initProductModal();
    initPedidoModal();
    initPedidoDefinido();
    initSoloTexto();
    initDirectSaleModal();
    initVentaModalCompletion();
    initPedidoSaleModal();
    initResumenCobro();
    initFormasPagoMixtas();
    initInventoryIngress();
    initColorOtro();
    initSearchShortcut();
    initPrint();
    initAutoSubmit();
    initAutoPrint();
    initFiltroSelect();
    initProductoBasePedido();
    initPedidoPersonalizado();
    initDialogosPorAtributo(); // antes que el aviso: así los mensajes quedan por encima de la ventana reabierta
    initNuevoUsuario();
    initVerClave();
    initFeedbackModal();
    initSemanasDelMes();
    initCargaNavegacion(); // al final: así ve si otro comportamiento ya canceló el clic o el envío
  });

  /* ---------- Sensación de velocidad al cambiar de página ----------
   * Al hacer clic en un enlace o enviar un formulario, la respuesta se ve al instante:
   * barra de progreso arriba, menú y título actualizados, skeleton si la página tarda
   * y spinner en el botón que envió (que además evita el doble envío). */
  var carga = { activa: false, temporizadorSkeleton: null, temporizadorSeguridad: null, original: null };

  function barraProgreso() {
    var barra = document.querySelector('.nav-progress');
    if (!barra) {
      barra = document.createElement('div');
      barra.className = 'nav-progress no-print';
      barra.setAttribute('aria-hidden', 'true');
      document.body.appendChild(barra);
    }
    return barra;
  }

  function iniciarCarga() {
    if (carga.activa) return;
    carga.activa = true;
    var barra = barraProgreso();
    barra.classList.remove('is-done');
    void barra.offsetWidth; // reinicia la animación si se usa dos veces en la misma página
    barra.classList.add('is-active');
    document.documentElement.setAttribute('aria-busy', 'true');
    // Si nada reemplaza la página (descarga no detectada, servidor caído), se limpia sola.
    carga.temporizadorSeguridad = window.setTimeout(terminarCarga, 15000);
  }

  function terminarCarga() {
    window.clearTimeout(carga.temporizadorSkeleton);
    window.clearTimeout(carga.temporizadorSeguridad);
    carga.activa = false;
    document.documentElement.removeAttribute('aria-busy');
    var barra = document.querySelector('.nav-progress');
    if (barra && barra.classList.contains('is-active')) {
      barra.classList.add('is-done');
      window.setTimeout(function () { barra.classList.remove('is-active', 'is-done'); }, 300);
    }
    var content = document.querySelector('.content');
    if (content) content.classList.remove('is-loading');
    var skeleton = document.querySelector('.page-skeleton');
    if (skeleton) skeleton.remove();
    Array.prototype.forEach.call(document.querySelectorAll('.btn.is-loading, .rail-item.is-loading'), function (b) {
      b.classList.remove('is-loading');
      b.removeAttribute('aria-disabled');
    });
    Array.prototype.forEach.call(document.querySelectorAll('form[data-enviando]'), function (f) {
      f.removeAttribute('data-enviando');
    });
    if (carga.original) {
      Array.prototype.forEach.call(document.querySelectorAll('.rail-item'), function (item) {
        item.classList.toggle('is-active', carga.original.activos.indexOf(item) !== -1);
      });
      var h1 = document.querySelector('.appbar-title h1');
      if (h1) h1.textContent = carga.original.titulo;
      document.title = carga.original.tituloDocumento;
      carga.original = null;
    }
  }

  function crearSkeleton() {
    var s = document.createElement('div');
    s.className = 'page-skeleton';
    s.setAttribute('role', 'status');
    s.innerHTML =
      '<span class="sr-only">Cargando…</span>' +
      '<div class="sk-row">' + new Array(5).join('<div class="sk sk-stat"></div>') + '</div>' +
      '<div class="sk-card">' +
        '<div class="sk sk-line sk-w40"></div>' +
        new Array(7).join('<div class="sk sk-line"></div>') +
        '<div class="sk sk-line sk-w60"></div>' +
      '</div>';
    return s;
  }

  function mostrarSkeleton() {
    var content = document.querySelector('.content');
    if (!content || content.querySelector('.page-skeleton')) return;
    content.appendChild(crearSkeleton());
    content.classList.add('is-loading');
    window.scrollTo(0, 0);
  }

  function esDescarga(url) {
    return /\.(pdf|csv|xlsx?)$/i.test(url.pathname) || url.searchParams.has('export');
  }

  function initCargaNavegacion() {
    document.addEventListener('click', function (event) {
      if (event.defaultPrevented || event.button !== 0 ||
          event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      var enlace = event.target.closest('a[href]');
      if (!enlace || enlace.hasAttribute('download') || enlace.hasAttribute('data-sin-carga')) return;
      if (enlace.target && enlace.target !== '_self') return;
      var url = new URL(enlace.href, window.location.href);
      if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol) || esDescarga(url)) return;
      var actual = window.location;
      if (url.pathname === actual.pathname && url.search === actual.search && url.hash) return; // ancla en la misma página

      // Guarda el estado para restaurarlo si el usuario vuelve atrás (caché del navegador).
      var h1 = document.querySelector('.appbar-title h1');
      carga.original = {
        activos: Array.prototype.filter.call(document.querySelectorAll('.rail-item'), function (i) {
          return i.classList.contains('is-active');
        }),
        titulo: h1 ? h1.textContent : '',
        tituloDocumento: document.title
      };
      iniciarCarga();

      var itemMenu = enlace.closest('.rail-item');
      if (itemMenu) {
        Array.prototype.forEach.call(document.querySelectorAll('.rail-item.is-active'), function (i) {
          i.classList.remove('is-active');
        });
        itemMenu.classList.add('is-active', 'is-loading');
        var etiqueta = itemMenu.querySelector('.rail-label');
        if (h1 && etiqueta) h1.textContent = etiqueta.textContent.trim();
      }
      // Otra página (no un filtro, modal o paginación de la misma): skeleton si tarda.
      if (itemMenu || url.pathname !== actual.pathname) {
        carga.temporizadorSkeleton = window.setTimeout(mostrarSkeleton, 150);
      }
    });

    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (form.hasAttribute('data-enviando')) { // segundo clic mientras se envía: se ignora
        event.preventDefault();
        return;
      }
      if (event.defaultPrevented || form.hasAttribute('data-sin-carga')) return;
      if ((form.getAttribute('method') || '').toLowerCase() === 'dialog') return;
      if (form.target && form.target !== '_self') return;
      var boton = event.submitter;
      if (boton && boton.name === 'export') return; // descarga: la página no cambia
      var url = new URL((boton && boton.getAttribute('formaction')) || form.action, window.location.href);
      if (esDescarga(url)) return;

      form.setAttribute('data-enviando', '');
      iniciarCarga();
      if (boton && boton.classList.contains('btn')) {
        // No se usa "disabled": el navegador quitaría el name/value del botón del envío.
        boton.classList.add('is-loading');
        boton.setAttribute('aria-disabled', 'true');
      }
    });

    // Volver atrás con el botón del navegador muestra la página guardada: se deja como estaba.
    window.addEventListener('pageshow', function (event) {
      if (event.persisted) terminarCarga();
    });
  }

  /* Reporte semanal: al cambiar el mes, rehace "Semana 1..5" con sus fechas (bloques de 7 días). */
  function initFormasPagoMixtas() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-pago-mixto-select]'), function (select) {
      var campos = document.querySelector('[data-pago-mixto-campos="' + select.id + '"]');
      if (!campos) return;
      var digital = campos.querySelector('[data-pago-digital]');
      var efectivo = campos.querySelector('[data-pago-efectivo]');
      var etiquetaDigital = campos.querySelector('[data-pago-digital-etiqueta]');
      var formulario = select.form;

      function montoEsperado() {
        var resumenPedido = formulario.querySelector('[data-resumen-saldo]');
        if (resumenPedido) {
          var saldoTexto = resumenPedido.textContent.replace(/[^\d.,-]/g, '').replace(',', '.');
          return parseFloat(saldoTexto) || 0;
        }
        var totalVenta = formulario.querySelector('[data-venta-total]');
        if (totalVenta) {
          var totalTexto = totalVenta.textContent.replace(/[^\d.,-]/g, '').replace(',', '.');
          return parseFloat(totalTexto) || 0;
        }
        var adelanto = formulario.querySelector('[name="adelanto"]');
        return adelanto ? (parseFloat(adelanto.value) || 0) : 0;
      }

      function actualizar() {
        var opcion = select.selectedOptions[0];
        var mixto = opcion && opcion.getAttribute('data-pago-mixto') === 'true';
        var requiereDesglose = Boolean(mixto && montoEsperado() > 0);
        campos.hidden = !mixto;
        digital.required = requiereDesglose;
        efectivo.required = requiereDesglose;
        digital.disabled = !requiereDesglose;
        efectivo.disabled = !requiereDesglose;
        if (mixto && etiquetaDigital) {
          etiquetaDigital.textContent = opcion.getAttribute('data-pago-digital-etiqueta') || 'QR';
        }
      }

      select.addEventListener('change', actualizar);
      formulario.addEventListener('input', actualizar);
      formulario.addEventListener('change', actualizar);
      actualizar();
    });
  }

  function initSemanasDelMes() {
    Array.prototype.forEach.call(document.querySelectorAll('select[data-mes-semanas]'), function (mes) {
      var semana = mes.form && mes.form.querySelector('select[data-semanas]');
      if (!semana) return;
      mes.addEventListener('change', function () {
        var partes = mes.value.split('-');
        var dias = new Date(+partes[0], +partes[1], 0).getDate();
        var elegida = +semana.value || 1;
        var dd = function (n) { return (n < 10 ? '0' : '') + n + '/' + partes[1]; };
        semana.innerHTML = '';
        for (var n = 1; n <= Math.ceil(dias / 7); n++) {
          var inicio = (n - 1) * 7 + 1;
          semana.add(new Option('Semana ' + n + ' (' + dd(inicio) + ' al ' + dd(Math.min(inicio + 6, dias)) + ')', n));
        }
        semana.value = Math.min(elegida, semana.options.length);
      });
    });
  }

  /* Navegación lateral: colapsable en escritorio y desplegable en móvil */
  function initRail() {
    var rail = document.getElementById('rail');
    var burger = document.querySelector('.appbar-burger');
    if (!rail || !burger) return;

    var shell = rail.closest('.shell');
    var backdrop = null;
    if (window.innerWidth <= 900) burger.setAttribute('aria-expanded', 'false');

    function close() {
      rail.classList.remove('is-open');
      if (shell) shell.classList.remove('is-rail-collapsed');
      if (backdrop) {
        backdrop.remove();
        backdrop = null;
      }
      burger.setAttribute('aria-expanded', String(window.innerWidth > 900));
    }

    function open() {
      rail.classList.add('is-open');
      burger.setAttribute('aria-expanded', 'true');
      backdrop = document.createElement('div');
      backdrop.className = 'rail-backdrop no-print';
      backdrop.addEventListener('click', close);
      document.body.appendChild(backdrop);
    }

    burger.addEventListener('click', function () {
      if (window.innerWidth > 900) {
        if (shell) shell.classList.toggle('is-rail-collapsed');
        burger.setAttribute('aria-expanded', String(!shell || !shell.classList.contains('is-rail-collapsed')));
        return;
      }

      if (rail.classList.contains('is-open')) { close(); } else { open(); }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        if (window.innerWidth > 900) {
          if (shell) shell.classList.remove('is-rail-collapsed');
          burger.setAttribute('aria-expanded', 'true');
        } else {
          close();
        }
      }
    });

    window.addEventListener('resize', function () {
      if (window.innerWidth > 900) {
        rail.classList.remove('is-open');
        if (backdrop) {
          backdrop.remove();
          backdrop = null;
        }
        burger.setAttribute('aria-expanded', String(!shell || !shell.classList.contains('is-rail-collapsed')));
      } else {
        close();
      }
    });
  }

  function buscarResultados(root, nombre) {
    var elementos = root.querySelectorAll('[data-live-results]');
    for (var i = 0; i < elementos.length; i += 1) {
      if (elementos[i].getAttribute('data-live-results') === nombre) return elementos[i];
    }
    return null;
  }

  function crearUrlFormulario(form) {
    var url = new URL(form.action, window.location.href);
    var parametros = new URLSearchParams();
    new FormData(form).forEach(function (valor, nombre) {
      if (typeof valor === 'string' && valor !== '') parametros.append(nombre, valor);
    });
    url.search = parametros.toString();
    return url;
  }

  function normalizarBusqueda(texto) {
    var valor = String(texto || '');
    if (typeof valor.normalize === 'function') valor = valor.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    return valor.toLowerCase();
  }

  /* Campos de nombre (data-solo-texto): los números no llegan a escribirse. El servidor lo vuelve a comprobar. */
  function initSoloTexto() {
    document.addEventListener('input', function (event) {
      var campo = event.target;
      if (!campo.matches || !campo.matches('[data-solo-texto]') || !/\d/.test(campo.value)) return;
      var cursor = campo.value.slice(0, campo.selectionStart).replace(/\d/g, '').length;
      campo.value = campo.value.replace(/\d/g, '');
      campo.setSelectionRange(cursor, cursor);
    }, true); // en captura: antes de que otros lean el valor
  }

  function initClienteSelectors() {
    var selectores = document.querySelectorAll('[data-cliente-selector]');
    Array.prototype.forEach.call(selectores, function (selector) {
      var busqueda = selector.querySelector('[data-cliente-search]');
      var sugerencias = selector.querySelector('[data-cliente-sugerencias]');
      var sinResultados = selector.querySelector('[data-cliente-sin-resultados]');
      var clienteId = selector.querySelector('[data-cliente-id]');
      var nombre = selector.querySelector('[data-cliente-nombre]');
      var documento = selector.querySelector('[data-cliente-documento]');
      var telefono = selector.querySelector('[data-cliente-telefono]');
      var email = selector.querySelector('[data-cliente-email]');
      var opciones = selector.querySelectorAll('[data-cliente-opcion]');
      if (!busqueda || !sugerencias || !clienteId || !nombre || !documento) return;

      function normalizarDocumento(texto) {
        return normalizarBusqueda(texto).replace(/[\s-]+/g, '');
      }

      var panel = selector.querySelector('[data-cliente-elegido]');
      var corregir = selector.querySelector('[data-cliente-corregir]');
      var campos = [[nombre, 'nombre', 'Nombre'], [documento, 'documento', 'CI/NIT'], [telefono, 'telefono', 'Celular'], [email, 'email', 'Email']]
        .filter(function (c) { return c[0]; });

      function opcionElegida() {
        return clienteId.value ? selector.querySelector('[data-cliente-opcion-id="' + clienteId.value + '"]') : null;
      }

      // Con un cliente elegido: dice qué se va a corregir y ofrece deshacer, elegir otro o ver su historial.
      function mostrarElegido() {
        var opcion = opcionElegida();
        panel.hidden = !opcion;
        if (!opcion) { corregir.value = ''; return; }
        var distintos = campos.filter(function (c) {
          return c[0].value.trim() !== (opcion.getAttribute('data-cliente-opcion-' + c[1]) || '').trim();
        }).map(function (c) {
          return c[2] + ': «' + (opcion.getAttribute('data-cliente-opcion-' + c[1]) || 'vacío') + '» → «' + (c[0].value.trim() || 'vacío') + '»';
        });
        corregir.value = distintos.length ? '1' : '';
        panel.classList.toggle('is-cambiado', distintos.length > 0);
        selector.querySelector('[data-cliente-elegido-texto]').textContent = distintos.length
          ? 'Se corregirá este cliente al guardar (queda en su historial). ' + distintos.join(' · ')
          : 'Cliente elegido. Si algún dato está mal, corrígelo en estos campos y se guardará con la operación.';
        selector.querySelector('[data-cliente-deshacer]').hidden = !distintos.length;
        selector.querySelector('[data-cliente-historial]').href = opcion.getAttribute('data-cliente-opcion-historial');
      }

      function rellenar(opcion) {
        campos.forEach(function (c) { c[0].value = opcion.getAttribute('data-cliente-opcion-' + c[1]) || ''; });
      }

      campos.forEach(function (c) { c[0].addEventListener('input', mostrarElegido); });
      selector.querySelector('[data-cliente-deshacer]').addEventListener('click', function () {
        rellenar(opcionElegida());
        mostrarElegido();
      });
      selector.querySelector('[data-cliente-quitar]').addEventListener('click', function (event) {
        event.stopPropagation();
        clienteId.value = '';
        busqueda.value = '';
        campos.forEach(function (c) { c[0].value = ''; });
        mostrarElegido();
        busqueda.focus();
      });

      function filtrar(actualizarCampos) {
        var termino = busqueda.value.trim();
        var terminoNormalizado = normalizarBusqueda(termino);
        var documentoNormalizado = normalizarDocumento(termino);
        var esDocumento = /^[\d\s-]+$/.test(termino);
        var coincidencias = 0;

        if (actualizarCampos) {
          if (clienteId.value) {
            nombre.value = '';
            documento.value = '';
            if (telefono) telefono.value = '';
            if (email) email.value = '';
          }
          clienteId.value = '';
        }

        if (!terminoNormalizado) {
          sugerencias.hidden = true;
          if (sinResultados) sinResultados.hidden = true;
          Array.prototype.forEach.call(opciones, function (opcion) {
            opcion.hidden = true;
          });
          return;
        }

        Array.prototype.forEach.call(opciones, function (opcion) {
          var nombreNormalizado = normalizarBusqueda(opcion.getAttribute('data-cliente-opcion-nombre'));
          var documentoOpcion = normalizarDocumento(opcion.getAttribute('data-cliente-opcion-documento'));
          var coincide = nombreNormalizado.indexOf(terminoNormalizado) !== -1
            || (documentoNormalizado && documentoOpcion.indexOf(documentoNormalizado) !== -1);
          opcion.hidden = !coincide;
          if (coincide) coincidencias += 1;
        });

        sugerencias.hidden = false;
        if (sinResultados) sinResultados.hidden = coincidencias > 0;
        if (actualizarCampos) {
          if (esDocumento) {
            nombre.value = '';
            documento.value = termino;
          } else {
            nombre.value = termino.replace(/\d/g, '');
            documento.value = '';
          }
          mostrarElegido();
        }
      }

      busqueda.addEventListener('input', function () {
        filtrar(true);
      });

      busqueda.addEventListener('keydown', function (event) {
        if (event.key === 'ArrowDown' && !sugerencias.hidden) {
          var primeraOpcion = sugerencias.querySelector('[data-cliente-opcion]:not([hidden])');
          if (primeraOpcion) {
            event.preventDefault();
            primeraOpcion.focus();
          }
        }
      });

      sugerencias.addEventListener('click', function (event) {
        var opcion = event.target.closest('[data-cliente-opcion]');
        if (!opcion) return;

        clienteId.value = opcion.getAttribute('data-cliente-opcion-id');
        rellenar(opcion);
        busqueda.value = nombre.value + (documento.value ? ' — ' + documento.value : '');
        sugerencias.hidden = true;
        if (sinResultados) sinResultados.hidden = true;
        mostrarElegido();
      });

      document.addEventListener('click', function (event) {
        if (!selector.contains(event.target)) sugerencias.hidden = true;
      });

      if (busqueda.value.trim() && !clienteId.value) filtrar(false);
      mostrarElegido();
    });
  }

  function initLiveSearchForms() {
    var forms = document.querySelectorAll('form[data-live-search-form]');
    Array.prototype.forEach.call(forms, function (form) {
      var nombreResultado = form.getAttribute('data-live-target');
      var resultado = buscarResultados(document, nombreResultado);
      if (!nombreResultado || !resultado) return;

      var temporizador = null;
      var secuencia = 0;
      var controlador = null;

      function invalidarSolicitud() {
        secuencia += 1;
        if (controlador) controlador.abort();
        controlador = null;
        if (resultado) resultado.removeAttribute('aria-busy');
        return secuencia;
      }

      function actualizar(url, idSolicitud) {
        var id = typeof idSolicitud === 'number' ? idSolicitud : invalidarSolicitud();
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        controlador = controller;
        resultado.setAttribute('aria-busy', 'true');

        var opciones = { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } };
        if (controller) opciones.signal = controller.signal;

        fetch(url.href, opciones)
          .then(function (response) {
            if (!response.ok) throw new Error('La búsqueda respondió con estado ' + response.status);
            return response.text();
          })
          .then(function (html) {
            if (id !== secuencia) return;
            var documento = new DOMParser().parseFromString(html, 'text/html');
            var nuevoResultado = buscarResultados(documento, nombreResultado);
            if (!nuevoResultado) {
              window.location.assign(url.href);
              return;
            }
            var subtituloActual = document.querySelector('[data-live-page-subtitle]');
            var subtituloNuevo = documento.querySelector('[data-live-page-subtitle]');
            if (subtituloActual && subtituloNuevo) subtituloActual.textContent = subtituloNuevo.textContent;
            resultado.replaceWith(nuevoResultado);
            resultado = nuevoResultado;
            window.history.replaceState(null, '', url.pathname + url.search + url.hash);
            enlazarPaginacion();
          })
          .catch(function (error) {
            if (error.name === 'AbortError' || id !== secuencia) return;
            window.location.assign(url.href);
          })
          .finally(function () {
            if (id === secuencia && resultado) resultado.removeAttribute('aria-busy');
          });
      }

      function enviarAhora(url) {
        window.clearTimeout(temporizador);
        temporizador = null;
        var id = invalidarSolicitud();
        actualizar(url || crearUrlFormulario(form), id);
      }

      function enlazarPaginacion() {
        resultado.addEventListener('click', function (event) {
          var enlace = event.target.closest('.pagination a');
          if (!enlace) return;
          var url = new URL(enlace.href, window.location.href);
          if (url.origin !== window.location.origin) return;
          event.preventDefault();
          enviarAhora(url);
        });
      }

      form.addEventListener('input', function (event) {
        if (!event.target.matches('input[type="search"], input[type="text"]')) return;
        var clearLink = form.querySelector('[data-live-clear]');
        if (clearLink) clearLink.hidden = event.target.value.trim() === '';
        window.clearTimeout(temporizador);
        var id = invalidarSolicitud();
        temporizador = window.setTimeout(function () {
          temporizador = null;
          actualizar(crearUrlFormulario(form), id);
        }, 275);
      });

      form.addEventListener('change', function (event) {
        if (event.target.matches('select, input[type="date"], input[type="number"]')) {
          enviarAhora();
        }
      });

      form.addEventListener('submit', function (event) {
        event.preventDefault();
        enviarAhora();
      });

      enlazarPaginacion();
    });
  }

  function initGlobalSearchSuggestions() {
    var form = document.querySelector('form[data-global-search]');
    if (!form || buscarResultados(document, form.getAttribute('data-live-target'))) return;

    var input = form.querySelector('[data-global-search-input]');
    var lista = form.querySelector('[data-global-search-results]');
    var endpoint = form.getAttribute('data-suggestions-url');
    if (!input || !lista || !endpoint) return;

    var temporizador = null;
    var secuencia = 0;
    var controlador = null;

    function cerrar() {
      lista.hidden = true;
      input.setAttribute('aria-expanded', 'false');
    }

    function mostrarMensaje(texto) {
      lista.textContent = '';
      var mensaje = document.createElement('div');
      mensaje.className = 'appbar-search-message';
      mensaje.setAttribute('role', 'status');
      mensaje.textContent = texto;
      lista.appendChild(mensaje);
      lista.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }

    function mostrarItems(items) {
      lista.textContent = '';
      if (!items.length) {
        mostrarMensaje('No se encontraron coincidencias.');
        return;
      }
      items.forEach(function (item) {
        var enlace = document.createElement('a');
        enlace.className = 'appbar-search-suggestion';
        enlace.href = item.url;
        enlace.setAttribute('role', 'option');
        var titulo = document.createElement('strong');
        titulo.textContent = item.titulo;
        var detalle = document.createElement('span');
        detalle.textContent = item.detalle;
        enlace.appendChild(titulo);
        enlace.appendChild(detalle);
        lista.appendChild(enlace);
      });
      lista.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }

    input.addEventListener('input', function () {
      window.clearTimeout(temporizador);
      secuencia += 1;
      if (controlador) controlador.abort();
      controlador = null;

      var termino = input.value.trim();
      if (!termino) {
        cerrar();
        return;
      }

      mostrarMensaje('Buscando…');
      var id = secuencia;
      temporizador = window.setTimeout(function () {
        var url = new URL(endpoint, window.location.href);
        url.searchParams.set('q', termino);
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        controlador = controller;
        var opciones = { headers: { 'Accept': 'application/json' } };
        if (controller) opciones.signal = controller.signal;

        fetch(url.href, opciones)
          .then(function (response) {
            if (!response.ok) throw new Error('La búsqueda respondió con estado ' + response.status);
            return response.json();
          })
          .then(function (data) {
            if (id === secuencia) mostrarItems(data.items || []);
          })
          .catch(function (error) {
            if (error.name !== 'AbortError' && id === secuencia) {
              mostrarMensaje('No se pudieron cargar las sugerencias. Puedes presionar Enter para ver resultados.');
            }
          });
      }, 275);
    });

    input.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') cerrar();
    });
    form.addEventListener('submit', function () {
      window.clearTimeout(temporizador);
      if (controlador) controlador.abort();
      cerrar();
    });
    document.addEventListener('click', function (event) {
      if (!form.contains(event.target)) cerrar();
    });
  }

  /* Confirmación antes de acciones destructivas: data-confirm="mensaje" */
  function initConfirm() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-confirm]');
      if (!el) return;

      e.preventDefault();
      var text = el.getAttribute('data-confirm') || '¿Continuar?';
      var confirmar = function () {
        if (el.form) {
          if (el.form.hasAttribute('data-confirmar-cambio-tipo') && el.hasAttribute('data-confirm-second')) {
            el.form.__productoTipoConfirmado = true;
          }
          if (typeof el.form.requestSubmit === 'function') {
            el.form.requestSubmit(el);
          } else {
            el.form.submit();
          }
          return;
        }
        if (el.getAttribute('href')) {
          window.location.href = el.getAttribute('href');
        }
      };
      var confirmarSegundo = function () {
        var segundoTexto = el.getAttribute('data-confirm-second');
        if (!segundoTexto) {
          confirmar();
          return;
        }
        var segundoModal = createConfirmModal(segundoTexto, confirmar);
        if (segundoModal) segundoModal.querySelector('[data-confirm-accept]').focus();
      };

      var modal = createConfirmModal(text, confirmarSegundo);
      if (modal) modal.querySelector('[data-confirm-accept]').focus();
    });
  }

  function initProductModal() {
    var dialog = document.getElementById('producto-modal');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    var openButton = document.querySelector('[data-product-modal-open]');
    if (openButton) {
      openButton.addEventListener('click', function () {
        if (!dialog.open) dialog.showModal();
      });
    }

    var closeButton = dialog.querySelector('[data-product-modal-close]');
    if (closeButton) closeButton.addEventListener('click', function () { dialog.close(); });

    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });

    var tipo = dialog.querySelector('[data-producto-tipo]');
    var formularioProducto = dialog.querySelector('form');
    var botonGuardarProducto = dialog.querySelector('[data-producto-guardar]');
    if (tipo && formularioProducto && botonGuardarProducto && formularioProducto.hasAttribute('data-confirmar-cambio-tipo')) {
      var tipoOriginal = tipo.getAttribute('data-tipo-original');
      var etiquetaTipo = function (valor) {
        var opcion = Array.prototype.filter.call(tipo.options, function (item) { return item.value === valor; })[0];
        return opcion ? opcion.textContent.trim().replace(/\s+\(actual\)$/, '') : valor;
      };
      var actualizarConfirmacionTipo = function () {
        formularioProducto.__productoTipoConfirmado = false;
        if (tipo.value === tipoOriginal) {
          botonGuardarProducto.removeAttribute('data-confirm-second');
          return;
        }
        botonGuardarProducto.setAttribute(
          'data-confirm-second',
          'SEGUNDA CONFIRMACIÓN: ¿Cambiar el tipo de producto de "' + etiquetaTipo(tipoOriginal)
            + '" a "' + etiquetaTipo(tipo.value) + '"? Este cambio puede afectar cómo se gestiona su stock y sus pedidos.'
        );
      };

      tipo.addEventListener('change', actualizarConfirmacionTipo);
      actualizarConfirmacionTipo();
      formularioProducto.addEventListener('submit', function (event) {
        if (tipo.value === tipoOriginal) return;
        if (formularioProducto.__productoTipoConfirmado) {
          formularioProducto.__productoTipoConfirmado = false;
          return;
        }

        event.preventDefault();
        var confirmarCambio = function () {
          formularioProducto.__productoTipoConfirmado = true;
          if (typeof formularioProducto.requestSubmit === 'function') {
            formularioProducto.requestSubmit(botonGuardarProducto);
          } else {
            formularioProducto.submit();
          }
        };
        var mostrarSegunda = function () {
          var segundoModal = createConfirmModal(
            botonGuardarProducto.getAttribute('data-confirm-second'),
            confirmarCambio
          );
          if (segundoModal) segundoModal.querySelector('[data-confirm-accept]').focus();
        };
        var primerModal = createConfirmModal(
          botonGuardarProducto.getAttribute('data-confirm') || '¿Guardar los cambios del producto?',
          mostrarSegunda
        );
        if (primerModal) primerModal.querySelector('[data-confirm-accept]').focus();
      });
    }

    // Un producto personalizado no maneja stock: se ocultan y no se envían esos campos (alta y edición).
    var camposStock = dialog.querySelector('[data-campos-stock]');
    if (tipo && camposStock) {
      var alternarStock = function () {
        var sinStock = tipo.value === 'personalizado';
        camposStock.hidden = sinStock;
        dialog.querySelector('[data-sin-stock]').hidden = !sinStock;
        Array.prototype.forEach.call(camposStock.querySelectorAll('input'), function (c) { c.disabled = sinStock; });
      };
      tipo.addEventListener('change', alternarStock);
      alternarStock();
    }

    var origenCampo = dialog.querySelector('[data-origen-pedido]');
    var origen = dialog.querySelector('[data-origen-select]');
    if (tipo && origenCampo && origen) {
      var detalle = dialog.querySelector('[data-origen-detalle]');
      var imagenPedido = dialog.querySelector('[data-origen-imagen]');
      var campo = function (nombre) { return dialog.querySelector('[name="' + nombre + '"]'); };
      var BLOQUEADOS = ['nombre', 'categoria', 'color', 'otro_color']; // los decide el pedido: el servidor los toma de su producto
      var RELLENADOS = ['nombre', 'categoria', 'color', 'precio'];
      var antes = null;          // lo que había en el formulario antes de cargar un pedido
      var categoriaPrevia = null; // categoría anterior a elegir "Producto personalizado"

      var poner = function (el, valor) {
        if (el.tagName === 'SELECT' && !Array.prototype.some.call(el.options, function (o) { return o.value === valor; })) {
          el.add(new Option(valor, valor));
        }
        el.value = valor;
        el.dispatchEvent(new Event('change'));
      };
      var sincronizar = function (alAbrir) {
        var personalizado = tipo.value === 'personalizado';
        origenCampo.hidden = !personalizado;
        if (!personalizado) origen.value = '';
        var opcion = origen.options[origen.selectedIndex];
        var usa = personalizado && !!opcion && opcion.value !== '';
        detalle.hidden = !usa;
        detalle.textContent = usa ? opcion.getAttribute('data-detalle') : '';
        dialog.querySelector('[data-origen-item]').value = usa ? opcion.getAttribute('data-item') : '';
        BLOQUEADOS.forEach(function (n) { if (campo(n)) campo(n).disabled = usa; });

        if (usa) {
          if (!antes) {
            antes = {};
            RELLENADOS.forEach(function (n) { if (campo(n)) antes[n] = campo(n).value; });
          }
          RELLENADOS.forEach(function (n) {
            var el = campo(n);
            var valor = opcion.getAttribute('data-' + n.replace('_', '-'));
            if (!el || valor === null) return;
            // Al reabrir tras un error se respeta lo que ya se había escrito en los campos editables.
            if (alAbrir && BLOQUEADOS.indexOf(n) < 0 && el.value !== '') return;
            poner(el, valor);
          });
        } else if (antes) {
          Object.keys(antes).forEach(function (n) { poner(campo(n), antes[n]); });
          antes = null;
        }

        // La imagen no se puede cargar en un campo de archivo: se muestra la registrada, que se conserva al guardar.
        var url = usa ? opcion.getAttribute('data-imagen') : '';
        imagenPedido.hidden = !url;
        if (url) imagenPedido.querySelector('img').src = url;
      };

      tipo.addEventListener('change', function () {
        var categoria = campo('categoria');
        if (tipo.value === 'personalizado') {
          categoriaPrevia = categoria.value;
          poner(categoria, tipo.getAttribute('data-categoria-personalizada'));
          sincronizar();
        } else {
          sincronizar();
          if (categoriaPrevia !== null) poner(categoria, categoriaPrevia);
          categoriaPrevia = null;
        }
      });
      origen.addEventListener('change', function () {
        if (campo('imagen')) campo('imagen').value = ''; // un archivo elegido para otro pedido no debe viajar con este
        sincronizar();
      });
      sincronizar(true);
    }

    if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
  }

  function initClientModal() {
    var dialog = document.getElementById('cliente-modal');
    if (dialog && typeof dialog.showModal === 'function') {
      var openButton = document.querySelector('[data-cliente-modal-open]');
      if (openButton) {
        openButton.addEventListener('click', function () {
          if (!dialog.open) dialog.showModal();
        });
      }

      var closeButton = dialog.querySelector('[data-cliente-modal-close]');
      if (closeButton) closeButton.addEventListener('click', function () { dialog.close(); });

      dialog.addEventListener('click', function (event) {
        if (event.target === dialog) dialog.close();
      });

      if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
    }

    var editDialog = document.getElementById('cliente-editar-modal');
    if (editDialog && typeof editDialog.showModal === 'function') {
      editDialog.addEventListener('click', function (event) {
        if (event.target === editDialog) editDialog.close();
      });

      if (editDialog.hasAttribute('data-open-on-load')) editDialog.showModal();
    }
  }

  function initPedidoModal() {
    var dialog = document.getElementById('pedido-modal');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });

    if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
  }

  /** Líneas "producto + cantidad" (venta directa y pedido definido): buscar, agregar, quitar y renumerar. */
  function initFilasProducto(raiz, prefijo, alCambiarFilas) {
    var list = raiz.querySelector('[data-venta-productos-list]');
    var template = raiz.querySelector('[data-venta-product-template]');
    var addButton = raiz.querySelector('[data-venta-product-add]');

    function renumerarProductos() {
      var rows = list.querySelectorAll('[data-venta-product-row]');
      Array.prototype.forEach.call(rows, function (row, index) {
        var producto = row.querySelector('select');
        var buscarProducto = row.querySelector('[data-venta-product-search]');
        var cantidad = row.querySelector('input[type="number"]');
        var productoLabel = row.querySelector('[data-venta-product-label]');
        var cantidadLabel = row.querySelector('[data-venta-quantity-label]');
        var removeButton = row.querySelector('[data-venta-product-remove]');

        producto.name = 'productos[' + index + '][producto_id]';
        producto.id = prefijo + '-producto-' + index;
        productoLabel.htmlFor = producto.id;
        productoLabel.textContent = 'Producto ' + (index + 1);
        buscarProducto.id = prefijo + '-buscar-' + index;
        buscarProducto.setAttribute('aria-controls', producto.id);
        cantidad.name = 'productos[' + index + '][cantidad]';
        cantidad.id = prefijo + '-cantidad-' + index;
        cantidadLabel.htmlFor = cantidad.id;
        removeButton.hidden = rows.length === 1;
        vincularBusquedaProducto(buscarProducto, producto);
      });
      alCambiarFilas();
    }

    function vincularBusquedaProducto(buscarProducto, producto) {
      if (buscarProducto.hasAttribute('data-search-bound')) return;
      var opciones = Array.prototype.map.call(producto.options, function (option) {
        return option.cloneNode(true);
      });

      buscarProducto.addEventListener('input', function () {
        var termino = normalizarBusqueda(buscarProducto.value.trim());
        var seleccionado = producto.value;
        while (producto.firstChild) producto.removeChild(producto.firstChild);
        opciones.forEach(function (option) {
          if (option.value === '' || normalizarBusqueda(option.text).indexOf(termino) !== -1) {
            producto.appendChild(option.cloneNode(true));
          }
        });
        producto.value = opciones.some(function (option) {
          return option.value === seleccionado
            && (option.value === '' || normalizarBusqueda(option.text).indexOf(termino) !== -1);
        }) ? seleccionado : '';
      });

      buscarProducto.setAttribute('data-search-bound', 'true');
    }

    list.addEventListener('click', function (event) {
      var removeButton = event.target.closest('[data-venta-product-remove]');
      if (!removeButton || list.querySelectorAll('[data-venta-product-row]').length <= 1) return;
      removeButton.closest('[data-venta-product-row]').remove();
      renumerarProductos();
    });

    addButton.addEventListener('click', function () {
      var fragment = template.content.cloneNode(true);
      var row = fragment.querySelector('[data-venta-product-row]');
      list.appendChild(fragment);
      renumerarProductos();
      row.querySelector('select').focus();
    });

    renumerarProductos();
  }

  /** Pedido de producto definido: precio y disponibilidad por línea, total y adelanto mínimo del 50 %. */
  function initPedidoDefinido() {
    var form = document.querySelector('[data-pedido-definido]');
    if (!form) return;
    var list = form.querySelector('[data-venta-productos-list]');
    var adelanto = form.querySelector('[name="adelanto"]');
    var boton = form.querySelector('[type="submit"]');
    var bs = function (n) { return 'Bs ' + n.toFixed(2); };

    function recalcular() {
      var filas = Array.prototype.map.call(list.querySelectorAll('[data-venta-product-row]'), function (row) {
        var opcion = row.querySelector('select').selectedOptions[0];
        return {
          opcion: opcion && opcion.value ? opcion : null,
          cantidad: parseInt(row.querySelector('input[type="number"]').value, 10),
          linea: row.querySelector('[data-venta-linea]')
        };
      });
      var pedidas = {}; // el mismo producto en dos líneas suma
      filas.forEach(function (f) {
        if (f.opcion && f.cantidad > 0) pedidas[f.opcion.value] = (pedidas[f.opcion.value] || 0) + f.cantidad;
      });
      var total = 0, completas = 0, faltaStock = false;
      filas.forEach(function (f) {
        f.linea.hidden = !(f.opcion && f.cantidad > 0);
        if (f.linea.hidden) return;
        var dato = function (n) { return parseFloat(f.opcion.getAttribute('data-' + n)) || 0; };
        var importe = Math.round(dato('precio') * f.cantidad * 100) / 100;
        var disponible = Math.max(0, dato('stock') - dato('reservado'));
        var faltan = Math.max(0, pedidas[f.opcion.value] - disponible);
        var detalle = f.opcion.getAttribute('data-detalle');
        total += importe;
        completas += 1;
        faltaStock = faltaStock || faltan > 0;
        f.linea.classList.toggle('is-falta', faltan > 0);
        f.linea.textContent = 'Precio unitario ' + bs(dato('precio')) + ' × ' + f.cantidad + ' = ' + bs(importe)
          + ' · Stock ' + dato('stock') + ' · En reserva ' + dato('reservado') + ' · Disponible ' + disponible
          + ' · ' + (faltan > 0 ? 'Faltan ' + faltan : 'Hay stock') + (detalle ? ' · Reservado por: ' + detalle : '');
      });
      total = Math.round(total * 100) / 100;
      var minimo = Math.ceil(Math.round(total * 50 * 10000) / 10000) / 100;
      form.querySelector('[data-pedido-total]').textContent = bs(total);
      form.querySelector('[data-pedido-minimo]').textContent = bs(minimo);
      form.querySelector('[data-pedido-resultado]').textContent = !completas ? '' : faltaStock
        ? 'Falta stock en algún producto: el pedido quedará Pendiente, sin reservar nada, y pasará solo a Listo cuando el inventario alcance.'
        : 'Este pedido quedará Listo: sus cantidades se pondrán en reserva y el stock no baja hasta emitir el comprobante de venta.';
      adelanto.min = minimo.toFixed(2);
      var actual = parseFloat(adelanto.value) || 0;
      if (total > 0 && (!adelanto.value || actual < minimo || actual > total)) adelanto.value = minimo.toFixed(2);
      boton.setAttribute('data-confirm', '¿Registrar el pedido de producto definido por ' + bs(total) + '? Revisa cantidades, fecha de entrega y adelanto.');
    }

    initFilasProducto(form, 'pedido-definido', recalcular);
    list.addEventListener('input', recalcular);
    list.addEventListener('change', recalcular);
  }

  function initDirectSaleModal() {
    var dialog = document.getElementById('venta-directa-modal');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    var list = dialog.querySelector('[data-venta-productos-list]');

    /** Precio unitario y subtotal por línea, y el total a cobrar con el descuento. */
    function recalcularTotales() {
      var bs = function (n) { return 'Bs ' + n.toFixed(2); };
      var subtotal = 0;
      Array.prototype.forEach.call(list.querySelectorAll('[data-venta-product-row]'), function (row) {
        var opcion = row.querySelector('select').selectedOptions[0];
        var linea = row.querySelector('[data-venta-linea]');
        var precio = opcion ? parseFloat(opcion.getAttribute('data-precio')) : NaN;
        var cantidad = parseInt(row.querySelector('input[type="number"]').value, 10);
        if (isNaN(precio) || isNaN(cantidad) || cantidad < 1) {
          linea.hidden = true;
          return;
        }
        var importe = Math.round(precio * cantidad * 100) / 100;
        subtotal += importe;
        linea.hidden = false;
        linea.textContent = 'Precio unitario ' + bs(precio) + ' × ' + cantidad + ' = ' + bs(importe);
      });
      var descuento = Math.max(0, parseFloat(dialog.querySelector('[name="descuento"]').value) || 0);
      dialog.querySelector('[data-venta-subtotal]').textContent = bs(subtotal);
      dialog.querySelector('[data-venta-descuento]').textContent = '− ' + bs(descuento);
      dialog.querySelector('[data-venta-total]').textContent = bs(Math.max(0, Math.round((subtotal - descuento) * 100) / 100));
    }

    initFilasProducto(dialog, 'venta-modal', recalcularTotales);
    dialog.addEventListener('input', recalcularTotales);
    dialog.addEventListener('change', recalcularTotales);

    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });

    if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
  }

  function initVentaModalCompletion() {
    var completada = document.querySelector('[data-venta-modal-completada]');
    if (completada) {
      var destino = completada.getAttribute('data-ventas-url');
      if (window.opener && !window.opener.closed) {
        window.opener.location.replace(destino);
      } else if (typeof BroadcastChannel === 'function') {
        var canalEmision = new BroadcastChannel('bordados-venta-modal');
        canalEmision.postMessage('emitida');
        canalEmision.close();
      }
      return;
    }

    if (!document.getElementById('venta-directa-modal') && !document.getElementById('venta-pedido-modal')) return;
    if (typeof BroadcastChannel !== 'function') return;
    var canalVenta = new BroadcastChannel('bordados-venta-modal');
    canalVenta.addEventListener('message', function (event) {
      if (event.data !== 'emitida') return;
      window.location.replace(window.location.pathname);
      canalVenta.close();
    });
  }

  function initPedidoSaleModal() {
    var dialog = document.getElementById('venta-pedido-modal');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });

    if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
  }

  function initInventoryIngress() {
    var dialog = document.getElementById('inventario-ingreso-modal');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    var openButton = document.querySelector('[data-inventario-ingreso-open]');
    var closeButton = dialog.querySelector('[data-inventario-ingreso-close]');
    var list = dialog.querySelector('[data-ingresos-list]');
    var template = dialog.querySelector('[data-ingreso-template]');
    var addButton = dialog.querySelector('[data-ingreso-add]');

    function abrir() {
      if (dialog.open) return;
      dialog.showModal();
      var firstProduct = dialog.querySelector('[data-ingreso-row] select');
      if (firstProduct) firstProduct.focus();
    }

    function renumerarFilas() {
      if (!list) return;
      var rows = list.querySelectorAll('[data-ingreso-row]');
      Array.prototype.forEach.call(rows, function (row, index) {
        var select = row.querySelector('select');
        var cantidad = row.querySelector('input[type="number"]');
        var labelProducto = row.querySelector('[data-ingreso-product-label]');
        var labelCantidad = row.querySelector('[data-ingreso-quantity-label]');
        var removeButton = row.querySelector('[data-ingreso-remove]');
        var filtroProducto = row.querySelector('[data-filtro]');

        select.name = 'entradas[' + index + '][producto_id]';
        select.id = 'ingreso-producto-' + index;
        labelProducto.htmlFor = select.id;
        labelProducto.textContent = 'Producto ' + (index + 1);
        if (filtroProducto) {
          filtroProducto.setAttribute('data-filtro', select.id);
          vincularFiltroSelect(filtroProducto, select);
        }
        cantidad.name = 'entradas[' + index + '][cantidad]';
        cantidad.id = 'ingreso-cantidad-' + index;
        labelCantidad.htmlFor = cantidad.id;
        removeButton.hidden = rows.length === 1;
      });
    }

    if (openButton) openButton.addEventListener('click', abrir);
    if (closeButton) closeButton.addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });

    if (list) {
      list.addEventListener('click', function (event) {
        var removeButton = event.target.closest('[data-ingreso-remove]');
        if (!removeButton || list.querySelectorAll('[data-ingreso-row]').length <= 1) return;
        removeButton.closest('[data-ingreso-row]').remove();
        renumerarFilas();
      });
    }

    if (addButton && list && template) {
      addButton.addEventListener('click', function () {
        var fragment = template.content.cloneNode(true);
        var row = fragment.querySelector('[data-ingreso-row]');
        list.appendChild(fragment);
        renumerarFilas();
        row.querySelector('select').focus();
      });
    }

    renumerarFilas();
    if (dialog.hasAttribute('data-open-on-load')) abrir();
  }

  /** Venta por pedido: saldo = total - descuento - adelanto; sin saldo no hace falta confirmar el cobro. */
  function initResumenCobro() {
    var resumen = document.querySelector('[data-resumen-cobro]');
    if (!resumen) return;
    var form = resumen.closest('form');
    var descuento = form.querySelector('[name="descuento"]');
    var total = parseFloat(resumen.getAttribute('data-total')) || 0;
    var adelanto = parseFloat(resumen.getAttribute('data-adelanto')) || 0;
    var confirmacion = form.querySelector('[data-saldo-confirmacion]');
    var casilla = form.querySelector('[data-saldo-cobrado]');
    var dinero = function (n) { return 'Bs ' + n.toFixed(2); };

    function actualizar() {
      var d = Math.max(0, parseFloat(descuento.value) || 0);
      var saldo = Math.round((total - d - adelanto) * 100) / 100;
      resumen.querySelector('[data-resumen-descuento]').textContent = '− ' + dinero(d);
      resumen.querySelector('[data-resumen-saldo]').textContent = dinero(Math.max(0, saldo));
      form.querySelector('[data-resumen-saldo-texto]').textContent = dinero(Math.max(0, saldo));
      confirmacion.hidden = saldo <= 0;
      casilla.required = saldo > 0;
    }

    descuento.addEventListener('input', actualizar);
    actualizar();
  }

  /* Select con opción "Otro": muestra el campo de texto de su mismo formulario.
     Si el campo tiene data-requerido-si-otro, solo es obligatorio mientras se ve. */
  function initColorOtro() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-color-otro-select]'), function (select) {
      var field = (select.form || document).querySelector('[data-color-otro-field]');
      if (!field) return;
      var requerido = field.querySelector('[data-requerido-si-otro]');

      function actualizar() {
        var otro = select.value === 'Otro';
        field.hidden = !otro;
        if (requerido) requerido.required = otro;
      }

      select.addEventListener('change', actualizar);
      actualizar();
    });
  }

  function createConfirmModal(message, onConfirm) {
    var dialog = document.createElement('dialog');
    dialog.className = 'app-dialog confirm-dialog';
    dialog.setAttribute('aria-labelledby', 'confirm-modal-title');
    dialog.innerHTML = [
      '<div class="app-dialog-head">',
      '  <h3 id="confirm-modal-title">Confirmación</h3>',
      '  <button type="button" class="app-dialog-close" data-confirm-cancel aria-label="Cerrar ventana" title="Cerrar">&times;</button>',
      '</div>',
      '  <p>' + escapeHtml(message) + '</p>',
      '  <div class="confirm-actions">',
      '    <button type="button" class="btn btn-outline" data-confirm-cancel>Cancelar</button>',
      '    <button type="button" class="btn btn-primary" data-confirm-accept>Aceptar</button>',
      '  </div>'
    ].join('');

    var close = function () {
      if (dialog.open) dialog.close();
      dialog.remove();
    };
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) close();
    });
    dialog.addEventListener('close', function () { dialog.remove(); });
    Array.prototype.forEach.call(dialog.querySelectorAll('[data-confirm-cancel]'), function (button) {
      button.addEventListener('click', close);
    });
    dialog.querySelector('[data-confirm-accept]').addEventListener('click', function () {
      close();
      onConfirm();
    });
    document.body.appendChild(dialog);
    dialog.showModal();

    return dialog;
  }

  /** data-abrir-dialogo="id" abre ese diálogo; data-accion fija el action de su formulario y data-etiqueta el texto de [data-dialogo-etiqueta]. */
  function initDialogosPorAtributo() {
    Array.prototype.forEach.call(document.querySelectorAll('dialog[data-limpiar-al-cerrar]'), function (dialogo) {
      dialogo.addEventListener('close', function () {
        var form = dialogo.querySelector('form');
        // reset() volvería a los valores devueltos tras un error: primero se borran esos valores por defecto.
        Array.prototype.forEach.call(form.querySelectorAll('input:not([type=hidden])'), function (c) { c.defaultValue = ''; });
        Array.prototype.forEach.call(form.querySelectorAll('option'), function (o) { o.defaultSelected = false; });
        form.reset();
      });
      if (dialogo.hasAttribute('data-open-on-load')) dialogo.showModal();
    });

    // El relleno interior de la ventana también tiene como target el <dialog>: solo cuenta lo pulsado fuera de su caja.
    var pulsadoFuera = false;
    document.addEventListener('mousedown', function (event) {
      if (!event.target.matches('dialog[open]')) { pulsadoFuera = false; return; }
      var r = event.target.getBoundingClientRect();
      pulsadoFuera = event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom;
    });

    document.addEventListener('click', function (event) {
      var abrir = event.target.closest('[data-abrir-dialogo]');
      if (abrir) {
        var dialogo = document.getElementById(abrir.getAttribute('data-abrir-dialogo'));
        if (!dialogo || typeof dialogo.showModal !== 'function') return;
        var form = dialogo.querySelector('form');
        if (form && abrir.hasAttribute('data-accion')) form.action = abrir.getAttribute('data-accion');
        var etiqueta = dialogo.querySelector('[data-dialogo-etiqueta]');
        if (etiqueta && abrir.hasAttribute('data-etiqueta')) etiqueta.textContent = abrir.getAttribute('data-etiqueta');
        if (form) form.reset();
        dialogo.showModal();
        return;
      }
      var cerrar = event.target.closest('[data-cerrar-dialogo]');
      if (cerrar) {
        cerrar.closest('dialog').close();
        return;
      }
      if (pulsadoFuera && event.target.matches('dialog[open]') && event.target.id && document.querySelector('[data-abrir-dialogo="' + event.target.id + '"]')) {
        event.target.close();
      }
    });
  }

  /* Alta de usuario: sugiere usuario y contraseña a partir del nombre, exige nombre y apellido
     y comprueba la confirmación. Lo que el administrador escribe a mano ya no se sobrescribe. */
  function initNuevoUsuario() {
    var dialogo = document.getElementById('usuario-modal');
    if (!dialogo) return;
    var campos = dialogo.querySelector('form').elements;
    var nombre = campos.nombre, usuario = campos.usuario, clave = campos.password, repetir = campos.password_confirmation;
    var clavePropia = campos._clave_propia; // viaja en el formulario: tras un error no se pisa una clave escrita a mano
    var errorNombre = dialogo.querySelector('[data-error-nombre]');
    var errorClave = dialogo.querySelector('[data-error-clave]');
    var ojos = dialogo.querySelectorAll('[data-ver-clave]');

    // Primer nombre y primer apellido, sin tildes. Con 4 o más palabras el primer apellido es el penúltimo.
    function partes() {
      var p = nombre.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/\b(de la|de las|de los|del|de) +/g, function (particula) { return particula.replace(/ /g, ''); })
        .split(/\s+/).map(function (x) { return x.replace(/[^a-z0-9]/g, ''); }).filter(Boolean);
      return p.length < 2 ? null : { nombre: p[0], apellido: p[p.length >= 4 ? p.length - 2 : 1] };
    }
    function sugerirUsuario() {
      var p = partes();
      return p ? (p.nombre + '.' + p.apellido).slice(0, 50) : '';
    }
    function sugerirClave() {
      var p = partes();
      if (!p) return '';
      var sugerida = p.apellido + '.' + new Date().getFullYear();
      return sugerida.length < 8 ? p.nombre + '.' + sugerida : sugerida; // apellidos de 1 o 2 letras: se antepone el nombre
    }
    var rol = campos.rol, correo = campos.correo_recuperacion;
    function exigirCorreo() { correo.required = rol.value === 'Administrador'; } // opcional para vendedores
    rol.addEventListener('change', exigirCorreo);
    exigirCorreo();

    function validar() {
      var nombreOk = /^\S+( \S+)+$/.test(nombre.value.trim());
      nombre.setCustomValidity(nombre.value && !nombreOk ? errorNombre.textContent : '');
      repetir.setCustomValidity(repetir.value !== clave.value ? errorClave.textContent : '');
      if (nombreOk) errorNombre.hidden = true;
      if (repetir.value === clave.value) errorClave.hidden = true;
    }
    function mostrarErrores() {
      errorNombre.hidden = !(nombre.value && nombre.validity.customError);
      errorClave.hidden = !(repetir.value && repetir.validity.customError);
    }

    var usuarioPropio = false;
    nombre.addEventListener('input', function () {
      if (!usuarioPropio) usuario.value = sugerirUsuario();
      if (clavePropia.value !== '1') clave.value = repetir.value = sugerirClave();
      validar();
    });
    usuario.addEventListener('input', function () { usuarioPropio = usuario.value !== ''; });
    clave.addEventListener('input', function () {
      if (clavePropia.value !== '1') repetir.value = ''; // era la copia sugerida: hay que confirmar la propia
      clavePropia.value = clave.value ? '1' : '';
      validar();
    });
    repetir.addEventListener('input', validar);
    [nombre, repetir].forEach(function (c) {
      c.addEventListener('change', mostrarErrores);
      c.addEventListener('invalid', mostrarErrores);
    });

    dialogo.addEventListener('close', function () {
      usuarioPropio = false;
      clavePropia.value = '';
      Array.prototype.forEach.call(ojos, function (boton) { verClave(boton, false); });
      validar();
      exigirCorreo(); // el formulario ya se reinició: vuelve el rol por defecto
      errorNombre.hidden = errorClave.hidden = true;
    });

    // Ventana reabierta tras un error: la contraseña no vuelve del servidor; si era la sugerida, se repone.
    if (nombre.value) {
      usuarioPropio = usuario.value !== '' && usuario.value !== sugerirUsuario();
      if (clavePropia.value !== '1') clave.value = repetir.value = sugerirClave();
      validar();
      mostrarErrores();
    }
  }

  /* Botón de "ojito": data-ver-clave="id del campo" alterna entre contraseña oculta y visible. */
  function verClave(boton, ver) {
    document.getElementById(boton.getAttribute('data-ver-clave')).type = ver ? 'text' : 'password';
    boton.setAttribute('aria-pressed', ver ? 'true' : 'false');
  }

  function initVerClave() {
    document.addEventListener('click', function (event) {
      var boton = event.target.closest('[data-ver-clave]');
      if (boton) verClave(boton, boton.getAttribute('aria-pressed') !== 'true');
    });
  }

  function initFeedbackModal() {
    var dialog = document.querySelector('[data-feedback-modal]');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    Array.prototype.forEach.call(dialog.querySelectorAll('[data-feedback-close]'), function (button) {
      button.addEventListener('click', function () { dialog.close(); });
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });

    if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
  }

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/\"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  /* Ctrl/Cmd + K enfoca el buscador global */
  function initSearchShortcut() {
    var input = document.querySelector('.appbar-search input, .clientes-appbar-search input');
    if (!input) return;
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
        e.preventDefault();
        input.focus();
        input.select();
      }
    });
  }

  /* Botones de impresión: data-print */
  function initPrint() {
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-print]')) {
        e.preventDefault();
        window.print();
      }
    });
  }

  /* Vistas que se abren para imprimir: <div data-autoprint hidden> */
  function initAutoPrint() {
    if (!document.querySelector('[data-autoprint]')) return;
    window.addEventListener('load', function () {
      window.print();
    });
  }

  /* Buscador de opciones: <input data-filtro="idDelSelect">. Se reconstruye la lista
     (en vez de ocultar <option>) porque Safari de iPhone ignora las opciones ocultas. */
  function initFiltroSelect() {
    var inputs = document.querySelectorAll('input[data-filtro]');
    Array.prototype.forEach.call(inputs, function (input) {
      var select = document.getElementById(input.getAttribute('data-filtro'));
      if (select) vincularFiltroSelect(input, select);
    });
  }

  function vincularFiltroSelect(input, select) {
    if (input.hasAttribute('data-search-bound')) return;
    var todas = Array.prototype.map.call(select.options, function (option) {
      return option.cloneNode(true);
    });

    input.addEventListener('input', function () {
      var termino = normalizarBusqueda(input.value.trim());
      var seleccionado = select.value;
      var visibles = todas.filter(function (option) {
        return option.value === ''
          || option.hasAttribute('data-filtro-siempre')
          || normalizarBusqueda(option.text).indexOf(termino) !== -1;
      });

      select.textContent = '';
      visibles.forEach(function (option) {
        select.appendChild(option.cloneNode(true));
      });

      if (visibles.some(function (option) { return option.value === seleccionado; })) {
        select.value = seleccionado;
      } else if (visibles.some(function (option) { return option.value === ''; })) {
        select.value = '';
      } else {
        select.selectedIndex = -1;
      }
    });

    input.setAttribute('data-search-bound', 'true');
  }

  function initProductoBasePedido() {
    var select = document.querySelector('[data-producto-base]');
    if (!select) return;

    var form = select.closest('form');
    var nombre = form.querySelector('[data-nombre]'); // la base rellena el primer producto
    var color = form.querySelector('[data-campo-color="principal"] select');
    if (!nombre || !color) return;

    select.addEventListener('change', function () {
      var option = select.options[select.selectedIndex];
      if (!option || !option.value || option.hasAttribute('data-producto-base-ninguna')) return;

      nombre.value = option.getAttribute('data-nombre') || '';
      var colorBase = option.getAttribute('data-color') || '';
      color.value = Array.prototype.some.call(color.options, function (colorOption) {
        return colorOption.value === colorBase;
      }) ? colorBase : 'Otro';
      color.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  /* Pedido personalizado: uno o varios productos, cada uno con sus tres colores y su vista previa;
     el total y el adelanto mínimo suman todos. */
  function initPedidoPersonalizado() {
    var form = document.querySelector('[data-pedido-personalizado]');
    if (!form) return;
    var lista = form.querySelector('[data-productos-personalizados]');
    var plantilla = form.querySelector('[data-producto-plantilla]');
    var agregar = form.querySelector('[data-agregar-producto]');
    var adelanto = form.querySelector('[data-adelanto-personalizado]');
    var resumen = form.querySelector('[data-resumen-personalizado]');
    if (!lista || !plantilla || !agregar || !adelanto || !resumen) return;

    var maximo = parseInt(lista.getAttribute('data-maximo'), 10);
    var PARTES = { principal: 'Principal', fondo: 'Fondo', borde: 'Borde' };
    var HEX = /^#[0-9a-f]{6}$/i;
    var LIMITE_IMAGENES = 7 * 1024 * 1024; // por encima de 8 MB PHP descarta el envío entero y se perdería lo escrito

    function bloques() { return Array.prototype.slice.call(lista.querySelectorAll('[data-producto]')); }

    // Mantiene productos[0], productos[1]… sin huecos al agregar o eliminar.
    function renumerar() {
      var todos = bloques();
      todos.forEach(function (bloque, i) {
        bloque.querySelector('[data-producto-titulo]').textContent = 'Producto ' + (i + 1);
        bloque.setAttribute('aria-labelledby', 'pp-' + i + '-titulo');
        Array.prototype.forEach.call(bloque.querySelectorAll('[name], [id], [for]'), function (el) {
          if (el.name) el.name = el.name.replace(/^productos\[[^\]]*\]/, 'productos[' + i + ']');
          ['id', 'for'].forEach(function (a) {
            if (el.hasAttribute(a)) el.setAttribute(a, el.getAttribute(a).replace(/^pp-[^-]+-/, 'pp-' + i + '-'));
          });
        });
        bloque.querySelector('[data-eliminar-producto]').disabled = todos.length === 1;
      });
      agregar.disabled = todos.length >= maximo;
    }

    // Colores, paleta y vista previa de un solo bloque.
    function pintar(bloque) {
      var parche = bloque.querySelector('[data-parche]');
      var leyenda = Object.keys(PARTES).map(function (parte) {
        var campo = bloque.querySelector('[data-campo-color="' + parte + '"]');
        var select = campo.querySelector('select');
        var texto = campo.querySelector('[data-color-texto]');
        var otro = select.value === 'Otro';
        // La paleta completa y el código solo existen con "Otro"; con un color de la lista el código se borra y no se envía.
        campo.querySelector('[data-paleta-libre]').hidden = !otro;
        texto.required = otro;
        texto.disabled = !otro;
        if (!otro) texto.value = '';
        var hex = HEX.test(texto.value) ? texto.value.toUpperCase() : '';
        if (hex) campo.querySelector('[data-color-libre]').value = hex.toLowerCase();
        Array.prototype.forEach.call(campo.querySelectorAll('[data-hex]'), function (m) {
          m.setAttribute('aria-pressed', m.getAttribute('data-hex') === hex ? 'true' : 'false');
        });
        var opcion = select.options[select.selectedIndex];
        var tono = otro ? hex || 'var(--patron)' : select.value === 'Sin borde' ? 'transparent' : opcion.getAttribute('data-tono');
        if (tono) parche.style.setProperty('--' + parte, tono);
        else parche.style.removeProperty('--' + parte);
        Array.prototype.forEach.call(campo.querySelectorAll('[data-muestra]'), function (m) {
          m.setAttribute('aria-pressed', m.getAttribute('data-muestra') === select.value ? 'true' : 'false');
        });
        return PARTES[parte] + ': ' + (otro ? hex || 'Otro (elige un color)' : select.value || '—');
      });
      bloque.querySelector('[data-vista-leyenda]').textContent = leyenda.join(' · ');
      bloque.querySelector('[data-vista-nombre]').textContent = bloque.querySelector('[data-nombre]').value;
    }

    function precioDe(bloque) {
      var tamano = bloque.querySelector('[data-precio-size]');
      return parseFloat(tamano.options[tamano.selectedIndex].getAttribute('data-precio')) || 0;
    }

    function totalizar() {
      var todos = bloques();
      var total = todos.reduce(function (suma, b) {
        return suma + precioDe(b) * (parseInt(b.querySelector('[data-cantidad]').value, 10) || 0);
      }, 0);
      total = Math.round(total * 100) / 100;
      var minimo = Math.ceil(Math.round(total * 50 * 10000) / 10000) / 100;
      adelanto.min = minimo.toFixed(2);
      var actual = parseFloat(adelanto.value) || 0;
      if (!adelanto.value || actual < minimo || actual > total) adelanto.value = minimo.toFixed(2);
      resumen.textContent = 'Total estimado: Bs ' + total.toFixed(2) + ' · Adelanto mínimo (50 %): Bs ' + minimo.toFixed(2)
        + ' · ' + todos.length + (todos.length === 1 ? ' producto' : ' productos');
    }

    function revisarImagenes() {
      var campos = Array.prototype.slice.call(lista.querySelectorAll('input[type="file"]'));
      var peso = campos.reduce(function (suma, c) { return suma + (c.files[0] ? c.files[0].size : 0); }, 0);
      var mensaje = peso > LIMITE_IMAGENES
        ? 'Las imágenes suman ' + (peso / 1048576).toFixed(1) + ' MB y el máximo por pedido es 7 MB. Usa imágenes más livianas.' : '';
      campos.forEach(function (c) { c.setCustomValidity(c.files[0] ? mensaje : ''); });
    }

    function alCambiar(event) {
      var bloque = event.target.closest('[data-producto]');
      if (!bloque) return;
      if (event.target.type === 'file') {
        revisarImagenes();
        if (event.type === 'change') event.target.reportValidity();
        return;
      }
      if (event.target.hasAttribute('data-color-libre')) {
        event.target.closest('[data-campo-color]').querySelector('[data-color-texto]').value = event.target.value.toUpperCase();
      } else if (event.type === 'change' && event.target.hasAttribute('data-color-texto')) {
        // Se completa el "#" y se unifica en mayúsculas lo escrito a mano.
        event.target.value = event.target.value.trim().replace(/^#?([0-9a-f]{6})$/i, '#$1').toUpperCase();
      }
      pintar(bloque);
      totalizar();
    }
    lista.addEventListener('input', alCambiar);
    lista.addEventListener('change', alCambiar);

    // Delegación: la paleta y "Eliminar" funcionan igual en los bloques agregados después.
    lista.addEventListener('click', function (event) {
      var libre = event.target.closest('[data-hex]');
      if (libre) {
        var codigo = libre.closest('[data-campo-color]').querySelector('[data-color-texto]');
        codigo.value = libre.getAttribute('data-hex');
        codigo.dispatchEvent(new Event('input', { bubbles: true }));
        return;
      }
      var muestra = event.target.closest('[data-muestra]');
      if (muestra) {
        var select = muestra.closest('[data-campo-color]').querySelector('select');
        select.value = muestra.getAttribute('data-muestra');
        select.dispatchEvent(new Event('change', { bubbles: true }));
        return;
      }
      var eliminar = event.target.closest('[data-eliminar-producto]');
      if (!eliminar || bloques().length < 2) return;
      var bloque = eliminar.closest('[data-producto]');
      var quitar = function () { bloque.remove(); renumerar(); totalizar(); revisarImagenes(); };
      var nombre = bloque.querySelector('[data-nombre]').value.trim();
      if (nombre) createConfirmModal('¿Quitar «' + nombre + '» de este pedido?', quitar);
      else quitar();
    });

    agregar.addEventListener('click', function () {
      if (bloques().length >= maximo) return;
      lista.appendChild(plantilla.content.cloneNode(true));
      renumerar();
      var nuevo = bloques().pop();
      pintar(nuevo);
      totalizar();
      nuevo.querySelector('[data-nombre]').focus();
    });

    renumerar();
    bloques().forEach(pintar);
    totalizar();
  }

  /* Controles que envían su formulario al cambiar: data-autosubmit */
  function initAutoSubmit() {
    var controles = document.querySelectorAll('select[data-autosubmit], input[data-autosubmit]');
    Array.prototype.forEach.call(controles, function (control) {
      control.addEventListener('change', function () {
        if (!control.form) return;
        iniciarCarga(); // form.submit() no dispara el evento "submit"
        control.form.submit();
      });
    });
  }
})();
