const { chromium } = require('playwright'); const [, , base, prod, pago] = process.argv, R = [];
(async () => {
  const b = await chromium.launch(), p = await (await b.newContext({ locale: 'es-CL' })).newPage(), errs = [], envios = [];
  p.setDefaultTimeout(8000);
  // Con keepalive el navegador no le entrega la respuesta a Playwright: se anota desde la página.
  await p.addInitScript(() => { window.resp = []; const f = window.fetch; window.fetch = async (...a) => { const r = await f(...a); if (String(a[0]).includes('lyb_carro')) window.resp.push((await r.clone().json()).ok); return r; }; });
  const respuesta = async (n, v) => { await p.waitForFunction(k => window.resp.length >= k, n); cierto((await p.evaluate(() => window.resp.at(-1))) === v, 'respondió al revés'); };
  p.on('pageerror', e => errs.push(e.message)); p.on('request', r => { if (r.url().includes('lyb_carro')) envios.push(r.postData()); });
  const cierto = (v, q) => { if (!v) throw new Error(q); };
  const caso = async (n, f) => { console.error('·', n); try { await f(); R.push([n, '']); } catch (e) { R.push([n, String(e.message).split('\n')[0]]); } };
  await p.goto(`${base}/?add-to-cart=${prod}`, { waitUntil: 'domcontentloaded' }); await p.goto(pago, { waitUntil: 'domcontentloaded' });
  const casilla = p.getByLabel('Si no termino la compra, envíenme un correo para retomarla'), correo = p.locator('#billing_email, #email').first();
  await caso('aparece la casilla, sin marcar', async () => { await casilla.waitFor({ timeout: 10000 }); cierto(!(await casilla.isChecked()), 'venía marcada'); });
  await caso('escribir el correo sin permiso no envía nada', async () => { await correo.fill('ana@ejemplo.test'); await correo.blur(); await p.waitForTimeout(1200); cierto(envios.length === 0, envios.join()); });
  await caso('al marcar se guarda', async () => { await casilla.check(); await respuesta(1, true); });
  await caso('al desmarcar se borra', async () => { await casilla.uncheck(); await respuesta(2, false); });
  await caso('marcar otra vez', async () => { await casilla.check(); await respuesta(3, true); });
  await caso('la compra termina bien con la casilla puesta', async () => {
    const pon = async (sel, v) => { const e = p.locator(sel).first(); if (await e.count() && await e.isVisible()) { await e.fill(v); await e.blur(); } };
    for (const [a, v] of [['first_name', 'Ana'], ['last_name', 'Pérez'], ['address_1', 'Calle 1'], ['city', 'Santiago'], ['postcode', '8320000'], ['phone', '912345678']]) await pon(`#billing_${a}, #shipping-${a}, #billing-${a}`, v);
    await p.waitForTimeout(2500);
    const cod = p.locator('#payment_method_cod, #radio-control-wc-payment-method-options-cod'); if (await cod.count()) await cod.first().check({ force: true });
    await p.waitForTimeout(800); await p.locator('#place_order, .wc-block-components-checkout-place-order-button').first().click();
    await p.waitForURL(/order-received/, { timeout: 20000 }).catch(async () => { throw new Error('no llegó a la confirmación: ' + (await p.locator('.woocommerce-error, .wc-block-components-notice-banner, .wc-block-components-validation-error').allInnerTexts()).join(' / ')); });
    cierto(!(await p.locator('body').innerText()).includes('envíenme un correo'), 'la casilla sale en la confirmación');
  });
  await caso('sin errores de JavaScript', async () => cierto(!errs.length, errs.join()));
  await p.screenshot({ path: (process.env.LAB || '.') + '/pago.png' }); console.log(JSON.stringify(R)); await b.close();
})();
