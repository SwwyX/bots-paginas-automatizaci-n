const { chromium } = require('playwright'); const [, , B, U, ID] = process.argv, R = [];
(async () => {
  const b = await chromium.launch(), cierto = (v, q) => { if (!v) throw new Error(q); }, ir = { waitUntil: 'domcontentloaded' };
  const caso = async (n, f) => { try { await f(); R.push([n, '']); } catch (e) { R.push([n, String(e.message).split('\n')[0]]); } };
  for (const [donde, vista] of [['celular', { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true }], ['computador', { viewport: { width: 1280, height: 800 } }]]) {
    const p = await (await b.newContext(vista)).newPage(), malos = []; p.setDefaultTimeout(8000); p.on('pageerror', e => malos.push(e.message));
    const resp = p.locator('.lyb-resp');
    await caso(`${donde}: al entrar cae en su pantalla`, async () => { await p.goto(B + '/wp-login.php', ir); await p.fill('#user_login', U); await p.fill('#user_pass', 'clave-de-laboratorio'); await p.click('#wp-submit'); await p.waitForURL(/page=lyb-vender/, ir); await p.getByText('¿Qué vendiste?').waitFor(); });
    await caso(`${donde}: su menú tiene solo vender, la página y salir`, async () => { const t = (await p.locator('.lyb-riel a').allTextContents()).join('|'); cierto(t === 'Vender|Mi página|Salir', t); });
    await caso(`${donde}: toca dos, quita uno, cobra y aparece en sus ventas`, async () => {
      const x = p.locator('[data-vende]', { hasText: 'Colombia' }).first(); await x.click(); await x.click(); await p.locator('.lyb-boleta').getByText('2 × Colombia').waitFor(); await p.getByRole('button', { name: /Quitar uno de Colombia/ }).click(); await p.locator('.lyb-boleta').getByText('1 × Colombia').waitFor();
      await p.locator('.lyb-cobrar select').selectOption('debito'); await p.getByRole('button', { name: 'Revisar venta (1)' }).click(); await resp.getByRole('button', { name: 'Sí, anotar venta' }).click(); await resp.getByText('Venta anotada').waitFor();
      await p.locator('.lyb-mias li').first().getByText('1 × Colombia').waitFor(); cierto(await p.locator('.lyb-cobrar').isHidden(), 'quedó la venta anterior'); });
    await caso(`${donde}: busca, no pierde lo tocado y suma los dos`, async () => {
      await p.waitForTimeout(1000); await p.locator('[data-vende]', { hasText: 'Colombia' }).first().click(); await p.locator('.lyb-busca input').fill('filtro'); const f = p.locator('[data-vende]', { hasText: 'Filtros' }); await p.waitForFunction(() => [...document.querySelectorAll('[data-vende]')].every(x => !/Colombia/.test(x.textContent)));
      await f.first().click(); await p.getByRole('button', { name: 'Revisar venta (2)' }).click(); await resp.getByText('Total:').waitFor(); const t = await resp.innerText(); cierto(/Colombia/.test(t) && /Filtros/.test(t), t); await resp.getByRole('button', { name: 'No', exact: true }).click(); await p.locator('.lyb-vaciar').click(); });
    await caso(`${donde}: anula la suya desde la lista`, async () => { await p.reload(); await p.waitForTimeout(1500); await p.locator('.lyb-mias li button').first().click(); await resp.getByText('Venta anulada').waitFor(); await p.locator('.lyb-mias li').first().getByText('Anulada').waitFor(); });
    for (const q of ['admin.php?page=lyb-asistente', 'admin.php?page=lyb-costos', 'admin.php?page=lyb-agenda', 'admin.php?page=lynoiz-bots', 'admin.php?page=wc-orders', 'admin.php?page=wc-admin', 'edit.php?post_type=product', `post.php?post=${ID}&action=edit`, 'users.php', 'plugins.php', 'index.php', 'tools.php', 'export.php'])
      await caso(`${donde}: no entra a ${q.replace(ID, 'N')}`, async () => { const r = await p.goto(B + '/wp-admin/' + q, ir), t = await p.content(); cierto(/page=lyb-vender/.test(p.url()), r.status() + ' ' + p.url()); cierto(!/4321|4\.321/.test(t), 'se ve el costo'); });
    await caso(`${donde}: cambia el color y cabe en la pantalla`, async () => { await p.goto(B + '/wp-admin/admin.php?page=lyb-vender'); await Promise.all([p.waitForNavigation(), p.locator('.lyb-colores').getByRole('button', { name: 'Azul' }).click()]); cierto(/page=lyb-vender/.test(p.url()) && (await p.locator('body').getAttribute('class')).includes('lyb-c-azul'), p.url()); const m = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth); cierto(m <= 0, 'se sale ' + m); });
    await caso(`${donde}: sin errores en la página`, async () => cierto(!malos.length, malos.join('; ')));
  }
  console.log(JSON.stringify(R)); await b.close();
})();
