(function () {
  document.querySelectorAll('.lyb-dueno').forEach(function (caja) {
    var resp = caja.querySelector('.lyb-resp'), frase = caja.querySelector('.lyb-escribir'), turno = 0, quieto = 0, escrito = '', donde = 'Revisa ' + (caja.querySelector('[data-hoy]') ? '«Tus ventas de hoy»' : '«Cambios hechos aquí»') + ' antes de repetir.';
    // Los ejemplos solo se escriben arriba: el dueño los cambia por lo suyo antes de enviar.
    caja.addEventListener('click', function (ev) { var g = ev.target.closest('button[data-frase]'), i; if (g && frase) { i = frase.querySelector('input'); i.value = g.dataset.frase; i.focus(); } });
    // Tras anotar o deshacer, los botones cambian de lugar: un doble toque caería en otro. Se esperan 0,9 s.
    function calma() { quieto = Date.now() + 900; }
    function el(tag, texto) { var e = document.createElement(tag); if (texto) e.textContent = texto; return e; }
    function boton(texto, hacer) { var b = el('button', texto); b.type = 'button'; b.onclick = function () { b.disabled = true; hacer(); }; return b; }
    function despues(b) { b.disabled = true; setTimeout(function () { b.disabled = false; }, 900); return b; }
    // Los números de arriba llegan después de abrir la página y se ponen al día cuando algo cambia.
    function ruta(u, r) { if (u.searchParams.has('rest_route')) u.searchParams.set('rest_route', u.searchParams.get('rest_route') + r); else u.pathname += r; return u; } // con enlaces simples va en ?rest_route=
    // La página ya trae los últimos números de la tienda: se muestran al tiro y se corrigen apenas responde.
    var ultima = {}, visto = {};
    Object.keys(lybDueno.antes || {}).forEach(function (r) { visto[r] = JSON.stringify(lybDueno.antes[r]); });
    function traer(r, pinta, falla) {
      var mio = ultima[r] = (ultima[r] || 0) + 1;
      if (mio === 1 && visto[r]) pinta(JSON.parse(visto[r]));
      fetch(ruta(new URL(lybDueno.url), r), { headers: { 'X-WP-Nonce': lybDueno.nonce } }).then(function (x) { if (!x.ok) throw 0; return x.json(); }).then(function (d) { if (mio !== ultima[r]) return; var t = JSON.stringify(d); if (t !== visto[r]) pinta(d); visto[r] = t; }).catch(falla);
    }
    function quieta() { return !document.body.classList.contains('lyb-app') || matchMedia('(prefers-reduced-motion:reduce)').matches; }
    function salta(e) { if (e.animate && !quieta()) e.animate([{ transform: 'scale(.5)' }, { transform: 'scale(1.25)', offset: .6 }, { transform: 'none' }], { duration: 260, easing: 'ease-out' }); }
    function numeros() {
      var ns = caja.querySelectorAll('[data-n]'); if (!ns.length) return;
      function pinta(d) {
        ns.forEach(function (b) { var x = d[b.dataset.q] || { dato: 'Ver', nota: '', tono: '' }; sube(b.querySelector('strong'), x.dato); b.querySelector('small').textContent = x.nota || '\u00a0'; b.className = x.tono ? 'lyb-' + x.tono : ''; });
      }
      traer('/ahora', pinta, function () { pinta({}); });
    }
    function svg(tag, a) { var e = document.createElementNS('http://www.w3.org/2000/svg', tag); for (var k in a) e.setAttribute(k, a[k]); return e; }
    function corto(n) { return n >= 1e6 ? (n / 1e6).toLocaleString('es-CL', { maximumFractionDigits: 1 }) + ' M' : n >= 1e4 ? Math.round(n / 1e3) + ' mil' : n.toLocaleString('es-CL', { maximumFractionDigits: 1 }); }
    // El tope del gráfico es un número redondo: 1, 2, 3, 4, 5, 6, 8 o 10 por su potencia.
    function tope(n) { var p = Math.pow(10, Math.floor(Math.log(n) / Math.LN10)); return [1, 2, 3, 4, 5, 6, 8, 10].filter(function (x) { return x * p >= n; })[0] * p; }
    // El número entra subiendo un poco. Solo en nuestras pantallas y si la persona no pidió menos movimiento.
    function sube(e, t) {
      if (e.textContent === t) return;
      e.textContent = t; if (!e.animate || quieta()) return;
      e.animate([{ opacity: 0, transform: 'translateY(.45em)' }, { opacity: 1, transform: 'none' }], { duration: 420, easing: 'cubic-bezier(.2,.7,.2,1)' });
    }
    // Ventas de 14 días contra los 14 anteriores. Cada día dice su monto al apuntarlo, tocarlo o llegar con el teclado.
    function tablero() {
      var t = caja.querySelector('[data-tablero]'); if (!t) return;
      traer('/tablero', function (d) {
        var v = t.querySelector('.lyb-ventas'), b = t.querySelector('.lyb-barras'), g = t.querySelector('.lyb-ganas'), max = tope(Math.max.apply(null, d.dias.map(function (x) { return Math.max(x.monto, x.previo); }).concat(1))), lista = el('ul'), dice = el('p'), eje = el('div'), n = d.dias.length;
        sube(v.querySelector('.lyb-total'), n ? d.total : 'Ahora no pude sumar bien las ventas');
        var antes = v.querySelector('.lyb-antes'); antes.textContent = d.antes || '';
        if (d.cambio !== null && d.cambio !== undefined) { var c = el('b', (d.cambio > 0 ? '+' : '') + d.cambio.toLocaleString('es-CL') + '%'); c.className = d.cambio < 0 ? 'lyb-baja' : 'lyb-alza'; antes.prepend(c, ' '); }
        d.dias.forEach(function (x, i) {
          var li = lista.appendChild(el('li')), z = li.appendChild(el('button')), s = z.appendChild(el('span')), p = z.appendChild(el('i'));
          z.type = 'button'; z.setAttribute('aria-label', x.nombre + ': ' + x.dato + ', ' + x.nota); s.style.height = (x.monto ? Math.max(3, x.monto / max * 100) : 0) + '%'; p.style.bottom = x.monto / max * 100 + '%';
          li.style.setProperty('--i', i); li.appendChild(el('small', i % 2 ? x.dia : '\u00a0'));
          function ver() { dice.textContent = x.nombre + ': ' + x.dato + ' · ' + x.nota; }
          z.onmouseenter = z.onfocus = z.onclick = ver; if (i === n - 1) ver();
        });
        eje.className = 'lyb-eje'; eje.setAttribute('aria-hidden', 'true'); [1, .5, 0].forEach(function (x) { eje.appendChild(el('span', corto(max * x))); });
        if (n) {
          var dibujo = svg('svg', { viewBox: '0 0 ' + n + ' 100', preserveAspectRatio: 'none', 'aria-hidden': 'true' }), linea = function (k) { return d.dias.map(function (x, i) { return (i ? 'L' : 'M') + (i + .5) + ' ' + (100 - x[k] / max * 100).toFixed(2); }).join(''); };
          dibujo.append(svg('path', { 'class': 'lyb-area', d: linea('monto') + 'L' + (n - .5) + ' 100L.5 100Z' }), svg('path', { 'class': 'lyb-previa', d: linea('previo') }), svg('path', { 'class': 'lyb-linea', d: linea('monto') }));
          eje.appendChild(dibujo);
        }
        dice.className = 'lyb-dice'; if (n && !d.dias.some(function (x) { return x.monto || x.previo; })) { dice.className = 'lyb-nada'; dice.textContent = 'Aquí vas a ver tus ventas día por día. Todavía no hay ninguna en las últimas 4 semanas.'; b.replaceChildren(dice); } else b.replaceChildren(dice, eje, lista); v.querySelector('.lyb-leyenda').hidden = dice.className === 'lyb-nada';
        d.top = d.top || []; var top = t.querySelector('.lyb-top'); top.hidden = !d.top.length;
        top.querySelector('ol').replaceChildren.apply(top.querySelector('ol'), d.top.map(function (x) { var li = el('li'), r = el('i'); r.style.setProperty('--v', x.parte / 100); li.append(el('span', x.nombre), el('b', x.parte + '%'), r, el('small', x.cantidad.toLocaleString('es-CL') + (x.cantidad === 1 ? ' unidad' : ' unidades'))); return li; }));
        d = d.ganancia || { titulo: 'Ganancia de este mes', dato: '', filas: [], falta: 'Ahora no pude sumar bien las ventas.', parte: 0 };
        g.querySelector('h2').textContent = d.titulo; sube(g.querySelector('.lyb-total'), d.dato || 'Sin calcular'); g.classList.toggle('lyb-pierde', !!d.mal);
        // Medidor: 48 rayas alrededor; se pinta la parte de cada venta que queda como ganancia.
        var m = g.querySelector('.lyb-medidor'), r = svg('svg', { viewBox: '-100 -100 200 200', 'aria-hidden': 'true' }), van = Math.round(Math.abs(d.parte) * 48), q;
        for (q = 0; q < 48; q++) r.appendChild(svg('path', { d: 'M0-76V-96', transform: 'rotate(' + q * 7.5 + ')', 'class': q < van ? 'lyb-va' : '' }));
        if (m.querySelector('svg')) m.querySelector('svg').remove(); m.prepend(r);
        g.querySelector('.lyb-margen').textContent = d.dato ? (d.mal ? 'bajo el costo' : 'te queda ' + Math.round(d.parte * 100) + '%') : '';
        g.querySelector('dl').replaceChildren.apply(g.querySelector('dl'), d.filas.map(function (f) { var x = el('div'); x.append(el('dt', f[0]), el('dd', f[1])); return x; }));
        if (d.falta && d.dato) { g.querySelector('.button').textContent = 'Anotar los que faltan'; g.querySelector('.button').href = g.querySelector('.button').href.replace(/&faltan=1|$/, '&faltan=1'); }
        g.querySelector('.lyb-falta').textContent = d.falta;
        setTimeout(function () { t.classList.add('lyb-ya'); }, 1300);
      }, function () { t.hidden = true; });
    }
    function linea(l) { var p = el('p', l); if (/^Contado desde el /.test(l)) p.className = 'lyb-nota'; return p; }
    function mostrar(d) {
      var t = el('table'), cuerpo = t.appendChild(el('tbody')), bs = el('div'), si;
      bs.className = 'lyb-botones';
      d.filas.forEach(function (f) {
        var tr = cuerpo.appendChild(el('tr')), td = tr.appendChild(el('td')), dato = tr.appendChild(el('td', f.dato));
        if (f.url) { var a = td.appendChild(el('a', f.texto)); a.href = f.url; } else td.textContent = f.texto;
        if (f.deshacer) { var x = boton('Deshacer', function () { pedir('/deshacer', { id: f.deshacer }); }); x.setAttribute('aria-label', 'Deshacer: ' + f.texto); dato.append(' ', x); }
      });
      (d.opciones || []).forEach(function (o) { bs.appendChild(boton(o.texto, function () { pedir('/escribir', o.frase ? { texto: o.frase } : { texto: d.frase, producto: o.producto }); })); });
      if (d.confirmar) {
        si = boton(d.boton || 'Sí, cambiar', function () { pedir('/confirmar', { id: d.confirmar }); }); si.className = 'lyb-si';
        bs.append(si, boton('No', function () { turno++; resp.replaceChildren(el('p', d.boton ? 'No anoté nada.' : 'No cambié nada.')); }));
      }
      if (d.deshacer) bs.appendChild(despues(boton('Deshacer', function () { pedir('/deshacer', { id: d.deshacer }); })));
      resp.replaceChildren.apply(resp, [el('h3', d.titulo)].concat(d.lineas.filter(function (l) { return !/^Contado desde el /.test(l); }).map(linea), d.filas.length ? [t] : [], d.lineas.filter(function (l) { return /^Contado desde el /.test(l); }).map(linea), bs.childNodes.length ? [bs] : []));
      if (/^(Venta anotada|Listo)/.test(d.titulo)) resp.querySelector('h3').className = 'lyb-hecho';
      var arriba = resp.getBoundingClientRect().top; if (arriba < 50 || arriba > innerHeight * .6) resp.scrollIntoView({ block: 'start' });
      // Con el foco en «Sí», una venta se anota con dos Enter.
      if (si && d.boton) si.focus({ preventScroll: true });
      // Lo que ya se entendió se borra: si no, la frase siguiente se pega a la anterior. Lo que no, queda para corregirlo.
      if (frase && !/^No /.test(d.titulo) && frase.querySelector('input').value.trim() === escrito) frase.querySelector('input').value = '';
      if (d.titulo === 'Venta anotada') { frase.querySelector('input').value = ''; vaciar(); }
    }
    // Venta con toques: junta los productos y manda la misma frase que se escribiría, con el número de cada producto.
    var rapida = caja.querySelector('.lyb-rapida'), cuenta = {}, nombres = {}, lento;
    function pintar() {
      var total = 0, boleta = rapida.querySelector('.lyb-boleta');
      Object.keys(cuenta).forEach(function (id) { total += cuenta[id]; });
      rapida.querySelectorAll('[data-vende]').forEach(function (b) {
        var n = cuenta[b.dataset.vende] || 0, nombre = nombres[b.dataset.vende] = b.querySelector('span').textContent;
        b.querySelector('.lyb-cuenta').textContent = n || ''; b.className = n ? 'lyb-va' : '';
        if (n) b.setAttribute('aria-label', nombre + ', van ' + n); else b.removeAttribute('aria-label');
      });
      boleta.replaceChildren.apply(boleta, Object.keys(cuenta).map(function (id) {
        var li = el('li'), q = el('button', 'Quitar uno'); q.type = 'button'; q.dataset.quita = id; q.setAttribute('aria-label', 'Quitar uno de ' + nombres[id]);
        li.append(el('span', cuenta[id] + ' × ' + nombres[id]), q); return li;
      }));
      rapida.querySelector('.lyb-cobrar').hidden = !total;
      rapida.querySelector('.lyb-si').textContent = 'Revisar venta (' + total + ')';
    }
    function vaciar() { if (!rapida) return; cuenta = {}; rapida.querySelector('select').value = ''; pintar(); }
    if (rapida) rapida.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'), pago = rapida.querySelector('select').value; if (!b) return;
      if (b.dataset.vende) { cuenta[b.dataset.vende] = Math.min(99, (cuenta[b.dataset.vende] || 0) + 1); pintar(); salta(b.querySelector('.lyb-cuenta')); }
      else if (b.className === 'lyb-vaciar') { vaciar(); var uno = rapida.querySelector('[data-vende]'); if (uno) uno.focus(); }
      else if (b.dataset.quita) { if (!--cuenta[b.dataset.quita]) delete cuenta[b.dataset.quita]; pintar(); }
      else if (Date.now() > quieto || quieto === Infinity) { quieto = 0; pedir('/escribir', { texto: 'vendí ' + Object.keys(cuenta).map(function (id) { return cuenta[id] + ' #' + id; }).join(' y ') + (pago ? ' con ' + pago : '') }); }
    });
    // Pantalla del vendedor: busca productos y muestra sus ventas de hoy.
    var busca = caja.querySelector('.lyb-busca input'), mias = caja.querySelector('[data-hoy]'), vez = 0;
    function nadie(t) { var n = rapida.querySelector('.lyb-nadie'); n.textContent = t; n.hidden = !t; }
    function buscar() {
      var mio = ++vez, u = ruta(new URL(lybDueno.url), '/productos'); u.searchParams.set('busca', busca.value.trim());
      fetch(u, { headers: { 'X-WP-Nonce': lybDueno.nonce } }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
        if (mio !== vez) return;
        var ul = rapida.querySelector('ul');
        ul.replaceChildren.apply(ul, d.map(function (x) {
          var li = el('li'), b = el('button'), c = el('b'); b.type = 'button'; b.dataset.vende = x.id; b.disabled = !x.hay; c.className = 'lyb-cuenta'; c.setAttribute('aria-hidden', 'true');
          b.append(c, el('span', x.nombre), el('small', x.precio + (x.stock ? ' · ' + x.stock : ''))); li.append(b); return li;
        }));
        nadie(d.length ? '' : 'No encontré ese producto.'); pintar();
      }).catch(function () { if (mio === vez) nadie('No pude buscar. Intenta de nuevo.'); });
    }
    if (busca) busca.addEventListener('input', function () { clearTimeout(lento); lento = setTimeout(buscar, 250); });
    function hoy() {
      if (!mias) return;
      traer('/hoy', function (d) {
        sube(mias.querySelector('.lyb-total'), d.total); mias.querySelector('.lyb-antes').textContent = d.ventas === 1 ? '1 venta' : d.ventas + ' ventas';
        mias.querySelector('ul').replaceChildren.apply(mias.querySelector('ul'), d.filas.map(function (f, i) {
          var li = el('li'), x; if (!i && mias.dataset.van && +mias.dataset.van < d.filas.length) li.className = 'lyb-nueva'; li.append(el('small', f.hora), el('span', f.texto), el('b', f.dato));
          if (f.deshacer) { x = despues(boton('Anular', function () { pedir('/deshacer', { id: f.deshacer }); })); x.setAttribute('aria-label', 'Anular: ' + f.texto); li.append(x); }
          return li;
        }));
        mias.dataset.van = d.filas.length;
      }, function () { mias.querySelector('.lyb-total').textContent = 'No pude leer tus ventas'; });
    }
    // Sin «datos» es una lectura; con «datos» se envía al bot.
    function pedir(camino, datos, pregunta) {
      if (datos && datos.id) quieto = Infinity;
      var mio = ++turno, u = new URL(lybDueno.url), o = { headers: { 'X-WP-Nonce': lybDueno.nonce } };
      if (datos) {
        o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(datos);
        ruta(u, camino);
      } else u.searchParams.set('pregunta', pregunta);
      caja.querySelectorAll('button[data-q]').forEach(function (x) { x.setAttribute('aria-pressed', x.dataset.q === pregunta); if (x.dataset.q === pregunta && x.closest('details')) x.closest('details').open = true; });
      resp.replaceChildren(el('p', 'Un momento…'));
      fetch(u, o).then(function (r) {
        if (r.status === 401 || r.status === 403) throw new Error('Tu sesión se cerró. Recarga la página y vuelve a entrar.');
        if (!r.ok) throw new Error(datos ? 'No pude terminar. ' + donde : 'No pude leer los datos. Intenta de nuevo.');
        return r.json();
      }).then(function (d) {
        if (mio !== turno) return; // ya pidió otra cosa
        if (datos && datos.texto) d.frase = datos.texto;
        mostrar(d);
        if (datos && datos.id) { calma(); numeros(); tablero(); hoy(); if (busca) buscar(); }
      }).catch(function (e) {
        calma();
        if (mio === turno) resp.replaceChildren(el('p', e instanceof TypeError ? (datos && !datos.texto ? 'Se cortó la conexión. ' + donde : 'No hay conexión. Intenta de nuevo.') : e.message));
      });
    }
    caja.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-q]');
      if (b && Date.now() > quieto) pedir('', null, b.dataset.q);
    });
    numeros(); tablero(); hoy();
    if (innerWidth < 960) { var g1 = caja.querySelector('.lyb-grupos details[open]'); if (g1) g1.open = false; } // en el teléfono, la lista cerrada deja todo más a mano
    if (frase) frase.addEventListener('submit', function (ev) {
      var i = frase.querySelector('input'), t = i.value.trim();
      ev.preventDefault();
      if (t) { quieto = 0; escrito = t; pedir('/escribir', { texto: t }); i.select(); }
    });
    // Tocar una frase que no se entendió la deja marcada: lo que se escriba la reemplaza. Un segundo toque pone el cursor donde se quiera.
    if (frase) frase.querySelector('input').addEventListener('mousedown', function (ev) { if (escrito && this.value.trim() === escrito) { ev.preventDefault(); escrito = ''; this.focus(); this.select(); } });
  });
})();
