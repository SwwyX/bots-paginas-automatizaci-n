(function () {
  document.querySelectorAll('.lyb-dueno').forEach(function (caja) {
    var resp = caja.querySelector('.lyb-resp'), turno = 0;
    function el(tag, texto) { var e = document.createElement(tag); if (texto) e.textContent = texto; return e; }
    caja.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-q]');
      if (!b) return;
      var mio = ++turno;
      caja.querySelectorAll('button[data-q]').forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
      resp.replaceChildren(el('p', 'Buscando…'));
      var u = new URL(lybDueno.url);
      u.searchParams.set('pregunta', b.dataset.q);
      fetch(u, { headers: { 'X-WP-Nonce': lybDueno.nonce } }).then(function (r) {
        if (r.status === 401 || r.status === 403) throw new Error('Tu sesión se cerró. Recarga la página y vuelve a entrar.');
        if (!r.ok) throw new Error('No pude leer los datos. Intenta de nuevo.');
        return r.json();
      }).then(function (d) {
        if (mio !== turno) return; // ya apretó otra pregunta
        var t = el('table'), cuerpo = t.appendChild(el('tbody'));
        d.filas.forEach(function (f) {
          var tr = cuerpo.appendChild(el('tr')), td = tr.appendChild(el('td'));
          if (f.url) { var a = td.appendChild(el('a', f.texto)); a.href = f.url; } else td.textContent = f.texto;
          tr.appendChild(el('td', f.dato));
        });
        resp.replaceChildren.apply(resp, [el('h3', d.titulo)].concat(d.lineas.map(function (l) { return el('p', l); }), d.filas.length ? [t] : []));
      }).catch(function (e) {
        if (mio === turno) resp.replaceChildren(el('p', e instanceof TypeError ? 'No hay conexión. Intenta de nuevo.' : e.message));
      });
    });
  });
})();
