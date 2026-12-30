// Uso: node captura.js URL_SITIO RUTA archivo.png [ancho] [selector a apretar...]  (entra como admin del laboratorio)
const { chromium } = require('playwright');
(async () => {
  const [, , base, ruta, png, ancho = '1200', ...clics] = process.argv, b = await chromium.launch(), p = await b.newPage({ viewport: { width: +ancho, height: 800 } }), errores = [];
  p.on('pageerror', e => errores.push(e.message)); p.on('response', r => r.status() >= 500 && errores.push(r.status() + ' ' + r.url()));
  if (ruta.includes('wp-admin')) { await p.goto(base + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'clave-de-laboratorio'); await p.click('#wp-submit'); await p.waitForLoadState(); }
  await p.goto(base + ruta); for (const c of clics) { await p.click(c); await p.waitForTimeout(900); }
  await p.screenshot({ path: png }); console.log('errores:', JSON.stringify(errores)); await b.close();
})();
