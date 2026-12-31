(function () {
  document.querySelectorAll('.lyb-dueno').forEach(function (caja) {
    var resp = caja.querySelector('.lyb-resp'), frase = caja.querySelector('.lyb-escribir'), turno = 0, quieto = 0;
    // Tras anotar o deshacer, los botones cambian de lugar: un doble toque caería en otro. Se esperan 0,9 s.
    function calma() { quieto = Date.now() + 900; }
    function el(tag, texto) { var e = document.createElement(tag); if (texto) e.textContent = texto; return e; }
    function boton(texto, hacer) { var b = el('button', texto); b.type = 'button'; b.onclick = function () { b.disabled = true; hacer(); }; return b; }
    function despues(b) { b.disabled = true; setTimeout(function () { b.disabled = false; }, 900); return b; }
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
      resp.replaceChildren.apply(resp, [el('h3', d.titulo)].concat(d.lineas.map(function (l) { return el('p', l); }), d.filas.length ? [t] : [], bs.childNodes.length ? [bs] : []));
      if (resp.getBoundingClientRect().top < 50) resp.scrollIntoView({ block: 'start' });
      // Con el foco en «Sí», una venta se anota con dos Enter.
      if (si && d.boton) si.focus({ preventScroll: true });
      if (d.titulo === 'Venta anotada') frase.querySelector('input').value = '';
    }
    // Sin «datos» es una lectura; con «datos» se envía al bot.
    function pedir(ruta, datos, pregunta) {
      if (datos && datos.id) quieto = Infinity;
      var mio = ++turno, u = new URL(lybDueno.url), o = { headers: { 'X-WP-Nonce': lybDueno.nonce } };
      if (datos) {
        o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(datos);
        // Con enlaces simples la ruta va en ?rest_route=
        if (u.searchParams.has('rest_route')) u.searchParams.set('rest_route', u.searchParams.get('rest_route') + ruta); else u.pathname += ruta;
      } else u.searchParams.set('pregunta', pregunta);
      caja.querySelectorAll('button[data-q]').forEach(function (x) { x.setAttribute('aria-pressed', x.dataset.q === pregunta); });
      resp.replaceChildren(el('p', 'Un momento…'));
      fetch(u, o).then(function (r) {
        if (r.status === 401 || r.status === 403) throw new Error('Tu sesión se cerró. Recarga la página y vuelve a entrar.');
        if (!r.ok) throw new Error(datos ? 'No pude terminar. Revisa «Cambios hechos aquí» antes de repetir.' : 'No pude leer los datos. Intenta de nuevo.');
        return r.json();
      }).then(function (d) {
        if (mio !== turno) return; // ya pidió otra cosa
        if (datos && datos.texto) d.frase = datos.texto;
        mostrar(d);
        if (datos && datos.id) calma();
      }).catch(function (e) {
        calma();
        if (mio === turno) resp.replaceChildren(el('p', e instanceof TypeError ? (datos && !datos.texto ? 'Se cortó la conexión. Revisa «Cambios hechos aquí» antes de repetir.' : 'No hay conexión. Intenta de nuevo.') : e.message));
      });
    }
    caja.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-q]');
      if (b && Date.now() > quieto) pedir('', null, b.dataset.q);
    });
    if (frase) frase.addEventListener('submit', function (ev) {
      var i = frase.querySelector('input'), t = i.value.trim();
      ev.preventDefault();
      if (t) { quieto = 0; pedir('/escribir', { texto: t }); i.select(); }
    });
  });
})();
