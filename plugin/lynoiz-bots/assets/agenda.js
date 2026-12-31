document.querySelectorAll('form.lyb-agenda:not([data-listo])').forEach(function (f) {
  f.dataset.listo = 1;
  var horas = f.querySelector('.lyb-horas'), error = f.querySelector('.lyb-error'), boton = f.querySelector('button[type=submit]'), dias = f.querySelector('.lyb-dias'), turno = 0, vuelta = 0;
  function aviso(t) { horas.classList.add('lyb-aviso'); horas.textContent = t; }
  function cargar() {
    var mio = ++turno;
    if (!f.fecha.value) return;
    aviso('Buscando horas…');
    var u = new URL(f.dataset.api + 'horas'); u.searchParams.set('servicio', f.servicio.value); u.searchParams.set('fecha', f.fecha.value);
    fetch(u, { credentials: 'omit' }).then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.message); return d; }); }).then(function (d) {
      if (mio !== turno) return;
      if (!d.horas.length) return aviso('No quedan horas ese día. Prueba con otro.');
      horas.classList.remove('lyb-aviso');
      horas.replaceChildren.apply(horas, d.horas.map(function (h) {
        var l = document.createElement('label'), i = document.createElement('input'), s = document.createElement('span');
        i.type = 'radio'; i.name = 'inicio'; i.value = h.inicio; s.textContent = h.texto; l.append(i, s); return l;
      }));
    }).catch(function () { if (mio === turno) aviso('No pudimos cargar las horas. Intenta de nuevo.'); });
  }
  function marcar() { dias.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b.value === f.fecha.value); }); }
  // Muestra los días que de verdad tienen horas y abre el primero. Si no se puede, queda el calendario de siempre.
  function verDias() {
    var mio = ++vuelta, u = new URL(f.dataset.api + 'dias'); u.searchParams.set('servicio', f.servicio.value);
    fetch(u, { credentials: 'omit' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
      if (mio !== vuelta) return;
      dias.replaceChildren.apply(dias, d.dias.map(function (x) {
        var p = x.texto.split(' '), b = document.createElement('button'); // «sábado 2 de enero»
        b.type = 'button'; b.value = x.fecha; b.setAttribute('aria-label', x.texto);
        [['small', p[0].slice(0, 3)], ['b', p[1]], ['small', p[3].slice(0, 3)]].forEach(function (y) { var e = document.createElement(y[0]); e.textContent = y[1]; b.appendChild(e); });
        b.onclick = function () { f.fecha.value = b.value; marcar(); cargar(); };
        return b;
      }));
      dias.hidden = !d.dias.length; f.querySelector('.lyb-dias+label span').textContent = d.dias.length ? 'Otro día' : 'Día';
      if (!f.fecha.value && d.dias.length) { f.fecha.value = d.dias[0].fecha; cargar(); }
      marcar();
    }).catch(function () { if (mio === vuelta) dias.hidden = true; });
  }
  f.fecha.addEventListener('change', function () { marcar(); cargar(); }); f.servicio.addEventListener('change', function () { cargar(); verDias(); });
  if (f.fecha.value) cargar();
  verDias();
  f.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var d = Object.fromEntries(new FormData(f));
    error.textContent = !d.inicio ? 'Elige una hora.' : '';
    if (!d.inicio) return;
    boton.disabled = true;
    fetch(f.dataset.api + 'reservar', { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })
      .then(function (r) { return r.json().then(function (x) { if (!r.ok) { var e = new Error(x.message); e.mio = true; e.cupo = r.status === 409; throw e; } return x; }); })
      .then(function (x) {
        var c = document.createElement('div'), p = document.createElement('p'), q = document.createElement('p');
        c.tabIndex = -1; c.setAttribute('role', 'status'); p.style.fontWeight = 600; p.textContent = x.texto || 'Listo.'; q.textContent = x.correo || ''; c.append(p, q); f.replaceWith(c); c.focus();
      }).catch(function (e) { boton.disabled = false; error.textContent = e.mio ? e.message : 'No hay conexión. Intenta de nuevo.'; if (e.cupo) { cargar(); verDias(); } });
  });
});
