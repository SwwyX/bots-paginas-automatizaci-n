// Restaura la última copia desde el panel de UpdraftPlus, con los mismos clics que haría una persona.
const { chromium } = require('playwright'); const B = process.argv[2];
(async () => {
  const b = await chromium.launch(), p = await (await b.newContext({ viewport: { width: 1300, height: 1000 } })).newPage(), ir = { waitUntil: 'domcontentloaded' }; p.setDefaultTimeout(10000);
  try {
    await p.goto(B + '/wp-login.php', ir); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'clave-de-laboratorio'); await p.click('#wp-submit'); await p.waitForURL(/wp-admin/, ir);
    await p.goto(B + '/wp-admin/options-general.php?page=updraftplus&tab=backups', ir); await p.waitForTimeout(1500);
    const salir = p.getByText('Exit setup'); if (await salir.count()) { await salir.click(); await p.waitForTimeout(800); }
    await p.locator('button.choose-components-button').first().click(); await p.locator('.updraft-restore--next-step').waitFor(); await p.waitForTimeout(500);
    for (const q of ['plugins', 'themes', 'uploads', 'db']) await p.locator('#updraft_restore_' + q).check();
    const sigue = p.locator('.updraft-restore--next-step');
    for (let i = 0; i < 5 && !/action=updraft_restore/.test(p.url()); i++) { if (await sigue.isVisible().catch(() => false) && await sigue.isEnabled()) await sigue.click(); await p.waitForTimeout(2000); }
    await p.getByText(/Restore successful/i).first().waitFor({ timeout: 45000 }); console.log('RESTAURADO');
  } catch (e) { console.log('NO: ' + e.message.split('\n')[0] + ' ' + p.url() + ' ' + (await p.locator('body').innerText().catch(() => '')).slice(-500).replace(/\s+/g, ' ')); }
  await p.screenshot({ path: (process.env.LAB || '.') + '/restaura.png' }); await b.close();
})();
