/**
 * Envoi de plusieurs justificatifs pendant la saisie d'une écriture.
 * Le test crée ses comptes, son écriture et ses justificatifs, puis les
 * supprime.
 *
 * Usage:
 *   npx playwright test tests/justificatifs-envoi-multiple.spec.js
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const { randomUUID } = require('crypto');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { clubPath, refPath } = require('./helpers/gvvPaths');

let db;
let section;
let marque;
let charge;
let banque;

test.describe.configure({ mode: 'serial' });

test.beforeEach(async () => {
  // Unique même si deux exécutions démarrent à la même milliseconde
  marque = 'zpwenvoi' + randomUUID().replace(/-/g, '').slice(0, 16);
  db = await mysql.createConnection(DB_CONFIG);
  [[{ section }]] = await db.query(
    'SELECT MIN(id) AS section FROM sections WHERE id > 0');
  const creer = async (codec) => (await db.execute('INSERT INTO comptes'
    + " (nom, codec, actif, saisie_par, club) VALUES (?, ?, 1,"
    + " 'playwright', ?)", [marque, codec, section]))[0].insertId;
  charge = await creer('606');
  banque = await creer('512');
});

test.afterEach(async () => {
  const [lignes] = await db.execute(
    'SELECT id, file FROM attachments WHERE filename LIKE ?',
    [marque + '%']);
  for (const { id, file } of lignes) {
    fs.rmSync(refPath('uploads', file), { force: true });
    await db.execute('DELETE FROM attachments WHERE id = ?', [id]);
  }
  // Dépôts restés en attente
  const temp = clubPath('uploads', 'attachments', 'temp');
  for (const dossier of fs.existsSync(temp) ? fs.readdirSync(temp) : []) {
    const chemin = `${temp}/${dossier}`;
    if (!fs.statSync(chemin).isDirectory()) continue;
    const miens = fs.readdirSync(chemin).filter(f => f.includes(marque));
    miens.forEach(f => fs.rmSync(`${chemin}/${f}`));
    if (miens.length && !fs.readdirSync(chemin).length) fs.rmdirSync(chemin);
  }
  await db.execute('DELETE FROM ecritures WHERE description = ?', [marque]);
  await db.execute('DELETE FROM comptes WHERE nom = ?', [marque]);
  await db.end();
});

/** Ouvre la saisie d'une dépense et la remplit, sans la valider */
async function saisirDepense(page) {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login('testadmin', 'password', String(section));
  await page.goto('/index.php/compta/depenses');
  await page.evaluate(([c, b]) => {
    $('select[name="compte1"]').val(c).trigger('change');
    $('select[name="compte2"]').val(b).trigger('change');
  }, [String(charge), String(banque)]);
  const d = new Date();
  const deux = n => String(n).padStart(2, '0');
  await page.fill('input[name="date_op"]',
    `${deux(d.getDate())}/${deux(d.getMonth() + 1)}/${d.getFullYear()}`);
  await page.fill('input[name="montant"]', '1.23');
  await page.fill('textarea[name="description"]', marque);
}

/** Choisit plusieurs fichiers d'un coup et renvoie leurs noms */
async function joindre(page, nombre) {
  const noms = [];
  for (let i = 1; i <= nombre; i++) noms.push(`${marque}_${i}.csv`);
  await page.locator('#fileInput').setInputFiles(noms.map(name => ({
    name, mimeType: 'text/csv', buffer: Buffer.from(`piece;${name}\n`),
  })));
  return noms;
}

/** Noms des justificatifs enregistrés avec l'écriture du test */
async function justificatifs() {
  const [lignes] = await db.execute('SELECT a.filename FROM attachments a'
    + " JOIN ecritures e ON a.referenced_table = 'ecritures'"
    + ' AND a.referenced_id = e.id WHERE e.description = ?'
    + ' ORDER BY a.filename', [marque]);
  return lignes.map(l => l.filename);
}

/**
 * @feature Pièces jointes
 * Scénario: Tous les justificatifs choisis ensemble sont enregistrés
 *   Étant donné un trésorier qui saisit une dépense
 *   Quand il choisit cinq justificatifs en une seule fois
 *   Et qu'il valide la dépense une fois les fichiers reçus
 *   Alors les cinq justificatifs sont attachés à la dépense
 */
test('all files selected together are attached', async ({ page }) => {
  await saisirDepense(page);
  const noms = await joindre(page, 5);
  await expect(page.locator('#fileList .description-input')).toHaveCount(5);
  await page.click('#validate_continue');
  await expect(page.locator('body')).toContainText('créée avec succés');
  expect(await justificatifs()).toEqual(noms);
});

/**
 * @feature Pièces jointes
 * Scénario: Valider pendant l'envoi des justificatifs n'en perd aucun
 *   Étant donné un trésorier dont la connexion est lente
 *   Et qui vient de choisir trois justificatifs pour une dépense
 *   Quand il valide la dépense sans attendre la fin de l'envoi
 *   Alors il est averti que les fichiers sont en cours d'envoi
 *   Et la dépense est enregistrée ensuite avec ses trois justificatifs
 */
test('submitting during the upload keeps every file', async ({ page }) => {
  await saisirDepense(page);
  await page.route('**/compta/upload_temp_attachment', async route => {
    await new Promise(r => setTimeout(r, 700));
    await route.continue();
  });
  const noms = await joindre(page, 3);
  await page.click('#validate_continue', { noWaitAfter: true });
  await expect(page.getByText('Envoi des justificatifs en cours'))
    .toBeVisible();
  await expect(page.locator('body')).toContainText('créée avec succés');
  expect(await justificatifs()).toEqual(noms);
});

/**
 * @feature Pièces jointes
 * Scénario: Un justificatif refusé suspend la validation de la dépense
 *   Étant donné un trésorier qui a validé une dépense pendant l'envoi
 *   Quand l'envoi d'un des justificatifs échoue
 *   Alors il en est averti
 *   Et la dépense n'est pas enregistrée sans ce justificatif
 */
test('a failed upload holds the submission', async ({ page }) => {
  const messages = [];
  page.on('dialog', d => { messages.push(d.message()); return d.accept(); });
  await saisirDepense(page);
  let envois = 0;
  await page.route('**/compta/upload_temp_attachment', async route => {
    await new Promise(r => setTimeout(r, 400));
    if (++envois === 1) return route.abort();
    return route.continue();
  });
  await joindre(page, 2);
  await page.click('#validate_continue', { noWaitAfter: true });
  await expect(page.locator('#fileList .description-input')).toHaveCount(1);
  await expect(page.getByText('Envoi des justificatifs en cours'))
    .toBeHidden();
  expect(messages).toHaveLength(1);
  const [lignes] = await db.execute(
    'SELECT id FROM ecritures WHERE description = ?', [marque]);
  expect(lignes).toHaveLength(0);
});
