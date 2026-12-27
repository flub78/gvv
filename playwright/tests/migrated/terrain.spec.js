/**
 * Terrain (Airfield) CRUD Tests - Migrated from Dusk to Playwright
 *
 * Original Dusk test: /home/frederic/git/dusk_gvv/tests/Browser/TerrainTest.php
 *
 * Tests complete CRUD operations for terrain (airfield) management:
 * - Create new terrains
 * - Verify duplicate creation fails with error message
 * - Delete terrains
 * - Check the presence of its own airfields in the list after each operation
 *   (never the total: other tests create and delete airfields meanwhile)
 *
 * Usage:
 *   npx playwright test tests/migrated/terrain.spec.js
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('../helpers/LoginPage');
const { deleteViaApp } = require('../helpers/csrf');

// Test configuration
const TEST_USER = 'testadmin';
const TEST_PASSWORD = 'password';

/**
 * Generate unique terrain data to avoid conflicts
 */
function generateTestTerrains() {
  const timestamp = Date.now().toString().slice(-6); // Last 6 digits
  return [
    {
      oaci: `T${timestamp}A`,
      nom: `Test Terrain A ${timestamp}`,
      freq1: '123.45',
      comment: 'Playwright test terrain A'
    },
    {
      oaci: `T${timestamp}B`,
      nom: `Test Terrain B ${timestamp}`,
      freq1: '123.45',
      comment: 'Playwright test terrain B'
    }
  ];
}

/**
 * Vérifie que la liste des terrains contient le terrain une seule fois, ou
 * qu'elle ne le contient pas.
 * @param {Page} page - Playwright page object
 * @param {LoginPage} loginPage - LoginPage helper
 * @param {string} oaci - OACI code to search for
 * @param {boolean} present - expected presence
 */
async function expectTerrain(page, loginPage, oaci, present) {
  await loginPage.goto('terrains/page');
  // Recherche de la liste, et non celle du menu
  const recherche = page.locator('.dataTables_filter input');
  await recherche.waitFor({ state: 'visible' });
  // La liste garde la recherche précédente : on repart d'un champ vide
  await recherche.fill('');
  await recherche.pressSequentially(oaci);
  await expect(recherche).toHaveValue(oaci);

  // Filtrée, la liste n'a plus qu'une ligne : le terrain, ou « aucun élément »
  await expect(page.locator('table.datatable tbody tr')).toHaveCount(1);
  await expect(page.locator('table.datatable td[data-field="oaci"]')
    .filter({ hasText: oaci })).toHaveCount(present ? 1 : 0);
}

/**
 * Helper function to create a terrain
 * @param {Page} page - Playwright page object
 * @param {LoginPage} loginPage - LoginPage helper
 * @param {Object} terrain - Terrain data
 */
async function createTerrain(page, loginPage, terrain) {
  // Navigate to create page
  await loginPage.goto('terrains/create');
  await page.waitForLoadState('domcontentloaded');
  await page.waitForTimeout(500);

  // Verify we're on the create page
  await loginPage.assertText('Code OACI');
  await loginPage.screenshot(`before_create_${terrain.oaci}`);

  // Fill the form
  await page.fill('input[name="oaci"]', terrain.oaci);
  await page.fill('input[name="nom"]', terrain.nom);
  await page.fill('input[name="freq1"]', terrain.freq1);

  // Try both selectors for comment field
  const commentField = page.locator('textarea[name="comment"]').or(page.locator('input[name="comment"]'));
  await commentField.fill(terrain.comment);

  await loginPage.screenshot(`after_fill_${terrain.oaci}`);

  // Scroll to validate button and click it
  const validateButton = page.locator('#validate');
  await validateButton.scrollIntoViewIfNeeded();
  await validateButton.waitFor({ state: 'visible' });
  await validateButton.click();

  // Wait for redirect
  await page.waitForLoadState('domcontentloaded');
  await page.waitForTimeout(1500);

  await loginPage.screenshot(`after_submit_${terrain.oaci}`);

  // Check if we're back on terrains page or if there's an error
  const hasError = await page.locator('.alert-danger, .error, text=/erreur/i').isVisible({ timeout: 1000 }).catch(() => false);
  if (hasError) {
    const errorText = await page.locator('.alert-danger, .error').first().textContent().catch(() => 'Unknown error');
    console.log(`⚠️  Error creating terrain ${terrain.oaci}: ${errorText}`);
  }

  // Should be back on the terrains page
  await loginPage.assertText('Terrains');
}

