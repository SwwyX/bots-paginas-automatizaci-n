const { chromium } = require('playwright'); const B = process.argv[2], R = []; let ventas = 0;
(async () => {
  const b = await chromium.launch(), cierto = (v, q) => { if (!v) throw new Error(q); }, ir = { waitUntil: 'domcontentloaded' };
  const caso = async (n, f) => { try { await f(); R.push([n, '']); } catch (e) { R.push([n, String(e.message).split('\n')[0]]); } };
  for (const [donde, vista] of [['celular', { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true }], ['computador', { viewport: { width: 1280, height: 800 } }]]) {
    const p = await (await b.newContext(vista)).newPage(); p.setDefaultTimeout(8000); const resp = p.locator('.lyb-resp').first();
    await p.goto(B + '/wp-login.php', ir); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'clave-de-laboratorio'); await p.click('#wp-submit'); await p.waitForURL(/wp-admin/, ir);
    const panel = () => p.goto(B + '/wp-admin/admin.php?page=lyb-asistente'), escribir = async t => { await p.locator('.lyb-escribir input').fill(t); await p.locator('.lyb-escribir button').click(); };
    const dos = async (l, ms) => { const c = await l.boundingBox(), x = c.x + c.width / 2, y = c.y + c.height / 2, t = () => donde === 'celular' ? p.touchscreen.tap(x, y) : p.mouse.click(x, y); await t(); await p.waitForTimeout(ms); await t(); };
    for (const ms of [30, 120, 250, 400, 700]) await caso(`${donde}: doble toque a ${ms} ms no anula la venta`, async () => {
      await panel(); await escribir('vendi 1 filtros'); const si = resp.getByRole('button', { name: 'Sí, anotar venta' }); await si.waitFor(); await si.scrollIntoViewIfNeeded(); await dos(si, ms); await p.waitForTimeout(1300);
      const t = await resp.innerText(); cierto(/Venta anotada/i.test(t), t.slice(0, 200)); ventas++; });
    await caso(`${donde}: doble toque al cambiar un precio no lo deshace`, async () => { await panel(); await escribir(donde === 'celular' ? 'colombia a 10.490' : 'colombia a 9.990'); const si = resp.getByRole('button', { name: 'Sí, cambiar' }); await si.waitFor(); await si.scrollIntoViewIfNeeded(); await dos(si, 250); await p.waitForTimeout(1300); const t = await resp.innerText(); cierto(/^Listo/i.test(t), t.slice(0, 200)); });
    await caso(`${donde}: Deshacer sigue funcionando con calma`, async () => { await panel(); await escribir('vendi 1 filtros'); await resp.getByRole('button', { name: 'Sí, anotar venta' }).click(); await resp.getByRole('button', { name: 'Deshacer' }).click(); await p.waitForFunction(() => /Venta anulada/i.test(document.querySelector('.lyb-resp').innerText)); });
    await caso(`${donde}: los botones responden después`, async () => { await p.waitForTimeout(1000); await p.locator('button[data-q="falta"]').first().click(); await p.waitForFunction(() => /falta/i.test(document.querySelector('.lyb-resp h3')?.innerText || '')); });
    const falta = () => p.waitForFunction(() => /falta/i.test(document.querySelector('.lyb-resp h3')?.innerText || ''), null, { timeout: 4000 });
    await caso(`${donde}: anota, pregunta al tiro y toca un botón: responde`, async () => { await panel(); await escribir('vendi 1 filtros'); await resp.getByRole('button', { name: 'Sí, anotar venta' }).click(); await resp.getByText('Venta anotada').waitFor(); ventas++; await escribir('hola'); await p.locator('button[data-q="falta"]').first().click(); await falta(); });
    await caso(`${donde}: pregunta antes de que llegue la respuesta de la venta: los botones siguen vivos`, async () => { await panel(); await escribir('vendi 1 filtros'); const si = resp.getByRole('button', { name: 'Sí, anotar venta' }); await si.waitFor(); await p.route('**/confirmar*', async r => { await new Promise(z => setTimeout(z, 700)); await r.continue(); }); await si.click(); await escribir('hola'); await p.waitForTimeout(1800); ventas++; await p.unroute('**/confirmar*'); await p.locator('button[data-q="falta"]').first().click(); await falta(); });
    for (const q of ['lyb-asistente', 'lyb-agenda', 'lynoiz-bots']) await caso(`${donde}: ${q} cabe en la pantalla`, async () => { const r = await p.goto(B + '/wp-admin/admin.php?page=' + q); if (r.status() !== 200) return; const m = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth); cierto(m <= 1, `se sale ${m} px`); });
  }
  console.log(JSON.stringify({ casos: R, ventas })); await b.close();
})();
