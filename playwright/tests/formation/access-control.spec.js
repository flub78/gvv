/**
 * Playwright Tests - Formation access control
 *
 * Regression test: a pilot could change the inscription id in the URL of
 * their progression sheet (formation_inscriptions/detail/<id>) and read the
 * training data of another pilot. Formation pages are now restricted to the
 * pilot themselves or to instructors / CA / RP / admins.
 *
 * Uses read-only access: no data is created or modified (the database is
 * only read, to know which inscriptions belong to the pilot).
 *
 * Prerequisites:
 *   - Feature flag gestion_formations enabled
 *   - abraracourcix (instructeur) and asterix (simple user) test users
 *     (see bin/create_test_users.sh)
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/formation/access-control.spec.js --reporter=line
 *
 * @feature Formation
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('../helpers/gvv-config');

const INSTRUCTEUR = { username: 'abraracourcix', password: 'password' };
const PILOTE = { username: 'asterix', password: 'password' };

async function login(page, user) {
  await page.goto('/index.php/auth/logout');
  await page.waitForLoadState('networkidle');
  await page.goto('/index.php/auth/login');
  await page.waitForLoadState('networkidle');
  await page.fill('input[name="username"]', user.username);
  await page.fill('input[name="password"]', user.password);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

async function inscriptionIds(page, url) {
  await page.goto(url);
  await page.waitForLoadState('networkidle');
  const hrefs = await page.locator('a[href*="formation_inscriptions/detail/"]')
    .evaluateAll(links => links.map(a => a.getAttribute('href')));
  return [...new Set(hrefs.map(h => h.match(/detail\/(\d+)/)[1]))];
}

test.describe('Formation access control', () => {

  /**
   * @feature Formation
   * Scénario: Un pilote ne peut pas lire la formation d'un autre pilote
   *   Étant donné un pilote qui suit une formation
   *   Et un autre pilote qui en suit une aussi
   *   Quand le premier pilote ouvre la fiche, la progression ou l'export de la formation de l'autre
   *   Alors l'accès lui est refusé
   *   Mais il accède toujours à ses propres formations
   */
  test('a pilot cannot read the formation of another pilot', async ({ page }) => {
    await login(page, INSTRUCTEUR);
    const allIds = await inscriptionIds(page, '/index.php/formation_inscriptions');

    await login(page, PILOTE);
    const ownIds = await inscriptionIds(page, '/index.php/formation_progressions/mes_formations');

    // mes_formations ne liste que les formations en cours : l'appartenance
    // d'une inscription se lit en base, pour ne pas prendre une formation
    // close d'asterix pour celle d'un autre pilote.
    const db = await mysql.createConnection(DB_CONFIG);
    let ownAll;
    try {
      const [rows] = await db.query(
        'SELECT id FROM formation_inscriptions WHERE pilote_id = ?', [PILOTE.username]);
      ownAll = rows.map(r => String(r.id));
    } finally {
      await db.end();
    }
    const otherId = allIds.find(id => !ownAll.includes(id));
    test.skip(!otherId, 'No inscription of another pilot found');

    for (const url of [
      `/index.php/formation_inscriptions/detail/${otherId}`,
      `/index.php/formation_progressions/fiche/${otherId}`,
      `/index.php/formation_progressions/export_pdf/${otherId}`,
    ]) {
      const response = await page.goto(url);
      expect(response.status(), url).toBe(403);
    }

    // The pilot still has access to their own formations
    if (ownIds.length > 0) {
      const response = await page.goto(`/index.php/formation_inscriptions/detail/${ownIds[0]}`);
      expect(response.status()).toBe(200);
    }
  });

  /**
   * Scénario: Un simple pilote n'accède pas à la gestion des formations
   *   Étant donné un pilote qui n'est pas instructeur
   *   Quand il veut ouvrir les pages de gestion des formations
   *   Alors l'accès lui est refusé
   *   Et il peut consulter ses propres formations
   */
  test('a simple pilot cannot access the formation management pages', async ({ page }) => {
    await login(page, PILOTE);

    for (const url of [
      '/index.php/formation_inscriptions',
      '/index.php/formation_inscriptions/ouvrir',
      '/index.php/formation_progressions',
      '/index.php/formation_seances',
      '/index.php/formation_seances/libres',
      '/index.php/formation_seances_theoriques',
      '/index.php/formation_rapports',
    ]) {
      const response = await page.goto(url);
      expect(response.status(), url).toBe(403);
    }

    const response = await page.goto('/index.php/formation_progressions/mes_formations');
    expect(response.status()).toBe(200);
  });

  /**
   * Scénario: Un instructeur accède aux formations
   *   Étant donné un instructeur connecté
   *   Quand il ouvre une formation, sa fiche de progression, les séances et les rapports
   *   Alors toutes ces pages lui sont accessibles
   */
  test('an instructor can still access the formation pages', async ({ page }) => {
    await login(page, INSTRUCTEUR);
    const allIds = await inscriptionIds(page, '/index.php/formation_inscriptions');
    test.skip(allIds.length === 0, 'No inscription found');

    for (const url of [
      `/index.php/formation_inscriptions/detail/${allIds[0]}`,
      `/index.php/formation_progressions/fiche/${allIds[0]}`,
      '/index.php/formation_seances',
      '/index.php/formation_rapports',
    ]) {
      const response = await page.goto(url);
      expect(response.status(), url).toBe(200);
    }
  });
});
