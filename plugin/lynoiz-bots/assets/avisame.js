(function () {
  function enviar(caja) {
    var campo = caja.querySelector('input'), boton = caja.querySelector('button'), nota = caja.querySelector('p');
    if (boton.disabled) return;
    boton.disabled = true; nota.textContent = '';
    fetch(lybAvisame.url, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ producto: caja.dataset.producto, correo: campo.value }) }).then(function (r) {
      return r.json().then(function (d) { if (!r.ok) { var e = new Error(d.message || 'No pudimos anotarte.'); e.mio = true; throw e; } return d; });
    }).then(function (d) { nota.textContent = d.texto; campo.value = ''; }).catch(function (e) { nota.textContent = e.mio ? e.message : 'No hay conexión. Intenta de nuevo.'; campo.focus(); }).then(function () { boton.disabled = false; });
  }
  document.addEventListener('click', function (e) { var b = e.target.closest('.lyb-avisame button'); if (b) enviar(b.closest('.lyb-avisame')); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('.lyb-avisame input')) { e.preventDefault(); enviar(e.target.closest('.lyb-avisame')); } });
})();
