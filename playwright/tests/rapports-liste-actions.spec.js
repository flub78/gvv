const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const RAPPORT = `pw_rapport_${Date.now()}`;
const COPIE = `${RAPPORT}_clone`;
let db;

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  await db.query(
    'INSERT INTO reports (nom, titre, fields_list, align, width, landscape, `sql`)'
    + " VALUES (?, 'Rapport de test', 'valeur', 'left', '20', 0, 'select 4321 as valeur')",
    [RAPPORT]);
});

test.afterAll(async () => {
  await db.query('DELETE FROM reports WHERE nom IN (?, ?)', [RAPPORT, COPIE]);
  await db.end();
});

const existants = async () => (await db.query(
  'SELECT nom FROM reports WHERE nom IN (?, ?) ORDER BY nom', [RAPPORT, COPIE]))[0]
  .map((r) => r.nom);

/** Ouvre la liste et renvoie le bouton d'une action pour un rapport */
async function bouton(page, action, nom) {
  await page.goto('/index.php/reports/page');
  const filtre = page.locator('.dataTables_filter input').first();
  if (await filtre.count()) {
    await filtre.fill(nom);
    await filtre.press('End');
  }
  const ligne = page.locator('tr').filter({
    has: page.locator('td[data-field="nom"]', { hasText: new RegExp(`^\\s*${nom}\\s*$`) }),
  });
  return ligne.locator(`a[href*="/reports/${action}/"]`);
}

/**
 * @feature Exports
 * Scénario: Les boutons de la liste des rapports agissent sur le rapport choisi
 *   Étant donné un rapport défini par le club
 *   Quand un administrateur l'exécute, l'ouvre en modification, l'exporte, le duplique puis supprime la copie depuis la liste
 *   Alors chaque action porte sur ce rapport
 *   Et le rapport d'origine est conservé
 */
test('the report list buttons act on the chosen report', async ({ page }) => {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login('testadmin', 'password');

  await (await bouton(page, 'execute', RAPPORT)).click();
  await expect(page.locator('table')).toContainText('4321');

  await (await bouton(page, 'edit', RAPPORT)).click();
  await expect(page.locator('input[name="titre"]')).toHaveValue('Rapport de test');

  for (const format of ['csv', 'pdf']) {
    const lien = await (await bouton(page, format, RAPPORT)).getAttribute('href');
    const export_ = await page.request.get(lien);
    expect(export_.status()).toBe(200);
    const contenu = (await export_.body()).toString('latin1');
    if (format === 'csv') expect(contenu).toContain('4321');
    else expect(contenu.startsWith('%PDF')).toBe(true);
  }

  await (await bouton(page, 'clone_elt', RAPPORT)).click();
  await expect.poll(existants).toEqual([RAPPORT, COPIE]);

  page.once('dialog', (d) => d.accept());
  await (await bouton(page, 'delete', COPIE)).click();
  await expect.poll(existants).toEqual([RAPPORT]);
});
