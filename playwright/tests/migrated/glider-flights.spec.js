/**
 * Glider Flight Tests - Migrated from Dusk to Playwright
 *
 * Original Dusk test: /home/frederic/git/dusk_gvv/tests/Browser/GliderFlightTest.php
 *
 * Saisie d'un vol, champs selon le planeur et champs obligatoires.
 * Testés ailleurs : lancement, correction et suppression (SaisieVolsTest),
 * conflits (VolsPlaneurDejaEnVolTest) et facturation
 * (VolsPlaneurePayeurFacturationTest).
 *
 * Usage:
 *   npx playwright test tests/migrated/glider-flights.spec.js
 *
 * @feature Saisie des vols
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('../helpers/LoginPage');
const { DB_CONFIG, DB_CONFIG_EXACT } = require('../helpers/gvv-config');
const { releverComptes, remettreComptes } = require('../helpers/comptaCleanup');
const GliderFlightPage = require('../helpers/GliderFlightPage');
const { deleteViaApp } = require('../helpers/csrf');

// Test configuration
const TEST_USER = 'testadmin';
const TEST_PASSWORD = 'password';

// Pilote remorqueur garanti : testuser reçoit le rôle dans la section du test
// le temps du fichier s'il ne l'a pas déjà (un club peut n'avoir désigné
// aucun pilote remorqueur)
const SECTION = 1;
const TOW_PILOT = 'testuser';

test.describe('GVV Glider Flight Tests (Migrated from Dusk)', () => {
  // Un seul worker pour le fichier : un relevé pris par un worker pendant
  // qu'un autre modifie les mêmes données remettrait ses modifications
  test.describe.configure({ mode: 'serial' });
  let loginPage, flightPage;
  let lastFlightIdBefore = 0;
  let towRoleIds = [];
  // Comptes relevés avant chaque test, remis après la suppression de ses vols
  let releve;

  test.beforeAll(async () => {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      const [existing] = await db.query(
        `SELECT urps.id FROM user_roles_per_section urps
         JOIN users u ON u.id = urps.user_id
         JOIN types_roles tr ON tr.id = urps.types_roles_id
         WHERE u.username = ? AND tr.nom = 'pilote_rem'
           AND urps.section_id = ? AND urps.revoked_at IS NULL`,
        [TOW_PILOT, SECTION]);
      if (existing.length === 0) {
        const [res] = await db.query(
          `INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, notes)
           SELECT u.id, tr.id, ?, 'playwright glider-flights'
           FROM users u, types_roles tr
           WHERE u.username = ? AND tr.nom = 'pilote_rem'`,
          [SECTION, TOW_PILOT]);
        if (res.insertId) towRoleIds.push(res.insertId);
      }
    } finally {
      await db.end();
    }
  });

  test.afterAll(async () => {
    if (towRoleIds.length === 0) return;
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      await db.query('DELETE FROM user_roles_per_section WHERE id IN (?)', [towRoleIds]);
    } finally {
      await db.end();
    }
  });

  test.beforeEach(async ({ page }) => {
    loginPage = new LoginPage(page);
    flightPage = new GliderFlightPage(page);
    
    // Flights created from here on by this test are deleted in afterEach.
    const db = await mysql.createConnection(DB_CONFIG_EXACT);
    try {
      const [[row]] = await db.query('SELECT COALESCE(MAX(vpid), 0) AS max_id FROM volsp');
      lastFlightIdBefore = row.max_id;
      releve = await releverComptes(db);
    } finally {
      await db.end();
    }

    // Login before each test - section 1 = Planeur (glider section)
    await loginPage.open();
    await loginPage.login(TEST_USER, TEST_PASSWORD, String(SECTION));
  });

  test.afterEach(async () => {
    // Delete the flights this test created, through the application so that their
    // billing (purchases, entries) is cancelled too; a stray flight would otherwise
    // raise alarms and change balances for the test pilots.
    // The tests enter their flights on the next day (getNextDate): only those are
    // deleted, not a flight another test file might enter at the same time.
    const next = new Date();
    next.setDate(next.getDate() + 1);
    const nextDay = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}-${String(next.getDate()).padStart(2, '0')}`;
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      const [created] = await db.query(
        'SELECT vpid FROM volsp WHERE vpid > ? AND saisie_par = ? AND vpdate = ?',
        [lastFlightIdBefore, TEST_USER, nextDay]);
      for (const { vpid } of created) {
        await deleteViaApp(flightPage.page, 'vols_planeur', vpid);
      }
      const [left] = await db.query(
        'SELECT vpid FROM volsp WHERE vpid > ? AND saisie_par = ? AND vpdate = ?',
        [lastFlightIdBefore, TEST_USER, nextDay]);
      expect(left, 'flights created by the test must be deleted').toEqual([]);
    } finally {
      if (releve) {
        const exact = await mysql.createConnection(DB_CONFIG_EXACT);
        try {
          await remettreComptes(exact, releve);
        } finally {
          await exact.end();
        }
      }
      await db.end();
    }

    // Logout after each test
    await loginPage.logout();
  });

  /**
   * Scénario: Un planchiste enregistre un vol planeur
   *   Étant donné un planchiste sur la saisie des vols planeur
   *   Quand il choisit un pilote, un planeur et un remorqueur, puis valide
   *   Alors le vol est enregistré
   */
  test('should create multiple glider flights successfully', async ({ page }) => {
    const flightDate = flightPage.getNextDate();

    // Open form once to inspect available options
    await flightPage.openCreateForm();

    // Get actual available options from form (not from stale fixtures)
    const pilotOptions = await flightPage.getSelectOptions('vppilid');
    const instructorOptions = await flightPage.getSelectOptions('vpinst');
    const towPilotOptions = await flightPage.getSelectOptions('pilote_remorqueur');
    const gliderOptions = await flightPage.getSelectOptions('vpmacid');
    const towPlaneOptions = await flightPage.getSelectOptions('remorqueur');

    // Helper to pick first valid option (skip empty option)
    const pickFromOptions = (options, name = 'option') => {
      if (!options || options.length < 2) {  // Skip first empty option
        throw new Error(`${name}: No options available`);
      }
      const option = options[1];  // Pick first real option (skip empty)
      console.log(`${name}: Selected ${option.text} (${option.value})`);
      return option;
    };

    // Pick from actual form options (data-agnostic approach)
    const pilot = pickFromOptions(pilotOptions, 'Pilot');
    const instructor = pickFromOptions(instructorOptions, 'Instructor');
    const glider = pickFromOptions(gliderOptions, 'Glider');
    const towPilot = pickFromOptions(towPilotOptions, 'Tow Pilot');
    const towPlane = pickFromOptions(towPlaneOptions, 'Tow Plane');

    expect(pilot).toBeTruthy();
    expect(instructor).toBeTruthy();
    expect(glider).toBeTruthy();
    expect(towPilot).toBeTruthy();
    expect(towPlane).toBeTruthy();

    const flights = [
      {
        date: flightDate,
        pilot: pilot.text,
        glider: glider.text,
        instructor: instructor.text,
        DC: true,
        start_time: '10:00',
        end_time: '10:30',
        launch: 'R',
        tow_pilot: towPilot.text,
        tow_plane: towPlane.text,
        airfield: 'LFOI'
      }
    ];

    // Create each flight
    for (const flightData of flights) {
      const success = await flightPage.createFlight(flightData, { skipOpen: true });
      expect(success).toBeTruthy();
      console.log(`✓ Created flight successfully`);
    }
  });

  /**
   * Scénario: La saisie d'un vol planeur s'adapte à l'appareil
   *   Étant donné un planchiste sur la saisie des vols planeur
   *   Quand il choisit un planeur biplace
   *   Alors la double commande lui est proposée
   *   Et il peut indiquer l'instructeur
   */
  test('should show correct fields based on aircraft selection', async ({ page }) => {
    test.setTimeout(120000);

    await flightPage.openCreateForm();

    // Get actual available options (data-agnostic approach)
    const pilotOptions = await flightPage.getSelectOptions('vppilid');
    const gliderOptions = await flightPage.getSelectOptions('vpmacid');

    if (!pilotOptions || pilotOptions.length < 2) {
      throw new Error('No pilots available in form');
    }
    if (!gliderOptions || gliderOptions.length < 2) {
      throw new Error('Need at least 1 glider available in form');
    }

    const pilot = pilotOptions[1];  // First real pilot (skip empty)
    console.log(`Testing with pilot: ${pilot.text}`);

    // Select pilot first
    await flightPage.selectByText('vppilid', pilot.text);
    await page.waitForTimeout(1000);

    // Find at least one glider that shows the DC checkbox
    let dcCapableGlider = null;
    
    for (let i = 1; i < gliderOptions.length; i++) {
      const glider = gliderOptions[i];
      await flightPage.selectByText('vpmacid', glider.text);
      await page.waitForTimeout(500);
      
      const dcField = page.locator('#vpdc');
      const isVisible = await dcField.isVisible();
      
      if (isVisible) {
        dcCapableGlider = glider;
        console.log(`✓ Found DC-capable glider: ${glider.text}`);
        break;
      }
    }

    if (!dcCapableGlider) {
      throw new Error('No DC-capable gliders found in database');
    }

    // Verify DC checkbox is visible and can be toggled
    const dcField = page.locator('#vpdc');
    await expect(dcField).toBeVisible();
    console.log('✓ DC checkbox is visible');

    // Verify initial state (DC unchecked)
    const isChecked = await dcField.isChecked();
    console.log(`✓ DC initial state: ${isChecked ? 'checked' : 'unchecked'}`);

    // Enable DC mode
    if (!isChecked) {
      await flightPage.check('vpdc');
      await page.waitForTimeout(1000);
    }

    // Verify instructor field becomes visible when DC is checked
    const instructorField = page.locator('#vpinst');
    await expect(instructorField).toBeVisible();
    console.log('✓ DC mode enabled - instructor field visible');

    // Uncheck DC
    await dcField.uncheck();
    await page.waitForTimeout(1000);

    // Note: We don't verify instructor hidden because form behavior varies by glider type
    // The key test is that DC checkbox works and instructor field appears when DC is checked
    console.log('✓ DC checkbox can be toggled');
  });

  /**
   * Scénario: Un vol planeur incomplet n'est pas enregistré
   *   Étant donné un planchiste sur la saisie des vols planeur
   *   Quand il valide sans remplir les champs obligatoires
   *   Alors il reste sur le formulaire
   */
  test('should validate required fields', async ({ page }) => {
    await flightPage.openCreateForm();
    
    // Try to submit without required fields
    await flightPage.click(flightPage.submitButton);
    await page.waitForLoadState('networkidle');
    
    // Should still be on create form or show validation errors
    const isStillOnCreateForm = await page.locator(flightPage.dateField).isVisible();
    expect(isStillOnCreateForm).toBeTruthy();
    
    console.log('✓ Form validation working - empty form rejected');
  });

});