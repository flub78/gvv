/**
 * Association d'un relevé bancaire à un compte GVV, depuis le relevé importé.
 * Le compte et l'association sont créés par le test, puis supprimés.
 *
 * Usage:
 *   npx playwright test tests/rapprochements-association-compte.spec.js
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const RELEVE = path.join(__dirname, '../test-data/sample_bank_statement.csv');
const NOM = 'zpw' + Date.now();
const IBAN = 'ZZ00 ' + NOM;

let db;
let compte;

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  const [r] = await db.execute(
    'INSERT INTO comptes (nom, codec, saisie_par, club)'
    + " SELECT ?, '512', 'playwright', MIN(id) FROM sections WHERE id > 0",
    [NOM]);
  compte = r.insertId;
});

test.afterAll(async () => {
  await db.execute(
    'DELETE FROM associations_releve WHERE string_releve = ?', [IBAN]);
  await db.execute('DELETE FROM comptes WHERE nom = ?', [NOM]);
  await db.end();
});

/**
 * @feature Comptabilité
 * Scénario: Le compte choisi pour un relevé est retenu
 *   Étant donné un relevé importé d'une banque encore inconnue
 *   Quand le responsable choisit le compte correspondant à ce relevé
 *   Alors le relevé est présenté avec ce compte
 *   Et le choix n'est plus demandé
 */
test('chosen account is linked to the statement', async ({ page }) => {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login('testadmin', 'password');

  const contenu = fs.readFileSync(RELEVE, 'utf8')
    .replace('FR76 3000 3234 4521 6543 8532 123', IBAN);
  expect(contenu).toContain(IBAN);
  await page.goto('/index.php/rapprochements/select_releve');
  await page.locator('#userfile').setInputFiles({
    name: path.basename(RELEVE), mimeType: 'text/csv',
    buffer: Buffer.from(contenu),
  });
  await page.locator('#upload-btn').click();

  const choix = page.locator('select[name="compte_bank"]');
  await choix.waitFor({ state: 'attached' });
  await choix.selectOption(String(compte), { force: true });

  await expect(page.locator(`a[href*="journal_compte/${compte}"]`).first())
    .toBeVisible();
  await expect(choix).toHaveCount(0);
  const [lignes] = await db.execute(
    'SELECT id_compte_gvv FROM associations_releve WHERE string_releve = ?',
    [IBAN]);
  expect(lignes.map(l => l.id_compte_gvv)).toEqual([compte]);
});
