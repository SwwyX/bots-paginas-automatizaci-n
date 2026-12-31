// Ajustes por secciones: muestra una a la vez y recuerda cuál estabas mirando.
(function () {
  var secs = [].slice.call(document.querySelectorAll('.lyb-sec')), enlaces = [].slice.call(document.querySelectorAll('.lyb-indice a')), guardar = document.querySelector('.lyb-guardar'), clave = 'lybSeccion';
  if (!secs.length) return;
  function ver(id, mover) {
    if (!secs.some(function (s) { return s.id === id; })) id = secs[0].id;
    secs.forEach(function (s) { s.hidden = s.id !== id; });
    enlaces.forEach(function (a) { var es = a.hash === '#' + id; if (es) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); if (es && mover) a.scrollIntoView({ block: 'nearest', inline: 'center' }); });
    guardar.hidden = !document.getElementById(id).closest('form'); // «Últimos avisos» y «Reutilizar» no tienen nada que guardar
    try { sessionStorage.setItem(clave, id); } catch (e) {}
  }
  document.querySelector('.lyb-indice').addEventListener('click', function (ev) {
    var a = ev.target.closest('a'); if (!a) return;
    ev.preventDefault(); history.replaceState(null, '', a.hash); ver(a.hash.slice(1), true);
    // Si venías leyendo más abajo, la sección nueva se muestra desde su título.
    var s = document.querySelector('.lyb-sec:not([hidden])'); if (s.getBoundingClientRect().top < 60) window.scrollBy(0, s.getBoundingClientRect().top - 72);
  });
  window.addEventListener('hashchange', function () { ver(location.hash.slice(1), true); });
  // Si un dato malo quedó en otra sección, se abre esa: si no, «Guardar» no haría nada visible.
  document.addEventListener('invalid', function (ev) { var s = ev.target.closest('.lyb-sec'); if (s && s.hidden) ver(s.id, true); }, true);
  var antes = ''; try { antes = sessionStorage.getItem(clave) || ''; } catch (e) {}
  ver(location.hash.slice(1) || antes, true);
  // El navegador baja solo hasta la sección del enlace y taparía el título.
  window.addEventListener('load', function () { setTimeout(function () { window.scrollTo(0, 0); }, 0); });
})();

// Servicios y preguntas en casillas, para no tener que escribir «|» ni «=». El texto de siempre sigue debajo y es lo que se guarda.
[['lyb_servicios', '|', 'servicio', ['Nombre', 'Precio', 'Minutos', 'Detalle'], 'Los que tengan minutos se pueden agendar en línea.'],
 ['lyb_preguntas', '=', 'pregunta', ['Pregunta', 'Respuesta'], 'El bot responde con tu texto tal cual. Lo que no esté aquí ni en la tienda, lo deriva a una persona.']].forEach(function (c) {
  var t = document.getElementById(c[0]); if (!t) return;
  var sep = c[1], cols = c[3], ayuda = t.parentNode.querySelector('.description'), caja = document.createElement('div'), filas = document.createElement('div'), mas = boton('Agregar ' + c[2]), modo = boton('Escribir como lista'), nota = document.createElement('p'), rotulo = document.querySelector('label[for="' + c[0] + '"]');
  function boton(x) { var b = document.createElement('button'); b.type = 'button'; b.className = 'button'; b.textContent = x; return b; }
  function partir(l) { var p = l.split(sep), u = p.slice(cols.length - 1).join(sep); return p.slice(0, cols.length - 1).concat(u).map(function (x) { return x.trim(); }); }
  function juntar() {
    t.value = [].map.call(filas.children, function (f) {
      var p = [].map.call(f.querySelectorAll('input,textarea'), function (i, n) { var v = i.value.replace(/\s+/g, ' ').trim(); return n < cols.length - 1 ? v.split(sep).join(sep === '|' ? '/' : ' ') : v; });
      while (p.length && !p[p.length - 1]) p.pop();
      return p.join(' ' + sep + ' ');
    }).filter(Boolean).join('\n');
  }
  function fila(v) {
    var f = document.createElement('div'), q = boton('Quitar'); f.className = 'lyb-fila lyb-fila-' + cols.length;
    cols.forEach(function (n, i) {
      var l = document.createElement('label'), e = document.createElement(cols.length === 2 && i ? 'textarea' : 'input'), s = document.createElement('span');
      s.textContent = n; if (e.tagName === 'INPUT') e.type = 'text'; e.value = v[i] || ''; if (e.rows) e.rows = 2; if (n === 'Minutos') e.placeholder = '45'; if (n === 'Precio') e.placeholder = '$12.000'; l.append(s, e); f.appendChild(l);
    });
    q.setAttribute('aria-label', 'Quitar ' + (v[0] || c[2])); q.onclick = function () { var s = f.nextElementSibling || f.previousElementSibling; f.remove(); juntar(); t.dispatchEvent(new Event('input', { bubbles: true })); (s ? s.querySelector('input') : mas).focus(); };
    f.appendChild(q); return f;
  }
  function casillas(si) {
    if (si) filas.replaceChildren.apply(filas, t.value.split('\n').filter(function (l) { return l.trim(); }).map(function (l) { return fila(partir(l)); }));
    t.hidden = ayuda.hidden = si; filas.hidden = mas.hidden = nota.hidden = !si; modo.textContent = si ? 'Escribir como lista' : 'Volver a las casillas';
  }
  caja.className = 'lyb-filas'; caja.setAttribute('role', 'group'); caja.setAttribute('aria-label', rotulo.textContent); nota.className = 'description'; nota.textContent = c[4];
  filas.addEventListener('input', juntar);
  mas.onclick = function () { var f = fila([]); filas.appendChild(f); f.querySelector('input').focus(); };
  modo.onclick = function () { casillas(t.hidden === false); };
  t.before(caja); caja.append(filas, mas, modo, nota); casillas(true);
});

// Salir o apretar otro botón con cambios sin guardar los perdería: el navegador pregunta antes.
(function () {
  var g = document.querySelector('.lyb-guardar'), f = g && g.closest('form'), hay = false; if (!f) return;
  f.addEventListener('input', function () { hay = true; }); f.addEventListener('submit', function () { hay = false; });
  window.addEventListener('beforeunload', function (ev) { if (hay) ev.preventDefault(); });
})();
