document.querySelectorAll('form.lyb-agenda:not([data-listo])').forEach(function (f) {
  f.dataset.listo = 1;
  var horas = f.querySelector('.lyb-horas'), error = f.querySelector('.lyb-error'), boton = f.querySelector('button'), turno = 0;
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
  f.fecha.addEventListener('change', cargar); f.servicio.addEventListener('change', cargar);
  if (f.fecha.value) cargar();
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
      }).catch(function (e) { boton.disabled = false; error.textContent = e.mio ? e.message : 'No hay conexión. Intenta de nuevo.'; if (e.cupo) cargar(); });
  });
});
