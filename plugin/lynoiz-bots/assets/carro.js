/* En la página de pago: si la persona marca la casilla, guarda su correo y su carro para poder recordarle. */
(function () {
  var ultimo = '', reloj;
  function leer() {
    var c = document.querySelector('#billing_lyb_recordar, #contact-lynoiz-recordar'), m = document.querySelector('#billing_email, #email');
    return c && m ? { acepta: c.checked ? '1' : '0', correo: m.value.trim() } : null;
  }
  function revisar() {
    clearTimeout(reloj);
    reloj = setTimeout(function () {
      var d = leer(), firma = d && d.acepta + d.correo;
      if (!d || firma === ultimo || (d.acepta === '1' && !/^\S+@\S+\.\S+$/.test(d.correo)) || (d.acepta === '0' && !ultimo)) return;
      ultimo = firma;
      fetch(lybCarro.url, { method: 'POST', credentials: 'same-origin', keepalive: true, body: new URLSearchParams(d) }).catch(function () { ultimo = ''; });
    }, 700);
  }
  document.addEventListener('input', revisar, true);
  document.addEventListener('change', revisar, true);
})();
