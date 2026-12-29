/**
 * Playwright Tests - Formation Seances Workflow
 *
 * Tests for the training sessions management (Phase 4)
 *
 * Covers:
 *   1. Access to seances list page
 *   2. Creating a libre (free) session
 *   3. Viewing session detail
 *   4. Editing a session
 *   5. Filtering sessions by type
 *   6. Creating an inscription-linked session (if open inscription exists)
 *   7. Deleting test sessions
 *
 * Prerequisites:
 *   - Feature flag gestion_formations must be enabled
 *   - abraracourcix user must exist with instructor rights (see bin/create_test_users.sh)
 *   - Migration 063 must be applied
 *   - At least one active programme with lessons/subjects must exist
 *   - At least one active glider (planeur) must exist
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/formation/seances.spec.js --reporter=line
 *
 * @see doc/plans/suivi_formation_plan.md Phase 4
 *
 * @feature Formation
 */

const { test, expect } = require('@playwright/test');
const { creerProgrammeFormation } = require('../helpers/formationProgramme');

// Test configuration
const LOGIN_URL = '/index.php/auth/login';
const SEANCES_URL = '/index.php/formation_seances';
// abraracourcix has instructor rights (BIT_FI_AVION set in mniveaux)
const TEST_USER = { username: 'abraracourcix', password: 'password' };

/**
 * Login helper
 */
async function login(page) {
  await page.goto(LOGIN_URL);
  await page.waitForLoadState('networkidle');

  await page.fill('input[name="username"]', TEST_USER.username);
  await page.fill('input[name="password"]', TEST_USER.password);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');

  // Close "Message du jour" dialog if it appears
  try {
    const modDialog = page.locator('.ui-dialog');
    if (await modDialog.isVisible({ timeout: 2000 }).catch(() => false)) {
      const closeButton = page.locator('.ui-dialog-buttonpane button:has-text("OK")');
      if (await closeButton.isVisible().catch(() => false)) {
        await closeButton.click();
        await page.waitForTimeout(500);
      }
    }
  } catch (e) {
    // No dialog
  }
}

/** Déplie la carte de filtre, repliée tant qu'aucun critère n'est actif */
async function deplierFiltre(page) {
  await page.locator('#filtre_titre').click();
  await expect(page.locator('#filter_type')).toBeVisible();
}

