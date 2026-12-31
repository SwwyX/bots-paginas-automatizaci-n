(function () {
  document.querySelectorAll('.lyb-dueno').forEach(function (caja) {
    var resp = caja.querySelector('.lyb-resp'), frase = caja.querySelector('.lyb-escribir'), turno = 0, quieto = 0;
    // Los ejemplos solo se escriben arriba: el dueño los cambia por lo suyo antes de enviar.
    caja.addEventListener('click', function (ev) { var g = ev.target.closest('button[data-frase]'), i; if (g && frase) { i = frase.querySelector('input'); i.value = g.dataset.frase; i.focus(); } });
    // Tras anotar o deshacer, los botones cambian de lugar: un doble toque caería en otro. Se esperan 0,9 s.
    function calma() { quieto = Date.now() + 900; }
    function el(tag, texto) { var e = document.createElement(tag); if (texto) e.textContent = texto; return e; }
    function boton(texto, hacer) { var b = el('button', texto); b.type = 'button'; b.onclick = function () { b.disabled = true; hacer(); }; return b; }
    function despues(b) { b.disabled = true; setTimeout(function () { b.disabled = false; }, 900); return b; }
    // Los números de arriba llegan después de abrir la página y se ponen al día cuando algo cambia.
    function ruta(u, r) { if (u.searchParams.has('rest_route')) u.searchParams.set('rest_route', u.searchParams.get('rest_route') + r); else u.pathname += r; return u; } // con enlaces simples va en ?rest_route=
    function numeros() {
      var ns = caja.querySelectorAll('[data-n]'); if (!ns.length) return;
      fetch(ruta(new URL(lybDueno.url), '/ahora'), { headers: { 'X-WP-Nonce': lybDueno.nonce } }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).catch(function () { return {}; }).then(function (d) {
        ns.forEach(function (b) { var x = d[b.dataset.q] || { dato: 'Ver', nota: '', tono: '' }; b.querySelector('strong').textContent = x.dato; b.querySelector('small').textContent = x.nota || '\u00a0'; b.className = x.tono ? 'lyb-' + x.tono : ''; });
      });
    }
    // Barras de 14 días: una sola serie, así que va sin leyenda. Cada barra dice su día y monto al apuntarla, tocarla o llegar con el teclado.
    function tablero() {
      var t = caja.querySelector('[data-tablero]'); if (!t) return;
      fetch(ruta(new URL(lybDueno.url), '/tablero'), { headers: { 'X-WP-Nonce': lybDueno.nonce } }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
        var b = t.querySelector('.lyb-barras'), g = t.querySelector('.lyb-ganas'), max = Math.max.apply(null, d.dias.map(function (x) { return x.monto; }).concat(1)), lista = el('ul'), dice = el('p');
        t.querySelector('.lyb-total').textContent = d.dias.length ? d.total : 'Ahora no pude sumar bien las ventas';
        d.dias.forEach(function (x, i) {
          var li = lista.appendChild(el('li')), z = li.appendChild(el('button')), s = z.appendChild(el('span'));
          z.type = 'button'; z.setAttribute('aria-label', x.nombre + ': ' + x.dato + ', ' + x.nota); s.style.height = (x.monto ? Math.max(3, x.monto / max * 100) : 0) + '%';
          if (i % 2) li.appendChild(el('small', x.dia)); else li.appendChild(el('small', '\u00a0'));
          function ver() { dice.textContent = x.nombre + ': ' + x.dato + ' · ' + x.nota; }
          z.onmouseenter = z.onfocus = z.onclick = ver; if (i === d.dias.length - 1) ver();
        });
        dice.className = 'lyb-dice'; b.replaceChildren(dice, lista);
        t.querySelector('.lyb-antes').textContent = d.antes || '';
        d = d.ganancia || { titulo: 'Ganancia de este mes', dato: '', filas: [], falta: 'Ahora no pude sumar bien las ventas.' };
        g.querySelector('h2').textContent = d.titulo; g.querySelector('.lyb-total').textContent = d.dato || 'Sin calcular'; g.classList.toggle('lyb-pierde', !!d.mal);
        g.querySelector('dl').replaceChildren.apply(g.querySelector('dl'), d.filas.map(function (f) { var x = el('div'); x.append(el('dt', f[0]), el('dd', f[1])); return x; }));
        if (d.falta && d.dato) { g.querySelector('.button').textContent = 'Anotar los que faltan'; g.querySelector('.button').href += '&faltan=1'; }
        g.querySelector('.lyb-falta').textContent = d.falta;
      }).catch(function () { t.hidden = true; });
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
      var arriba = resp.getBoundingClientRect().top; if (arriba < 50 || arriba > innerHeight * .6) resp.scrollIntoView({ block: 'start' });
      // Con el foco en «Sí», una venta se anota con dos Enter.
      if (si && d.boton) si.focus({ preventScroll: true });
      if (d.titulo === 'Venta anotada') { frase.querySelector('input').value = ''; vaciar(); }
    }
    // Venta con toques: junta los productos y manda la misma frase que se escribiría, con el número de cada producto.
    var rapida = caja.querySelector('.lyb-rapida'), cuenta = {};
    function pintar() {
      var total = 0;
      rapida.querySelectorAll('[data-vende]').forEach(function (b) {
        var n = cuenta[b.dataset.vende] || 0, nombre = b.querySelector('span').textContent; total += n;
        b.querySelector('.lyb-cuenta').textContent = n || ''; b.className = n ? 'lyb-va' : '';
        if (n) b.setAttribute('aria-label', nombre + ', van ' + n); else b.removeAttribute('aria-label');
      });
      rapida.querySelector('.lyb-cobrar').hidden = !total;
      rapida.querySelector('.lyb-si').textContent = 'Revisar venta (' + total + ')';
    }
    function vaciar() { if (!rapida) return; cuenta = {}; rapida.querySelector('select').value = ''; pintar(); }
    if (rapida) rapida.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'), pago = rapida.querySelector('select').value; if (!b) return;
      if (b.dataset.vende) { cuenta[b.dataset.vende] = Math.min(99, (cuenta[b.dataset.vende] || 0) + 1); pintar(); }
      else if (b.className === 'lyb-vaciar') { vaciar(); rapida.querySelector('[data-vende]').focus(); }
      else if (Date.now() > quieto || quieto === Infinity) { quieto = 0; pedir('/escribir', { texto: 'vendí ' + Object.keys(cuenta).map(function (id) { return cuenta[id] + ' #' + id; }).join(' y ') + (pago ? ' con ' + pago : '') }); }
    });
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
        if (!r.ok) throw new Error(datos ? 'No pude terminar. Revisa «Cambios hechos aquí» antes de repetir.' : 'No pude leer los datos. Intenta de nuevo.');
        return r.json();
      }).then(function (d) {
        if (mio !== turno) return; // ya pidió otra cosa
        if (datos && datos.texto) d.frase = datos.texto;
        mostrar(d);
        if (datos && datos.id) { calma(); numeros(); tablero(); }
      }).catch(function (e) {
        calma();
        if (mio === turno) resp.replaceChildren(el('p', e instanceof TypeError ? (datos && !datos.texto ? 'Se cortó la conexión. Revisa «Cambios hechos aquí» antes de repetir.' : 'No hay conexión. Intenta de nuevo.') : e.message));
      });
    }
    caja.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-q]');
      if (b && Date.now() > quieto) pedir('', null, b.dataset.q);
    });
    numeros(); tablero();
    if (innerWidth < 960) { var g1 = caja.querySelector('.lyb-grupos details[open]'); if (g1) g1.open = false; } // en el teléfono, la lista cerrada deja todo más a mano
    if (frase) frase.addEventListener('submit', function (ev) {
      var i = frase.querySelector('input'), t = i.value.trim();
      ev.preventDefault();
      if (t) { quieto = 0; pedir('/escribir', { texto: t }); i.select(); }
    });
  });
})();
