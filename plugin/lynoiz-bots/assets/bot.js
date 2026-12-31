/* Bot de clientes. En WordPress se carga solo. En otra página:
   <script src="https://SITIO/wp-content/plugins/lynoiz-bots/assets/bot.js" data-api="https://SITIO/wp-json/lyb/v1/" defer></script> */
(function () {
  var guion = document.currentScript, api = guion && guion.dataset.api;
  if (window.lybBotListo) return;
  window.lybBotListo = true;
  if (window.lybBot) partir(window.lybBot);
  else if (api) fetch(api + (api.indexOf('?') < 0 ? 'bot' : 'bot')).then(function (r) { return r.ok ? r.json() : null; }).then(function (c) { if (c) partir(c); }).catch(function () {});

  function partir(C) {
    if (!document.body) return document.addEventListener('DOMContentLoaded', function () { partir(C); });
    var casa = document.createElement('div'), sombra = casa.attachShadow({ mode: 'open' }), producto = 0, lista = [], saludo = false, ocupado = false, ultima = '', recuerdo = 'lybCharla:' + C.api, hechos = [];
    casa.id = 'lyb-bot';
    document.body.appendChild(casa);
    function el(tag, clase, texto) { var e = document.createElement(tag); if (clase) e.className = clase; if (texto) e.textContent = texto; return e; }
    var css = el('style');
    css.textContent = ':host{all:initial}*{box-sizing:border-box;font-family:inherit}' +
      '.todo{position:fixed;z-index:100000;bottom:max(16px,env(safe-area-inset-bottom));' + (C.lado === 'izquierda' ? 'left' : 'right') + ':16px;font:16px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#1c1c1c;--b:#1c1c1c}@supports(color:oklch(from red min(l,.5) c h)){.todo{--b:oklch(from var(--c) min(l,.55) c h)}}' +
      'button,a.b{font-size:15px;line-height:1.3;cursor:pointer}button:focus-visible,a:focus-visible,input:focus-visible,textarea:focus-visible{outline:3px solid var(--b);outline-offset:2px}.pie input:focus-visible{outline-width:2px;outline-offset:0}' +
      '.abrir{display:inline-flex;align-items:center;gap:10px;min-height:54px;padding:0 22px 0 18px;border:0;border-radius:27px;background:var(--c);color:var(--t);font-weight:600;font-size:16px;box-shadow:0 6px 20px rgba(0,0,0,.24)}.abrir:hover,.ok:hover{filter:brightness(.9)}.abrir svg{width:24px;height:24px;flex:none}' +
      '.panel{display:none;flex-direction:column;width:390px;height:min(640px,calc(100vh - 32px));background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 12px 40px rgba(0,0,0,.28)}' +
      '@keyframes sube{from{opacity:0;transform:translateY(14px)}}@media(prefers-reduced-motion:no-preference){.abierto .panel,.charla>*{animation:sube .22s cubic-bezier(.2,.8,.2,1)}}.abierto .panel{display:flex}.abierto .abrir{display:none}' +
      '.cab{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 8px 12px 16px;background:var(--c);color:var(--t);font-weight:600}' +
      '.cab .in{display:flex;flex:none;align-items:center;justify-content:center;width:40px;height:40px;border-radius:50%;background:var(--t);color:var(--c);font-size:18px}.cab .no{flex:1;min-width:0}.cab .no span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:17px;line-height:1.3}.cab .no small{display:block;font-size:13px;font-weight:400}.cerrar{min-width:44px;min-height:44px;border:0;background:none;color:inherit;font-size:15px;padding:0 10px}.cab button:focus-visible{outline-color:var(--t);outline-offset:-3px}' +
      '.charla{flex:1;overflow-y:auto;overscroll-behavior:contain;padding:16px;display:flex;flex-direction:column;gap:10px}' +
      '.m{max-width:88%;padding:11px 15px;border-radius:16px;white-space:pre-line;overflow-wrap:anywhere}.bot{align-self:flex-start;border-bottom-left-radius:4px;background:#f0f0ee}.yo{align-self:flex-end;border-bottom-right-radius:4px;background:var(--c);color:var(--t)}' +
      '.p{display:flex;gap:12px;align-items:center;padding:10px;border:1px solid #d9d9d6;border-radius:12px;color:inherit;text-decoration:none}.p:hover{border-color:var(--b)}.p img{width:72px;height:72px;object-fit:cover;border-radius:8px}.p b,.p span{display:block}.p .pr{margin:2px 0;font-size:17px;font-weight:600}.p .st{font-size:14px;color:#555}' +
      '.bs{display:flex;flex-wrap:wrap;gap:8px}.bs button,a.b{min-height:44px;padding:10px 14px;border:1px solid var(--b);border-radius:22px;background:#fff;color:#1c1c1c;text-decoration:none;text-align:left}a.b{display:inline-flex;align-items:center}.bs button:hover,a.b:hover{background:var(--c);color:var(--t)}' +
      'form.f{display:flex;flex-direction:column;gap:10px;padding:14px;border:1px solid #d9d9d6;border-radius:12px}label{display:block;font-size:14px;font-weight:600}input,textarea{display:block;width:100%;margin-top:4px;padding:10px 12px;border:1px solid #8a8a86;border-radius:8px;font-size:16px;color:#1c1c1c;background:#fff}textarea{height:72px;resize:vertical}' +
      '.ok{min-height:44px;border:0;border-radius:8px;padding:10px 16px;background:var(--c);color:var(--t);font-weight:600}.ok[disabled]{opacity:.6}.nota{margin:0;font-size:13px;color:#555}.nota a{color:inherit}.err{margin:0;color:#a4161a;font-size:14px}.err:empty{display:none}.t{position:absolute;left:-9999px}' +
      '.p:has(+.ag){border-bottom:0;border-radius:12px 12px 0 0}.ag{display:flex;flex-wrap:wrap;gap:8px;margin-top:-10px;padding:0 10px 10px;border:1px solid #d9d9d6;border-top:0;border-radius:0 0 12px 12px}.ag button{flex:1;min-height:44px;padding:8px 14px;border:0;border-radius:8px;background:#ececea;color:#1c1c1c;font-weight:600;text-align:center}.ag button:hover{background:var(--c);color:var(--t)}.li button{min-height:44px;border:1px solid #8a8a86;border-radius:22px;background:#fff;color:#1c1c1c}.li button:hover{border-color:var(--b)}' +
      '.li{border-top:1px solid #e3e3e0;padding:10px 12px;display:flex;flex-direction:column;gap:8px;max-height:45%;overflow-y:auto}.li:empty{display:none}.li .fi{display:flex;align-items:center;gap:8px}.li .fi span{flex:1;font-size:14px;overflow-wrap:anywhere}.li .fi button{min-width:44px;padding:0;text-align:center;font-size:18px}.li a.b{justify-content:center;background:var(--c);color:var(--t);border-color:var(--c);text-align:center;font-weight:600}' +
      '.pie{display:flex;gap:8px;padding:12px;border-top:1px solid #e3e3e0}.pie input{min-height:44px;margin:0}.pie label{flex:1}.oculto{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}' +
      // En carro y pago no flota: taparía el botón de pagar.
      '.quieto.todo:not(.abierto){position:static;padding:16px;text-align:center}' +
      '.todo:not(.abierto){margin-bottom:var(--sube,0)}@media(max-width:480px){.abierto.todo{inset:0;bottom:0}.panel{width:100%;height:100%;height:100dvh;border-radius:0}}';
    var todo = el('div', 'todo'), abrir = el('button', 'abrir', '¿Tienes dudas?'), panel = el('div', 'panel'), cab = el('div', 'cab'), cerrar = el('button', 'cerrar', 'Cerrar'),
      charla = el('div', 'charla'), cesta = el('div', 'li'), pie = el('form', 'pie'), etiqueta = el('label'), campo = el('input'), enviar = el('button', 'ok', 'Enviar');
    todo.style.setProperty('--c', C.color); todo.style.setProperty('--t', C.colorTexto);
    if (/\bwoocommerce-(cart|checkout)\b/.test(document.body.className)) todo.classList.add('quieto');
    abrir.type = cerrar.type = 'button';
    panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'Ayuda de ' + C.nombre);
    charla.setAttribute('role', 'log'); charla.setAttribute('aria-live', 'polite');
    campo.maxLength = 500; campo.placeholder = 'Escribe tu pregunta'; campo.autocomplete = 'off'; campo.enterKeyHint = 'send';
    etiqueta.append(el('span', 'oculto', 'Tu pregunta'), campo);
    // El dibujo y la inicial son adorno: el lector de pantalla lee solo los nombres.
    abrir.insertAdjacentHTML('afterbegin', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1h-8l-5 4v-4H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z"/></svg>');
    var inicial = el('span', 'in', (C.nombre || '?').trim().charAt(0).toUpperCase()), quien = el('div', 'no'); inicial.setAttribute('aria-hidden', 'true');
    quien.append(el('span', '', C.nombre), el('small', '', 'Asistente automático'));
    cab.append(inicial, quien, cerrar); pie.append(etiqueta, enviar); panel.append(cab, charla, cesta, pie); todo.append(abrir, panel); sombra.append(css, todo);

    // Muchos temas dejan abajo una barra fija con el carro o un aviso: el botón se pone encima, no la tapa.
    function lugar() {
      var alto = 0;
      (document.elementsFromPoint ? document.elementsFromPoint(innerWidth / 2, innerHeight - 4) : []).forEach(function (e) {
        for (; e && e !== document.body && e !== casa; e = e.parentElement) {
          var r = e.getBoundingClientRect();
          if (r.height <= 160 && r.width >= innerWidth * .9 && getComputedStyle(e).position === 'fixed') alto = Math.max(alto, innerHeight - r.top);
        }
      });
      todo.style.setProperty('--sube', alto + 'px');
    }
    lugar(); setTimeout(lugar, 1500); addEventListener('load', lugar); addEventListener('resize', lugar);
    function poner(e) { charla.appendChild(e); charla.scrollTop = charla.scrollHeight; return e; }
    function decir(t, mio) { return poner(el('div', 'm ' + (mio ? 'yo' : 'bot'), t)); }
    function botones(bs) {
      if (!bs || !bs.length) return;
      var caja = el('div', 'bs');
      bs.forEach(function (b) {
        var x;
        if (b.tipo === 'enlace') { x = el('a', 'b', b.texto); x.href = b.url; if (/^https:\/\/wa\.me\//.test(b.url)) { x.target = '_blank'; x.rel = 'noopener'; } }
        else { x = el('button', '', b.texto); x.type = 'button'; x.onclick = function () { b.tipo === 'enviar' ? preguntar(b.texto) : b.tipo === 'interesado' ? formulario(b.sobre) : b.tipo === 'pedido' ? verPedido() : b.tipo === 'avisame' ? avisame(b.producto) : C.acciones && C.acciones[b.tipo] && C.acciones[b.tipo](b); }; }
        if (b.tipo === 'agenda') { x.onclick = function () { location.href = b.url; }; }
        caja.appendChild(x);
      });
      poner(caja);
    }
    function pedir(ruta, datos) {
      return fetch(C.api + ruta, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'omit', body: JSON.stringify(datos) }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (d) { if (!r.ok) { var e = new Error(d.message || 'No pude responder ahora.'); e.mio = true; throw e; } return d; });
      });
    }
    function falla(e) { return e.mio ? e.message : 'No hay conexión en este momento. Intenta de nuevo.'; }
    // La conversación sigue al cambiar de página, solo en esta pestaña y por media hora. No guarda precios ni stock: se vuelven a preguntar.
    function anotar(h) {
      hechos = hechos.concat(h).slice(-24);
      try { sessionStorage.setItem(recuerdo, JSON.stringify({ hora: Date.now(), producto: producto, hechos: hechos })); } catch (e) {}
    }
    function retomar() {
      var g; try { g = JSON.parse(sessionStorage.getItem(recuerdo)); } catch (e) {}
      if (!g || !Array.isArray(g.hechos) || !g.hechos.length || Date.now() - g.hora > 18e5) return false;
      hechos = g.hechos; producto = g.producto || 0;
      hechos.forEach(function (h) { if (h.url) { var a = el('a', 'p'), x = el('span'); a.href = h.url; x.append(el('b', '', h.t), el('span', 'st', 'Ver precio y stock de ahora')); a.appendChild(x); poner(a); } else decir(h.t, h.mio); });
      return true;
    }
    function preguntar(t) {
      if (ocupado) return;
      if (C.lista && !lista.length && /\bmi lista\b|\b(es|ser[ií]a|va|llevo) (el|en) total\b/i.test(t) && !/agrega|suma|pon|a[nñ]ade/i.test(t)) { decir(t, true); decir('Tu lista está vacía.'); return; }
      if (lista.length && /\b(total|mi lista|cu[aá]nto (llevo|va|ser[ií]a todo))\b/i.test(t) && !/saca|quita|agrega|vac[ií]a|borra|elimina|limpia/i.test(t)) {
        decir(t, true);
        return revisar(lista, false, function (total) { decir(total ? 'Tu lista suma ' + total + ', sin envío.' : 'Tu lista quedó vacía.'); });
      }
      ocupado = true; decir(t, true); ultima = t;
      var espera = decir('Buscando…');
      pedir('bot', { mensaje: t, producto: producto }).then(function (d) {
        espera.remove();
        if (d.quitar) {
          var falta = d.q || Infinity, saco = 0, todo = d.quitar === 'todo';
          var queda = todo ? [] : lista.map(function (i) { var x = d.quitar.indexOf(i.id) < 0 ? 0 : Math.min(i.q, falta - saco); saco += x; return { id: i.id, q: i.q - x }; }).filter(function (i) { return i.q > 0; });
          d.texto = todo ? (lista.length ? 'Vacié tu lista.' : 'Tu lista ya estaba vacía.') : (!saco ? 'Eso no está en tu lista.' : (queda.length < lista.length ? 'Lo saqué de tu lista.' : 'Saqué ' + saco + ' de tu lista.'));
          if (todo || saco) revisar(queda);
        } else if (lista.length && !(d.lista && d.lista.length)) revisar(lista, true); // el precio o el stock pueden haber cambiado mientras conversan
        decir(d.texto);
        d.productos.forEach(function (p) {
          var a = el('a', 'p'), i, tx = el('span'); a.href = p.url;
          if (p.foto) { i = el('img'); i.src = p.foto; i.alt = ''; a.appendChild(i); }
          tx.append(el('b', '', p.nombre), el('span', 'pr', p.precio), el('span', 'st', p.stock)); a.appendChild(tx); poner(a); agregar(p);
        });
        if (d.lista && d.lista.length) revisar(lista.concat(d.lista));
        if (d.producto) producto = d.producto;
        anotar([{ t: t, mio: true }].concat(d.productos.length ? [] : [{ t: d.texto }], d.productos.map(function (p) { return { t: p.nombre, url: p.url }; })));
        botones(d.botones);
      }).catch(function (e) { espera.textContent = falla(e); botones(C.whatsapp ? [{ tipo: 'enlace', texto: 'Hablar por WhatsApp', url: C.whatsapp }] : []); }).then(function () { ocupado = false; });
    }
    // Lista para pedir por WhatsApp. Se guarda solo en esta pestaña; el precio y el stock los dice siempre la tienda.
    var guardada = 'lybLista:' + C.api;
    function agregar(p) {
      if (!C.lista || !p.agregar || !p.agregar.length) return;
      var caja = el('div', 'ag');
      function sumar(o) { revisar(lista.concat([{ id: o.id, q: 1 }])); }
      var x = el('button', '', 'Agregar a mi lista'); x.type = 'button'; x.setAttribute('aria-label', 'Agregar ' + p.nombre + ' a mi lista');
      x.onclick = function () {
        if (p.agregar.length === 1) return sumar(p.agregar[0]);
        x.remove();
        p.agregar.forEach(function (o, i) { var y = el('button', '', o.nombre); y.type = 'button'; y.onclick = function () { sumar(o); }; caja.appendChild(y); if (!i) y.focus(); });
      };
      caja.appendChild(x); poner(caja);
    }
    function revisar(nueva, callado, luego, fallo) {
      if (!nueva.length) return pintar([], '', '');
      cesta.setAttribute('aria-busy', 'true');
      pedir('lista', { items: nueva.map(function (i) { return { id: i.id, q: i.q }; }) }).then(function (d) {
        var cambios = [];
        d.items.forEach(function (i) { lista.forEach(function (v) { if (v.id === i.id && v.q === i.q && v.precio && v.precio !== i.precio) cambios.push(i.nombre + ' cambió de precio: ahora ' + i.precio + '.'); }); });
        pintar(d.items, d.total, d.url);
        cambios = d.avisos.concat(cambios);
        if (cambios.length) decir(cambios.join('\n'));
        if (luego) luego(d.items.length ? d.total : '', d, cambios);
      }).catch(function (e) { if (fallo) fallo(); else if (!callado) decir(falla(e)); }).then(function () { cesta.removeAttribute('aria-busy'); });
    }
    function pintar(items, total, url) {
      lista = items;
      try { sessionStorage.setItem(guardada, JSON.stringify(items.map(function (i) { return { id: i.id, q: i.q }; }))); } catch (e) {}
      cesta.replaceChildren();
      if (!items.length) return;
      items.forEach(function (i, n) {
        var f = el('div', 'fi'), menos = el('button', '', '−'), mas = el('button', '', '+');
        menos.type = mas.type = 'button'; menos.setAttribute('aria-label', 'Quitar uno de ' + i.nombre); mas.setAttribute('aria-label', 'Agregar uno de ' + i.nombre);
        function mover(d) { revisar(lista.map(function (x, m) { return { id: x.id, q: x.q + (m === n ? d : 0) }; }).filter(function (x) { return x.q > 0; })); }
        menos.onclick = function () { mover(-1); }; mas.onclick = function () { mover(1); };
        f.append(el('span', '', i.q + ' × ' + i.nombre + ' · ' + i.precio), menos, mas); cesta.appendChild(f);
      });
      var a = el('a', 'b', 'Pedir por WhatsApp · ' + total); a.href = url; a.target = '_blank'; a.rel = 'noopener'; cesta.appendChild(a);
      // Antes de abrir WhatsApp se mira otra vez la tienda: mientras tanto pudo agotarse o cambiar de precio.
      a.onclick = function (e) {
        e.preventDefault();
        if (a.getAttribute('aria-disabled')) return;
        a.setAttribute('aria-disabled', 'true');
        var w = window.open('about:blank', '_blank'); // se abre ya, porque el teléfono bloquea ventanas que se abren después
        if (w) w.opener = null;
        function ir(u) { if (w) w.location.replace(u); else location.href = u; }
        revisar(lista, true, function (t, d, cambios) {
          if (d && !cambios.length) return ir(d.url);
          if (w) w.close();
          decir(d && d.items.length ? 'Tu lista cambió. Revísala y aprieta de nuevo.' : 'Tu lista quedó vacía.');
        }, function () { a.removeAttribute('aria-disabled'); ir(url); });
      };
      charla.scrollTop = charla.scrollHeight;
    }
    function avisame(id) {
      var f = el('form', 'f'), l = el('label', '', 'Tu correo'), i = el('input'), err = el('p', 'err'), ok = el('button', 'ok', 'Avísame');
      f.noValidate = true; err.setAttribute('role', 'alert'); i.type = 'email'; i.name = 'correo'; i.autocomplete = 'email'; i.maxLength = 120; l.appendChild(i);
      f.append(l, err, ok, el('p', 'nota', 'Te escribiremos una sola vez, cuando vuelva.')); poner(f); i.focus();
      f.onsubmit = function (ev) {
        ev.preventDefault(); ok.disabled = true; err.textContent = '';
        pedir('avisame', { producto: id, correo: i.value }).then(function (d) { f.remove(); decir(d.texto); campo.focus(); }).catch(function (e) { ok.disabled = false; err.textContent = falla(e); });
      };
    }
    function verPedido() {
      var f = el('form', 'f'), err = el('p', 'err'), ok = el('button', 'ok', 'Ver estado'), campos = {};
      f.noValidate = true; err.setAttribute('role', 'alert');
      [['numero', 'Número de pedido', 'off', 40], ['correo', 'Correo de la compra', 'email', 120]].forEach(function (c) {
        var l = el('label', '', c[1]), i = el('input'); i.name = c[0]; i.autocomplete = c[2]; i.maxLength = c[3]; i.inputMode = c[0] === 'correo' ? 'email' : 'text'; l.appendChild(i); f.appendChild(l); campos[c[0]] = i;
      });
      f.append(err, ok); poner(f); campos.numero.focus();
      f.onsubmit = function (ev) {
        ev.preventDefault(); ok.disabled = true; err.textContent = '';
        pedir('pedido', { numero: campos.numero.value, correo: campos.correo.value })
          .then(function (d) { f.remove(); decir(d.texto); campo.focus(); }).catch(function (e) { ok.disabled = false; err.textContent = falla(e); });
      };
    }
    function formulario(sobre) {
      var f = el('form', 'f'), err = el('p', 'err'), ok = el('button', 'ok', 'Enviar mis datos'), nota = el('p', 'nota', 'Usaremos estos datos solo para contactarte.'), campos = {};
      f.noValidate = true; err.setAttribute('role', 'alert');
      [['nombre', 'Tu nombre', 'name', 80], ['contacto', 'Teléfono o correo', 'on', 120], ['mensaje', 'Qué necesitas (opcional)', 'off', 1000]].forEach(function (c) {
        var l = el('label', '', c[1]), i = el(c[0] === 'mensaje' ? 'textarea' : 'input'); i.name = c[0]; i.autocomplete = c[2]; i.maxLength = c[3]; l.appendChild(i); f.appendChild(l); campos[c[0]] = i;
      });
      var trampa = el('input', 't'); trampa.name = 'sitio_web'; trampa.tabIndex = -1; trampa.autocomplete = 'off'; trampa.setAttribute('aria-hidden', 'true');
      if (C.privacidad) { var a = el('a', '', 'Ver privacidad'); a.href = C.privacidad; nota.append(' ', a); }
      if (!sobre) campos.mensaje.value = ultima; // que al negocio le llegue lo que pidió
      f.append(trampa, err, ok, nota); poner(f); campos.nombre.focus();
      f.onsubmit = function (ev) {
        ev.preventDefault(); ok.disabled = true; err.textContent = '';
        pedir('interesado', { nombre: campos.nombre.value, contacto: campos.contacto.value, mensaje: campos.mensaje.value, sobre: sobre || '', sitio_web: trampa.value, pagina: location.origin + location.pathname })
          .then(function (d) { f.remove(); decir(d.texto || 'Listo.'); campo.focus(); }).catch(function (e) { ok.disabled = false; err.textContent = falla(e); });
      };
    }
    function mostrar(si) {
      todo.classList.toggle('abierto', si);
      if (si) { if (!saludo) { saludo = true; if (C.lista) { try { revisar(JSON.parse(sessionStorage.getItem(guardada)) || [], true); } catch (e) {} } if (!retomar()) decir(C.saludo); botones(C.sugerencias.map(function (s) { return { tipo: 'enviar', texto: s }; })); } campo.focus(); } else abrir.focus();
    }
    abrir.onclick = function () { mostrar(true); }; cerrar.onclick = function () { mostrar(false); };
    panel.onkeydown = function (e) { if (e.key === 'Escape') mostrar(false); };
    pie.onsubmit = function (e) { e.preventDefault(); var t = campo.value.trim(); if (t && !ocupado) { campo.value = ''; preguntar(t); } };
  }
})();