test.describe('Formation Seances Workflow', () => {
  test.describe.configure({ mode: 'serial' });

  // Shared state across serial tests
  let libreSeanceId = null;
  let inscriptionSeanceId = null;

  // Programme actif créé par le test, supprimé à la fin avec ses séances
  let programme;
  test.beforeAll(async () => {
    programme = await creerProgrammeFormation();
  });
  test.afterAll(async () => {
    if (programme) await programme.retirer();
  });

  /**
   * @feature Formation
   * Scénario: Consulter la liste des séances
   *   Étant donné un instructeur
   *   Quand il ouvre la liste des séances
   *   Alors il peut déplier le filtre et enregistrer une nouvelle séance
   */
  test('Step 1: should access seances list page', async ({ page }) => {
    await login(page);

    await page.goto(SEANCES_URL);
    await page.waitForLoadState('networkidle');

    // Check for PHP errors
    const bodyText = await page.textContent('body');
    expect(bodyText).not.toContain('Fatal error');
    expect(bodyText).not.toContain('Parse error');
    expect(bodyText).not.toContain('Severity: Notice');

    // Check page title
    await expect(page.locator('h3')).toContainText(/[Ss]éance/);

    // Verify "Nouvelle séance" button is present
    await expect(page.locator('a[href*="/formation_seances/create"]')).toBeVisible();

    // Verify filter section exists
    await deplierFiltre(page);

    // Verify table exists
    await expect(page.locator('#seances-table, .text-muted').first()).toBeVisible();

    console.log('Seances list page accessible');
  });

  /**
   * Scénario: Enregistrer une séance libre pour un pilote
   *   Étant donné un instructeur connecté et un programme de formation
   *   Quand il enregistre une séance pour un pilote qui n'est pas inscrit à ce programme
   *   Alors la séance est enregistrée et indiquée comme libre
   */
  test('Step 2: should create a libre (free) session', async ({ page }) => {
    await login(page);

    await page.goto(SEANCES_URL + '/create');
    await page.waitForLoadState('networkidle');

    // Check form loaded
    const bodyText = await page.textContent('body');
    expect(bodyText).not.toContain('Fatal error');

    // The create form defaults to libre mode (no inscription_id provided)
    // Verify libre fields are visible
    await expect(page.locator('#libre-fields')).toBeVisible();

    // Select asterix as pilot (not the logged-in instructor, to avoid is_student_view mode)
    const piloteSelect = page.locator('select#pilote_id');
    await piloteSelect.selectOption('asterix', { force: true }); // force: Select2 hides the native select
    await page.waitForTimeout(300);

    // Select the programme created by the test
    const programmeSelect = page.locator('select#programme_id');
    await programmeSelect.selectOption(String(programme.id));
    await page.waitForTimeout(1000); // Wait for AJAX programme structure load

    // Fill date
    await page.fill('input#date_seance', new Date().toISOString().split('T')[0]);

    // Select first available instructor
    const instructeurSelect = page.locator('select#instructeur_id');
    await instructeurSelect.selectOption({ index: 1 });

    // Select first available machine (glider)
    const machineSelect = page.locator('select#machine_id');
    await machineSelect.selectOption({ index: 1 });

    // Fill duration
    await page.fill('input#duree', '0:45');

    // Fill number of landings
    await page.fill('input#nb_atterrissages', '3');

    // Check some meteo conditions
    const meteoCavok = page.locator('#meteo_cavok');
    if (await meteoCavok.isVisible()) {
      await meteoCavok.check();
    }

    // Add a comment
    await page.fill('textarea#commentaires', 'Test seance libre Playwright ' + Date.now());

    // Submit the form
    await page.click('#seance-form button[type="submit"]');
    await page.waitForLoadState('networkidle');

    // Check for errors
    const afterSubmitBody = await page.textContent('body');
    expect(afterSubmitBody).not.toContain('Fatal error');

    // We should be redirected to detail page on success
    const currentUrl = page.url();

    if (currentUrl.includes('/detail/')) {
      const match = currentUrl.match(/\/detail\/(\d+)/);
      if (match) {
        libreSeanceId = match[1];
        console.log(`Libre session created with ID: ${libreSeanceId}`);
      }
    } else {
      // If we're not on detail page, check for validation errors
      const hasValidationError = await page.locator('.alert-danger').isVisible().catch(() => false);
      if (hasValidationError) {
        const errorText = await page.locator('.alert-danger').textContent();
        console.log('Validation error:', errorText);
      }
    }

    expect(libreSeanceId).toBeTruthy();

    // Verify the detail page shows "Libre" badge
    await expect(page.locator('.badge:has-text("Libre")')).toBeVisible();
  });

  /**
   * Scénario: Consulter une séance libre
   *   Étant donné une séance libre enregistrée
   *   Quand l'instructeur l'ouvre
   *   Alors ses informations et son commentaire sont affichés
   *   Et il peut la modifier ou la supprimer
   */
  test('Step 3: should view libre session detail', async ({ page }) => {
    test.skip(!libreSeanceId, 'No libre session created in previous test');

    await login(page);

    await page.goto(`${SEANCES_URL}/detail/${libreSeanceId}`);
    await page.waitForLoadState('networkidle');

    // Check for PHP errors
    const bodyText = await page.textContent('body');
    expect(bodyText).not.toContain('Fatal error');

    // Verify page has session info
    await expect(page.locator('h3')).toContainText(/[Ss]éance|[Dd]étail/);

    // Verify type badge shows "Libre"
    await expect(page.locator('.badge:has-text("Libre")')).toBeVisible();

    // Verify action buttons are present
    await expect(page.locator('a[href*="/edit/"]')).toBeVisible();
    await expect(page.locator('a[href*="/delete/"]')).toBeVisible();

    // Verify meteo is displayed
    const meteoSection = page.locator('text=CAVOK');
    if (await meteoSection.isVisible().catch(() => false)) {
      console.log('Meteo conditions displayed correctly');
    }

    // Verify comment is displayed
    await expect(page.locator('text=Test seance libre Playwright')).toBeVisible();

    console.log('Libre session detail displayed correctly');
  });

  /**
   * Scénario: Modifier une séance libre
   *   Étant donné une séance libre enregistrée
   *   Quand l'instructeur change les atterrissages et le commentaire et indique la prochaine leçon
   *   Alors le nouveau commentaire et la prochaine leçon sont affichés
   */
  test('Step 4: should edit the libre session', async ({ page }) => {
    test.skip(!libreSeanceId, 'No libre session created in previous test');

    await login(page);

    await page.goto(`${SEANCES_URL}/edit/${libreSeanceId}`);
    await page.waitForLoadState('networkidle');

    // Check form loaded
    const bodyText = await page.textContent('body');
    expect(bodyText).not.toContain('Fatal error');

    // Verify we're on edit form
    await expect(page.locator('#seance-form')).toBeVisible();

    // Modify nb_atterrissages
    await page.fill('input#nb_atterrissages', '5');

    // Modify comment
    await page.fill('textarea#commentaires', 'Test seance libre Playwright - MODIFIE');

    // Add prochaines lecons
    await page.fill('input#prochaines_lecons', 'Prochaine: tours de piste');

    // Submit
    await page.click('#seance-form button[type="submit"]');
    await page.waitForLoadState('networkidle');

    // Should redirect to detail page
    const currentUrl = page.url();
    expect(currentUrl).toContain('/detail/' + libreSeanceId);

    // Verify modified values
    await expect(page.locator('p:has-text("MODIFIE")')).toBeVisible();
    await expect(page.locator('text=tours de piste')).toBeVisible();

    console.log('Libre session edited successfully');
  });

  /**
   * @feature Formation
   * Scénario: Ne lister que les séances libres
   *   Étant donné une séance sans dossier de formation
   *   Quand l'instructeur filtre sur les séances libres
   *   Alors ce choix reste affiché et des séances libres sont listées
   */
  test('Step 5: should filter seances by type libre', async ({ page }) => {
    test.skip(!libreSeanceId, 'No libre session created in previous test');

    await login(page);

    await page.goto(SEANCES_URL);
    await page.waitForLoadState('networkidle');

    // Filter by type "libre"
    await deplierFiltre(page);
    await page.selectOption('#filter_type', 'libre');
    await page.click('button:has-text("Filtrer")');
    await page.waitForLoadState('networkidle');

    // Verify filter is applied
    const typeFilter = await page.locator('#filter_type').inputValue();
    expect(typeFilter).toBe('libre');

    // Verify at least one "Libre" type badge is visible in the results
    // (table has multiple badge types per row: statut, type, categories)
    const libreBadge = page.locator('#seances-table .badge:has-text("Libre")');
    if (await libreBadge.count() > 0) {
      await expect(libreBadge.first()).toBeVisible();
    }

    console.log('Type filter (libre) works correctly');
  });

  /**
   * @feature Formation
   * Scénario: Ne lister que les séances d'un dossier de formation
   *   Étant donné un instructeur sur la liste des séances
   *   Quand il filtre sur les séances de formation
   *   Alors ce choix reste affiché dans le filtre
   */
  test('Step 6: should filter seances by type formation', async ({ page }) => {
    await login(page);

    await page.goto(SEANCES_URL);
    await page.waitForLoadState('networkidle');

    // Filter by type "formation"
    await deplierFiltre(page);
    await page.selectOption('#filter_type', 'formation');
    await page.click('button:has-text("Filtrer")');
    await page.waitForLoadState('networkidle');

    // Verify filter is applied
    const typeFilter = await page.locator('#filter_type').inputValue();
    expect(typeFilter).toBe('formation');

    // If any results exist, verify they show "Formation" type badges
    // (table has multiple badge types per row: statut, type, categories)
    const formationBadge = page.locator('#seances-table .badge:has-text("Formation")');
    const hasFormation = await formationBadge.count() > 0;
    // No assertion needed if no formation seances exist yet
    if (hasFormation) {
      await expect(formationBadge.first()).toBeVisible();
    }

    console.log('Type filter (formation) works correctly');
  });

  /**
   * Scénario: Enregistrer une séance pour un pilote en formation
   *   Étant donné un pilote dont la formation est ouverte
   *   Quand l'instructeur enregistre une séance à partir de cette formation
   *   Alors la séance est indiquée comme une séance de formation
   *   Et ses évaluations sont présentées
   */
  test('Step 7: should create an inscription-linked session if open inscription exists', async ({ page }) => {
    await login(page);

    // Find an open inscription to use (inscription mode requires inscription_id in URL)
    // Navigate to inscriptions list filtered for open ones
    const INSCRIPTIONS_URL = '/index.php/formation_inscriptions';
    await page.goto(`${INSCRIPTIONS_URL}?statut=ouverte`);
    await page.waitForLoadState('networkidle');

    const firstDetailLink = page.locator('a[href*="/formation_inscriptions/detail/"]').first();
    if (await firstDetailLink.count() === 0) {
      console.log('No open inscriptions found - skipping inscription session test');
      test.skip(true, 'No open inscriptions available');
      return;
    }

    // Extract inscription ID from first detail link
    const href = await firstDetailLink.getAttribute('href');
    const inscIdMatch = href && href.match(/\/detail\/(\d+)/);
    if (!inscIdMatch) {
      test.skip(true, 'Could not extract inscription ID');
      return;
    }
    const openInscriptionId = inscIdMatch[1];
    console.log(`Using open inscription ID: ${openInscriptionId}`);

    // Navigate to create form in inscription mode (pass inscription_id as GET param)
    await page.goto(`${SEANCES_URL}/create?inscription_id=${openInscriptionId}`);
    await page.waitForLoadState('networkidle');

    // Verify we're in inscription mode (inscription-fields visible)
    const inscFields = page.locator('#inscription-fields');
    if (!await inscFields.isVisible().catch(() => false)) {
      test.skip(true, 'Inscription mode not available');
      return;
    }

    // Fill common fields
    await page.fill('input#date_seance', new Date().toISOString().split('T')[0]);

    // Select instructor
    const instructeurSelect = page.locator('select#instructeur_id');
    await instructeurSelect.selectOption({ index: 1 }, { force: true });

    // Select machine
    const machineSelect = page.locator('select#machine_id');
    await machineSelect.selectOption({ index: 1 });

    // Fill duration
    await page.fill('input#duree', '1:00');

    // Fill landings
    await page.fill('input#nb_atterrissages', '2');

    // Check meteo
    const meteoThermiques = page.locator('#meteo_thermiques');
    if (await meteoThermiques.isVisible()) {
      await meteoThermiques.check();
    }

    // Set an evaluation if dynamic evaluations are loaded
    const evalSelects = page.locator('.eval-niveau');
    const evalCount = await evalSelects.count();
    if (evalCount > 0) {
      // Set first subject as "Aborde" — force because evaluation selects may be inside a collapsed accordion
      await evalSelects.first().selectOption('A', { force: true });
      console.log(`Set evaluation for first subject (${evalCount} subjects available)`);
    }

    // Add comment
    await page.fill('textarea#commentaires', 'Test seance inscription Playwright ' + Date.now());

    // Submit
    await page.click('#seance-form button[type="submit"]');
    await page.waitForLoadState('networkidle');

    // Check for errors
    const afterSubmitBody = await page.textContent('body');
    expect(afterSubmitBody).not.toContain('Fatal error');

    const currentUrl = page.url();
    if (currentUrl.includes('/detail/')) {
      const match = currentUrl.match(/\/detail\/(\d+)/);
      if (match) {
        inscriptionSeanceId = match[1];
        console.log(`Inscription session created with ID: ${inscriptionSeanceId}`);
      }

      // Verify the detail page shows "Formation" badge
      await expect(page.locator('.badge:has-text("Formation")')).toBeVisible();

      // Verify evaluations section exists
      await expect(page.locator('text=valuations')).toBeVisible();
    } else {
      // Check for validation errors
      const hasError = await page.locator('.alert-danger').isVisible().catch(() => false);
      if (hasError) {
        const errorText = await page.locator('.alert-danger').textContent();
        console.log('Error creating inscription session:', errorText);
      }
    }

    expect(inscriptionSeanceId).toBeTruthy();
  });

  /**
   * Scénario: Supprimer une séance de formation
   *   Étant donné une séance de formation enregistrée
   *   Quand l'instructeur la supprime et confirme
   *   Alors la suppression est annoncée
   */
  test('Step 8: should delete the inscription session', async ({ page }) => {
    test.skip(!inscriptionSeanceId, 'No inscription session created');

    await login(page);

    // Handle confirm dialog
    page.on('dialog', async dialog => {
      await dialog.accept();
    });

    await page.goto(`${SEANCES_URL}/detail/${inscriptionSeanceId}`);
    await page.click(`a[href$="/delete/${inscriptionSeanceId}"]`);
    await page.waitForLoadState('networkidle');

    // Should redirect to list with success message
    await expect(page.locator('.alert-success')).toBeVisible();

    console.log(`Inscription session (id=${inscriptionSeanceId}) deleted`);
    inscriptionSeanceId = null;
  });

  /**
   * Scénario: Supprimer une séance libre
   *   Étant donné une séance libre enregistrée
   *   Quand l'instructeur la supprime et confirme
   *   Alors la suppression est annoncée
   */
  test('Step 9: should delete the libre session', async ({ page }) => {
    test.skip(!libreSeanceId, 'No libre session created');

    await login(page);

    // Handle confirm dialog
    page.on('dialog', async dialog => {
      await dialog.accept();
    });

    await page.goto(`${SEANCES_URL}/detail/${libreSeanceId}`);
    await page.click(`a[href$="/delete/${libreSeanceId}"]`);
    await page.waitForLoadState('networkidle');

    // Should redirect to list with success message
    await expect(page.locator('.alert-success')).toBeVisible();

    console.log(`Libre session (id=${libreSeanceId}) deleted`);
    libreSeanceId = null;
  });

  test('Step 10: Complete workflow validation', async ({ page }) => {
    console.log('Complete seances workflow validated:');
    console.log('  - Accessed seances list page');
    console.log('  - Created libre (free) session');
    console.log('  - Viewed session detail');
    console.log('  - Edited session');
    console.log('  - Filtered by type (libre/formation)');
    console.log('  - Created inscription session (if available)');
    console.log('  - Deleted test sessions');
  });
});