/**
 * Helper function to delete a terrain
 * @param {Page} page - Playwright page object
 * @param {LoginPage} loginPage - LoginPage helper
 * @param {string} oaci - OACI code of terrain to delete
 */
async function deleteTerrain(page, loginPage, oaci) {
  // Suppression par POST, comme le bouton de la liste, puis retour à la liste
  await deleteViaApp(page, 'terrains', oaci);
  await loginPage.goto('terrains/page');
  await page.waitForLoadState('domcontentloaded');
  await page.waitForTimeout(1000);

  // Should be back on the terrains page
  await loginPage.assertText('Terrains');
}

test.describe('GVV Terrain CRUD Tests (Migrated from Dusk)', () => {

  /**
   * Scénario: Créer des terrains, refuser les doublons, puis les supprimer
   *   Étant donné un administrateur connecté
   *   Quand il crée deux terrains
   *   Alors chacun apparaît une fois dans la liste
   *   Quand il crée de nouveau un terrain qui existe déjà
   *   Alors un message lui indique que l'élément existe déjà
   *   Et le terrain n'apparaît toujours qu'une fois
   *   Quand il supprime ces terrains
   *   Alors ils n'apparaissent plus dans la liste
   */
  test('should complete full CRUD workflow for terrains', async ({ page }) => {
    test.setTimeout(120000);
    const loginPage = new LoginPage(page);
    const terrains = generateTestTerrains();

    await loginPage.open();
    await loginPage.login(TEST_USER, TEST_PASSWORD);

    try {
      for (const terrain of terrains) {
        await expectTerrain(page, loginPage, terrain.oaci, false);
        await createTerrain(page, loginPage, terrain);
        await expectTerrain(page, loginPage, terrain.oaci, true);
      }

      for (const terrain of terrains) {
        await loginPage.goto('terrains/create');
        await page.fill('input[name="oaci"]', terrain.oaci);
        await page.fill('input[name="nom"]', terrain.nom);
        await page.fill('input[name="freq1"]', terrain.freq1);
        await page.fill('textarea[name="comment"], input[name="comment"]', terrain.comment);
        await page.locator('#validate').click();

        await expect(page.locator('text=/élément existe déjà/i').first()).toBeVisible();
        await expectTerrain(page, loginPage, terrain.oaci, true);
      }

      for (const terrain of terrains) {
        await deleteTerrain(page, loginPage, terrain.oaci);
        await expectTerrain(page, loginPage, terrain.oaci, false);
      }
    } finally {
      // Sans effet si le test est allé au bout
      for (const terrain of terrains) {
        await deleteViaApp(page, 'terrains', terrain.oaci);
      }
    }

    await loginPage.logout();
  });

  /**
   * Scénario: Créer puis supprimer un terrain
   *   Étant donné un administrateur connecté
   *   Quand il crée un terrain
   *   Alors ce terrain apparaît dans la liste
   *   Quand il le supprime
   *   Alors ce terrain n'apparaît plus dans la liste
   */
  test('should create single terrain successfully', async ({ page }) => {
    const loginPage = new LoginPage(page);
    const timestamp = Date.now().toString().slice(-6);
    const testTerrain = {
      oaci: `TZ${timestamp}`,
      nom: `Test Terrain ${timestamp}`,
      freq1: '118.50',
      comment: 'Playwright temporary test terrain'
    };

    await loginPage.open();
    await loginPage.login(TEST_USER, TEST_PASSWORD);

    try {
      await createTerrain(page, loginPage, testTerrain);
      await expectTerrain(page, loginPage, testTerrain.oaci, true);

      await deleteTerrain(page, loginPage, testTerrain.oaci);
      await expectTerrain(page, loginPage, testTerrain.oaci, false);
    } finally {
      await deleteViaApp(page, 'terrains', testTerrain.oaci);
    }

    await loginPage.logout();
  });

  /**
   * Scénario: Consulter la liste des terrains
   *   Étant donné un administrateur connecté
   *   Quand il ouvre la page des terrains
   *   Alors la liste des terrains est affichée
   */
  test('should verify terrains page is accessible', async ({ page }) => {
    const loginPage = new LoginPage(page);

    await loginPage.open();
    await loginPage.login(TEST_USER, TEST_PASSWORD);

    // Navigate to terrains page
    await loginPage.goto('terrains/page');

    // Verify page elements
    await loginPage.assertText('Terrains');

    // Verify table exists
    const tableExists = await page.locator('table').count() > 0;
    expect(tableExists).toBeTruthy();
    console.log('✓ Terrains page is accessible and contains table');

    await loginPage.logout();
  });

});
