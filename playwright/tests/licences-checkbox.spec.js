const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');

/**
 * Test pour vérifier le fonctionnement des checkboxes dans l'interface licences/per_year
 *
 * Ce test vérifie que:
 * 1. L'interface affiche correctement des checkboxes
 * 2. Cocher une checkbox crée une licence (appelle licences/set)
 * 3. Décocher une checkbox supprime une licence (appelle licences/switch_it)
 * 4. Les requêtes AJAX fonctionnent correctement
 *
 * Les cases cochées et décochées sont celles du compte de test PILOTE, jamais
 * celles d'un membre du club : ses licences sont relevées avant les tests et
 * remises telles quelles après, même en cas d'échec.
 */

const PILOTE = 'testuser';

let db;
let licencesAvant = [];

/** Ouvre la vue globale et renvoie la première case du compte de test */
async function caseDuPilote(page) {
  await page.goto('/index.php/licences/per_year');
  await page.waitForLoadState('networkidle');

  // Les licence-checkbox sont dans l'onglet Vue globale, pas dans l'onglet par défaut
  await page.click('#tab-global');
  await page.waitForSelector('#pane-global.show.active');

  // La liste est paginée : on la filtre sur le nom du compte de test
  const [[membre]] = await db.query('SELECT mnom FROM membres WHERE mlogin = ?', [PILOTE]);
  const table = await page.locator('table:has(input.licence-checkbox)')
    .first().getAttribute('id');
  const recherche = page.locator(`input[aria-controls="${table}"]`);
  if (await recherche.count() > 0) {
    // DataTables filtre au relâchement d'une touche
    await recherche.first().fill(membre.mnom);
    await recherche.first().press('End');
  }
  const box = page.locator(
    `input.licence-checkbox[data-pilote="${PILOTE}"]`).first();
  await expect(box).toBeVisible();
  return box;
}

/** Fixe en base l'état de la licence que porte la case */
async function fixerLicence(box, presente) {
  const year = await box.getAttribute('data-year');
  const type = await box.getAttribute('data-type');
  await db.query('DELETE FROM licences WHERE pilote = ? AND year = ? AND type = ?',
    [PILOTE, year, type]);
  if (presente) {
    await db.query(
      'INSERT INTO licences (pilote, type, year, date, comment) VALUES (?, ?, ?, CURDATE(), ?)',
      [PILOTE, type, year, 'Licence de test Playwright']);
  }
  return { year, type };
}

test.describe('Licences Checkbox Interface', () => {
  // Les tests partagent les licences du compte de test : en série
  test.describe.configure({ mode: 'serial' });
  let loginPage;

  test.beforeAll(async () => {
    db = await mysql.createConnection(DB_CONFIG_EXACT);
    [licencesAvant] = await db.query('SELECT * FROM licences WHERE pilote = ?', [PILOTE]);
  });

  test.afterAll(async () => {
    await db.query('DELETE FROM licences WHERE pilote = ?', [PILOTE]);
    for (const licence of licencesAvant) {
      await db.query('INSERT INTO licences SET ?', [licence]);
    }
    await db.end();
  });

  test.beforeEach(async ({ page }) => {
    loginPage = new LoginPage(page);

    await loginPage.open();
    await loginPage.login('testadmin', 'password', '1'); // Section Planeur
    await loginPage.verifyLoggedIn();
  });

  test.afterEach(async ({ page }) => {
    if (!page.isClosed()) {
      await loginPage.logout();
    }
  });

  /**
   * @feature Cotisations et licences
   * Scénario: Le tableau des licences présente une case par membre et par année
   *   Étant donné un administrateur connecté
   *   Quand il ouvre la vue globale des licences
   *   Alors chaque membre a une case par année, qui indique son année et son type de licence
   */
  test('should display licences page with checkboxes', async ({ page }) => {
    const box = await caseDuPilote(page);

    await expect(page.locator('h3:has-text("Licences")')).toBeVisible();
    await expect(box).toHaveAttribute('data-pilote', PILOTE);
    await expect(box).toHaveAttribute('data-year');
    await expect(box).toHaveAttribute('data-type');
  });

  /**
   * @feature Cotisations et licences
   * Scénario: Cocher une case enregistre la licence
   *   Étant donné un membre sans licence pour une année
   *   Quand l'administrateur coche sa case pour cette année
   *   Alors la licence est enregistrée
   *   Et la case reste cochée
   */
  test('should create licence when checking empty checkbox', async ({ page }) => {
    let box = await caseDuPilote(page);
    const { year, type } = await fixerLicence(box, false);
    box = await caseDuPilote(page);
    await expect(box).not.toBeChecked();

    const responsePromise = page.waitForResponse(
      response => response.url().includes(`licences/set/${PILOTE}/${year}/${type}`)
    );
    await box.check();
    expect((await responsePromise).status()).toBe(200);

    await expect(box).toBeChecked();
    const [rows] = await db.query(
      'SELECT id FROM licences WHERE pilote = ? AND year = ? AND type = ?',
      [PILOTE, year, type]);
    expect(rows.length).toBe(1);
  });

  /**
   * @feature Cotisations et licences
   * Scénario: Décocher une case retire la licence
   *   Étant donné un membre qui a une licence pour une année
   *   Quand l'administrateur décoche sa case pour cette année
   *   Alors la licence est retirée
   *   Et la case reste décochée
   */
  test('should delete licence when unchecking checked checkbox', async ({ page }) => {
    let box = await caseDuPilote(page);
    const { year, type } = await fixerLicence(box, true);
    box = await caseDuPilote(page);
    await expect(box).toBeChecked();

    const responsePromise = page.waitForResponse(
      response => response.url().includes(`licences/switch_it/${PILOTE}/${year}/${type}`)
    );
    await box.uncheck();
    expect((await responsePromise).status()).toBe(200);

    await expect(box).not.toBeChecked();
    const [rows] = await db.query(
      'SELECT id FROM licences WHERE pilote = ? AND year = ? AND type = ?',
      [PILOTE, year, type]);
    expect(rows.length).toBe(0);
  });

  /**
   * @feature Cotisations et licences
   * Scénario: Cocher puis décocher une case revient à l'état de départ
   *   Étant donné un membre sans licence pour une année
   *   Quand l'administrateur coche puis décoche sa case pour cette année
   *   Alors la case est décochée
   *   Et le membre n'a pas de licence pour cette année
   */
  test('should toggle licence multiple times', async ({ page }) => {
    let box = await caseDuPilote(page);
    const { year, type } = await fixerLicence(box, false);
    box = await caseDuPilote(page);
    await expect(box).not.toBeChecked();

    await box.check();
    await expect(box).toBeChecked();
    await expect.poll(async () => (await db.query(
      'SELECT id FROM licences WHERE pilote = ? AND year = ? AND type = ?',
      [PILOTE, year, type]))[0].length).toBe(1);

    await box.uncheck();
    await expect(box).not.toBeChecked();
    await expect.poll(async () => (await db.query(
      'SELECT id FROM licences WHERE pilote = ? AND year = ? AND type = ?',
      [PILOTE, year, type]))[0].length).toBe(0);
  });
});
