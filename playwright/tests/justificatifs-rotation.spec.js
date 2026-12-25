/**
 * Rotation d'un justificatif depuis la liste et depuis l'écriture.
 * Le test crée une écriture et son justificatif, puis les supprime.
 *
 * Usage:
 *   npx playwright test tests/justificatifs-rotation.spec.js
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { refPath } = require('./helpers/gvvPaths');

const MARQUE = 'zpwrot' + Date.now();

let db;
let compte;
let ecriture;

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  const [[{ section }]] = await db.query(
    'SELECT MIN(id) AS section FROM sections WHERE id > 0');
  const comptes = [];
  for (let i = 0; i < 2; i++) {
    const [r] = await db.execute('INSERT INTO comptes'
      + " (nom, codec, saisie_par, club) VALUES (?, '411', 'playwright', ?)",
      [MARQUE, section]);
    comptes.push(r.insertId);
  }
  compte = comptes[0];
  const [r] = await db.execute('INSERT INTO ecritures (annee_exercise,'
    + ' date_creation, date_op, compte1, compte2, montant, description, gel,'
    + ' saisie_par, club) VALUES (YEAR(CURDATE()), CURDATE(), CURDATE(),'
    + " ?, ?, 1, ?, 0, 'playwright', ?)", [...comptes, MARQUE, section]);
  ecriture = r.insertId;
});

test.afterAll(async () => {
  const [lignes] = await db.execute(
    'SELECT file FROM attachments WHERE description = ?', [MARQUE]);
  for (const { file } of lignes) {
    fs.rmSync(refPath('uploads', file), { force: true });
  }
  await db.execute('DELETE FROM attachments WHERE description = ?', [MARQUE]);
  await db.execute('DELETE FROM ecritures WHERE description = ?', [MARQUE]);
  await db.execute('DELETE FROM comptes WHERE nom = ?', [MARQUE]);
  await db.end();
});

/** L'image du justificatif est-elle plus large que haute ? */
function enPaysage(page, id) {
  return page.evaluate(async (adresse) => {
    const r = await fetch(adresse, { cache: 'no-store' });
    const image = await createImageBitmap(await r.blob());
    return image.width > image.height;
  }, `/index.php/attachments/file/${id}`);
}

/**
 * @feature Pièces jointes
 * Scénario: Un justificatif est pivoté depuis la liste puis depuis l'écriture
 *   Étant donné une écriture avec une image en paysage pour justificatif
 *   Quand le trésorier la fait pivoter depuis la liste des justificatifs
 *   Alors l'image est en portrait
 *   Quand il la fait pivoter de nouveau depuis l'écriture
 *   Alors l'image est en paysage
 */
test('attachment is rotated from the list and the entry', async ({ page }) => {
  page.on('dialog', dialog => dialog.accept());
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login('testadmin', 'password');

  const image = await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 40;
    canvas.height = 20;
    canvas.getContext('2d').fillRect(0, 0, 10, 10);
    return canvas.toDataURL('image/png').split(',')[1];
  });
  await page.goto(
    `/index.php/attachments/create?table=ecritures&id=${ecriture}`);
  await page.locator('#description').fill(MARQUE);
  await page.locator('input[type="file"]').first().setInputFiles({
    name: 'image.png', mimeType: 'image/png',
    buffer: Buffer.from(image, 'base64'),
  });
  await page.locator('form[name="saisie"] [type="submit"]').first().click();
  await page.waitForLoadState('load');
  const [[{ id }]] = await db.execute(
    'SELECT id FROM attachments WHERE description = ?', [MARQUE]);
  expect(await enPaysage(page, id)).toBe(true);

  await page.goto('/index.php/attachments/page');
  await page.getByLabel('Rechercher dans le tableau')
    .pressSequentially(MARQUE);
  const envoi = page.waitForRequest(r => r.url().includes('rotate_cw'));
  await page.locator(`a[href$="rotate_cw/${id}"]`).click();
  expect((await envoi).method()).toBe('POST');
  await page.waitForLoadState('load');
  await expect(page).toHaveURL(/attachments\/page/);
  expect(await enPaysage(page, id)).toBe(false);

  await page.goto(`/index.php/compta/journal_compte/${compte}`);
  await page.locator(`.attachment-icon[data-ecriture-id="${ecriture}"]`)
    .click();
  await page.locator(
    `.rotate-attachment-btn[data-direction="ccw"][data-id="${id}"]`).click();
  await expect(page.locator('.toast-body')).toBeVisible();
  expect(await enPaysage(page, id)).toBe(true);
});
