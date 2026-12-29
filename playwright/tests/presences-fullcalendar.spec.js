/**
 * Playwright tests for GVV Presences with FullCalendar v6
 *
 * Tests:
 * - Display calendar with correct views
 * - Create presence by clicking on day
 * - Create presence by selecting date range
 * - Edit existing presence
 * - Delete presence
 * - Drag & drop to move presence
 * - Resize to extend multi-day presence
 * - Authorization: regular user can only edit own presences
 * - Authorization: CA can edit all presences
 * - Verify full_day = 1 by default
 * - Multi-day presence handling
 *
 * Chaque présence créée porte une marque propre au passage dans son
 * commentaire : les tests ne modifient et ne suppriment que les leurs,
 * jamais celles des membres affichées sur le même calendrier.
 *
 * @feature Calendrier et présences
 *
 * Usage:
 *   npx playwright test tests/presences-fullcalendar.spec.js
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');

const MARQUE = `zpwpres${Date.now()}p${process.pid}`;

// Test configuration
const PRESENCES_URL = '/index.php/presences';
const LOGIN_URL = '/index.php/auth/login';

// Test users from bin/create_test_users.sql
const TEST_USERS = {
  admin: {
    username: 'testadmin',
    password: 'password',
    isCA: true
  },
  regular: {
    username: 'testuser',
    password: 'password',
    isCA: false
  }
};

// Helper function to login
async function login(page, username, password) {
  await page.goto(LOGIN_URL);
  await page.waitForLoadState('networkidle');

  await page.fill('input[name="username"]', username);
  await page.fill('input[name="password"]', password);
  await page.click('button[type="submit"], input[type="submit"]');

  await page.waitForLoadState('networkidle');

  // Verify login success
  expect(page.url()).not.toContain('auth/login');
}

// Helper function to wait for FullCalendar to be ready
async function waitForCalendar(page) {
  // FullCalendar renders as #calendar.fc (same element, not child)
  await page.waitForSelector('#calendar.fc', { timeout: 10000 });
  await page.waitForTimeout(1000); // Give FullCalendar time to initialize
}

// Helper function to get current month name from calendar
async function getCalendarTitle(page) {
  return await page.locator('.fc-toolbar-title').textContent();
}

// Helper function to click on a specific day in the calendar
async function clickOnDay(page, dayNumber) {
  // Directly call displayEventModal() which is a globally-scoped function in the page.
  // This bypasses FullCalendar's click handling and works reliably even when the
  // day cell already contains events (which can intercept mouse events).
  await page.evaluate((dayNum) => {
    // Use today's year/month since the calendar shows the current month
    const today = new Date();
    const year = today.getFullYear();
    const month = today.getMonth(); // 0-based

    // FullCalendar uses exclusive end dates for select events
    const startDate = new Date(year, month, dayNum);
    const endDate = new Date(year, month, dayNum + 1);

    // displayEventModal is defined globally in presences.php
    displayEventModal(null, startDate, endDate);
  }, dayNumber);
  await page.waitForTimeout(500);
}

// Helper function to open presence modal and fill form
async function fillPresenceForm(page, data) {
  // Wait for modal dialog to be visible (Bootstrap modal uses 'show' class + dialog role)
  await page.waitForSelector('#eventModal', { state: 'visible', timeout: 10000 });

  // Fill pilot
  if (data.pilot) {
    await page.selectOption('#eventPilot', { label: data.pilot });
  }

  // Fill role
  if (data.role !== undefined) {
    await page.selectOption('#eventRole', data.role);
  }

  // Fill dates
  if (data.startDate) {
    await page.fill('#eventStartDate', data.startDate);
  }
  if (data.endDate) {
    await page.fill('#eventEndDate', data.endDate);
  }

  // Fill comment
  if (data.comment) {
    await page.fill('#eventComment', data.comment);
  }
}

// Helper function to save presence
async function savePresence(page) {
  await page.click('#saveEventBtn');
  await expect(page.locator('#eventModal')).toBeHidden({ timeout: 10000 });
}

/** Jour du mois en cours, au format des champs de date */
function jour(numero) {
  const d = new Date();
  const mois = String(d.getMonth() + 1).padStart(2, '0');
  return `${d.getFullYear()}-${mois}-${String(numero).padStart(2, '0')}`;
}

/** Présence du test affichée sur le calendrier, d'après son commentaire */
function presenceAffichee(page, commentaire) {
  return page.locator('.fc-event').filter({ hasText: commentaire }).first();
}

/** Crée une présence depuis l'écran et attend son affichage */
async function creerPresence(page, { pilot, role, debut, fin, commentaire }) {
  await clickOnDay(page, debut);
  await expect(page.locator('#eventModalTitle')).toHaveText(
    /Nouvelle Présence|New Presence|Nieuwe Aanwezigheid/);
  await fillPresenceForm(page, {
    pilot, role,
    startDate: jour(debut),
    endDate: jour(fin || debut),
    comment: commentaire
  });
  await savePresence(page);
  await expect(presenceAffichee(page, commentaire))
    .toBeVisible({ timeout: 15000 });
}

/** Ouvre la présence du test, et seulement elle */
async function ouvrirPresence(page, commentaire) {
  await presenceAffichee(page, commentaire).click();
  await expect(page.locator('#eventModal.show')).toBeVisible();
  await expect(page.locator('#eventModalTitle')).toHaveText(
    /Modifier|Edit|Bewerken/);
  await expect(page.locator('#eventComment')).toHaveValue(commentaire);
}

/** Un mardi du mois : les jours suivants sont sur la même ligne */
function deuxiemeMardi() {
  const premier = new Date(jour(1) + 'T12:00:00').getDay();
  return 1 + ((2 - premier + 7) % 7) + 7;
}

/** Glisse à la souris depuis un point de la présence jusqu'à un jour */
async function glisser(page, cadre, decalage, numero) {
  const cible = await page.locator(
    `.fc-daygrid-day[data-date="${jour(numero)}"]`).boundingBox();
  const y = cadre.y + cadre.height / 2;
  await page.mouse.move(cadre.x + decalage, y);
  await page.mouse.down();
  await page.mouse.move(cible.x + cible.width / 2, y, { steps: 10 });
  await page.mouse.up();
}

/** Une confirmation est affichée à l'utilisateur */
async function verifierConfirmation(page, texte) {
  await expect(page.locator('.alert-success')).toContainText(texte);
}

const CREEE = /créée avec succès|created successfully|succesvol aangemaakt/;
const MODIFIEE = /mise à jour avec succès|updated successfully|bijgewerkt/;
const SUPPRIMEE = /supprimée avec succès|deleted successfully|verwijderd/;

async function capture(page, nom) {
  await page.screenshot({
    path: `build/playwright-captures/presences-${nom}.png`,
    fullPage: true
  });
}

test.describe.serial('Presences FullCalendar v6', () => {

  let db;

  /** Présences enregistrées par ce test */
  async function presences() {
    const [lignes] = await db.execute(
      'SELECT mlogin, role, commentaire, DATE(start_datetime) AS debut,'
      + ' DATE(end_datetime) AS fin FROM calendar'
      + ' WHERE commentaire LIKE ? ORDER BY id', [MARQUE + '%']);
    return lignes;
  }

  test.beforeAll(async () => {
    db = await mysql.createConnection(DB_CONFIG_EXACT);
  });

  test.afterAll(async () => {
    await db.end();
  });

  test.beforeEach(async ({ page }) => {
    // Login as admin for most tests
    await login(page, TEST_USERS.admin.username, TEST_USERS.admin.password);

    // Navigate to presences page
    await page.goto(PRESENCES_URL);
    await page.waitForLoadState('networkidle');

    // Wait for calendar to load
    await waitForCalendar(page);
  });

  test.afterEach(async () => {
    await db.execute('DELETE FROM calendar WHERE commentaire LIKE ?',
      [MARQUE + '%']);
  });

  /**
   * Scénario: Afficher le calendrier des présences
   *   Étant donné un membre connecté
   *   Quand il ouvre le calendrier des présences
   *   Alors le calendrier est affiché avec le nom de la période
   *   Et il peut changer de période et choisir le mois, la semaine ou la journée
   */
  test('should display FullCalendar with correct views', async ({ page }) => {
    // Verify calendar is displayed
    const calendar = page.locator('#calendar.fc');
    await expect(calendar).toBeVisible();

    // Verify header toolbar buttons exist
    await expect(page.locator('.fc-prev-button')).toBeVisible();
    await expect(page.locator('.fc-next-button')).toBeVisible();
    await expect(page.locator('.fc-today-button')).toBeVisible();

    // Verify view buttons exist
    await expect(page.locator('.fc-dayGridMonth-button')).toBeVisible();
    await expect(page.locator('.fc-timeGridWeek-button')).toBeVisible();
    await expect(page.locator('.fc-timeGridDay-button')).toBeVisible();

    // Verify title is shown
    const title = await getCalendarTitle(page);
    console.log('Calendar title:', title);
    expect(title.length).toBeGreaterThan(0);

    // Take screenshot
    await page.screenshot({
      path: 'build/playwright-captures/presences-calendar-view.png',
      fullPage: true
    });
  });

  /**
   * Scénario: Une présence d'un jour est ajoutée au calendrier
   *   Étant donné un responsable sur le calendrier des présences
   *   Quand il ajoute la présence d'un instructeur pour une journée
   *   Alors une confirmation s'affiche
   *   Et la présence apparaît sur le calendrier, à la date choisie
   */
  test('should open modal on day click and create presence', async ({ page }) => {
    const commentaire = `${MARQUE} creation`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: 15, commentaire });
    await verifierConfirmation(page, CREEE);

    expect(await presences()).toEqual([{ mlogin: 'testuser',
      role: 'Inst', commentaire, debut: jour(15), fin: jour(15) }]);
    await capture(page, 'created');
  });

  /**
   * Scénario: Une présence peut durer plusieurs jours
   *   Étant donné un responsable sur le calendrier des présences
   *   Quand il ajoute une présence de trois jours
   *   Alors la présence apparaît sur le calendrier pour ces trois jours
   */
  test('should create multi-day presence by date selection', async ({ page }) => {
    const commentaire = `${MARQUE} plusieurs jours`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'remorqueur',
      debut: 10, fin: 12, commentaire });

    expect(await presences()).toMatchObject([
      { debut: jour(10), fin: jour(12) }]);
    await capture(page, 'multiday');
  });

  /**
   * Scénario: Le commentaire d'une présence est modifié
   *   Étant donné une présence sur le calendrier
   *   Quand un responsable l'ouvre et change son commentaire
   *   Alors une confirmation s'affiche
   *   Et le nouveau commentaire apparaît sur le calendrier
   */
  test('should edit existing presence', async ({ page }) => {
    const commentaire = `${MARQUE} avant`;
    const nouveau = `${MARQUE} modifiee`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: 20, commentaire });

    await ouvrirPresence(page, commentaire);
    await expect(page.locator('#deleteEventBtn')).toBeVisible();
    await page.fill('#eventComment', nouveau);
    await savePresence(page);

    await verifierConfirmation(page, MODIFIEE);
    await expect(presenceAffichee(page, nouveau)).toBeVisible();
    expect(await presences()).toMatchObject([{ commentaire: nouveau }]);
    await capture(page, 'edited');
  });

  /**
   * Scénario: Une présence est supprimée
   *   Étant donné une présence sur le calendrier
   *   Quand un responsable la supprime et confirme
   *   Alors une confirmation s'affiche
   *   Et la présence n'apparaît plus sur le calendrier
   */
  test('should delete presence', async ({ page }) => {
    const commentaire = `${MARQUE} a supprimer`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'Solo',
      debut: 25, commentaire });

    await ouvrirPresence(page, commentaire);
    page.on('dialog', dialog => dialog.accept());
    await page.click('#deleteEventBtn');

    await expect(page.locator('#eventModal')).toBeHidden({ timeout: 10000 });
    await verifierConfirmation(page, SUPPRIMEE);
    await expect(presenceAffichee(page, commentaire)).toHaveCount(0);
    expect(await presences()).toEqual([]);
    await capture(page, 'deleted');
  });

  /**
   * Scénario: Une présence est déplacée à une autre date
   *   Étant donné une présence d'une journée sur le calendrier
   *   Quand un responsable l'ouvre et choisit une autre date
   *   Alors la présence est enregistrée à la nouvelle date
   */
  test('should move presence to another date', async ({ page }) => {
    const commentaire = `${MARQUE} a deplacer`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: 5, commentaire });

    await ouvrirPresence(page, commentaire);
    await page.fill('#eventStartDate', jour(8));
    await page.fill('#eventEndDate', jour(8));
    await savePresence(page);

    expect(await presences()).toMatchObject([
      { debut: jour(8), fin: jour(8) }]);
    await capture(page, 'moved');
  });

  /**
   * Scénario: Une présence est déplacée à la souris
   *   Étant donné une présence d'une journée sur le calendrier
   *   Quand un responsable la fait glisser sur le lendemain
   *   Alors une confirmation s'affiche
   *   Et la présence est enregistrée à la nouvelle date
   *   Et son commentaire est conservé
   */
  test('should move presence by drag and drop', async ({ page }) => {
    const commentaire = `${MARQUE} a glisser`;
    const mardi = deuxiemeMardi();
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: mardi, commentaire });

    const presence = await presenceAffichee(page, commentaire).boundingBox();
    await glisser(page, presence, presence.width / 2, mardi + 1);

    await verifierConfirmation(page, MODIFIEE);
    expect(await presences()).toMatchObject([
      { commentaire, debut: jour(mardi + 1), fin: jour(mardi + 1) }]);
  });

  /**
   * Scénario: Une présence est prolongée à la souris
   *   Étant donné une présence d'une journée sur le calendrier
   *   Quand un responsable étire sa fin jusqu'au surlendemain
   *   Alors une confirmation s'affiche
   *   Et la présence dure trois jours
   *   Et son commentaire est conservé
   */
  test('should extend presence by resizing with the mouse', async ({ page }) => {
    const commentaire = `${MARQUE} a etirer`;
    const mardi = deuxiemeMardi();
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: mardi, commentaire });

    const presence = presenceAffichee(page, commentaire);
    await presence.hover();
    const cadre = await presence.boundingBox();
    await glisser(page, cadre, cadre.width - 2, mardi + 2);

    await verifierConfirmation(page, MODIFIEE);
    expect(await presences()).toMatchObject([
      { commentaire, debut: jour(mardi), fin: jour(mardi + 2) }]);
  });

  /**
   * Scénario: Une présence d'un jour est prolongée
   *   Étant donné une présence d'une journée sur le calendrier
   *   Quand un responsable l'ouvre et repousse sa date de fin de deux jours
   *   Alors la présence dure trois jours
   */
  test('should extend presence to several days', async ({ page }) => {
    const commentaire = `${MARQUE} a prolonger`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: 18, commentaire });

    await ouvrirPresence(page, commentaire);
    await page.fill('#eventEndDate', jour(20));
    await savePresence(page);

    expect(await presences()).toMatchObject([
      { debut: jour(18), fin: jour(20) }]);
    await capture(page, 'resized');
  });

  /**
   * Scénario: Une présence occupe la journée entière
   *   Étant donné un responsable sur le calendrier des présences
   *   Quand il ajoute une présence sans préciser d'heure
   *   Alors le calendrier la présente comme une journée entière
   */
  test('should verify full_day = 1 by default via API', async ({ page }) => {
    const commentaire = `${MARQUE} journee`;
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: 28, commentaire });

    const evenements = await page.evaluate(async () => {
      const res = await fetch('/index.php/presences/get_events');
      return await res.json();
    });
    const cree = evenements.filter(e => e.title.includes(commentaire));
    expect(cree).toHaveLength(1);
    expect(cree[0].allDay).toBe(true);
  });

  /**
   * Scénario: Un membre ne modifie pas la présence d'un autre
   *   Étant donné une présence saisie pour un autre membre
   *   Quand un simple membre l'ouvre et tente de la modifier
   *   Alors un message lui signale le refus
   *   Et la présence est inchangée
   */
  test('should show authorization error for regular user editing another user presence', async ({ page }) => {
    const commentaire = `${MARQUE} autre membre`;
    await creerPresence(page, { pilot: 'Testbureau Test', role: 'instructeur',
      debut: 12, commentaire });
    const avant = await presences();

    await page.goto('/index.php/auth/logout');
    await login(page, TEST_USERS.regular.username, TEST_USERS.regular.password);
    await page.goto(PRESENCES_URL);
    await waitForCalendar(page);

    await ouvrirPresence(page, commentaire);
    await page.fill('#eventComment', `${MARQUE} interdit`);
    const messages = [];
    page.on('dialog', dialog => {
      messages.push(dialog.message());
      dialog.accept();
    });
    await page.click('#saveEventBtn');

    await expect.poll(() => messages.length).toBe(1);
    expect(messages[0]).toMatch(
      /Non autorisé|Not authorized|Niet geautoriseerd/);
    expect(await presences()).toEqual(avant);
    await capture(page, 'unauthorized');
  });

  /**
   * Scénario: Un membre du CA modifie la présence d'un autre membre
   *   Étant donné une présence saisie pour un autre membre
   *   Quand un membre du CA change son commentaire
   *   Alors la modification est enregistrée
   */
  test('should allow CA to edit all presences', async ({ page }) => {
    const commentaire = `${MARQUE} autre`;
    const nouveau = `${MARQUE} modifiee par le CA`;
    await creerPresence(page, { pilot: 'Testca Test', role: 'Solo',
      debut: 22, commentaire });

    await ouvrirPresence(page, commentaire);
    await page.fill('#eventComment', nouveau);
    await savePresence(page);

    expect(await presences()).toMatchObject([
      { mlogin: 'testca', commentaire: nouveau }]);
    await capture(page, 'ca-edit');
  });

  /**
   * Scénario: Deux présences du même membre le même jour sont signalées
   *   Étant donné un membre déjà présent un jour donné
   *   Quand un responsable lui ajoute une autre présence ce jour-là
   *   Alors un avertissement signale le conflit
   *   Et les deux présences sont enregistrées
   */
  test('should handle conflict warning when creating overlapping presence', async ({ page }) => {
    await creerPresence(page, { pilot: 'Testuser Test', role: 'instructeur',
      debut: 14, commentaire: `${MARQUE} premiere` });

    const messages = [];
    page.on('dialog', dialog => {
      messages.push(dialog.message());
      dialog.accept();
    });
    await creerPresence(page, { pilot: 'Testuser Test', role: 'remorqueur',
      debut: 14, commentaire: `${MARQUE} seconde` });

    await expect.poll(() => messages.length).toBe(1);
    expect(messages[0]).toMatch(
      /déjà une présence|already has a presence|al een aanwezigheid/);
    expect(await presences()).toHaveLength(2);
    await capture(page, 'conflict');
  });

  /**
   * Scénario: Changer la présentation du calendrier des présences
   *   Étant donné un membre qui consulte le calendrier des présences
   *   Quand il choisit la semaine, la journée, la liste puis le mois
   *   Alors chaque présentation s'affiche à son tour
   */
  test('should switch between calendar views', async ({ page }) => {
    // Test switching views

    // Switch to week view
    await page.click('.fc-timeGridWeek-button');
    await page.waitForTimeout(1000);
    await expect(page.locator('.fc-timeGridWeek-view')).toBeVisible();
    console.log('Switched to week view');

    // Screenshot week view
    await page.screenshot({
      path: 'build/playwright-captures/presences-week-view.png',
      fullPage: true
    });

    // Switch to day view
    await page.click('.fc-timeGridDay-button');
    await page.waitForTimeout(1000);
    await expect(page.locator('.fc-timeGridDay-view')).toBeVisible();
    console.log('Switched to day view');

    // Screenshot day view
    await page.screenshot({
      path: 'build/playwright-captures/presences-day-view.png',
      fullPage: true
    });

    // Switch to list view
    await page.click('.fc-listWeek-button');
    await page.waitForTimeout(1000);
    await expect(page.locator('.fc-listWeek-view')).toBeVisible();
    console.log('Switched to list view');

    // Screenshot list view
    await page.screenshot({
      path: 'build/playwright-captures/presences-list-view.png',
      fullPage: true
    });

    // Switch back to month view
    await page.click('.fc-dayGridMonth-button');
    await page.waitForTimeout(1000);
    await expect(page.locator('.fc-dayGridMonth-view')).toBeVisible();
    console.log('Switched back to month view');
  });

  /**
   * Scénario: Passer d'un mois à l'autre dans le calendrier des présences
   *   Étant donné un membre qui consulte le mois en cours
   *   Quand il passe au mois suivant puis revient au précédent
   *   Alors le mois affiché change puis redevient le mois de départ
   */
  test('should navigate between months', async ({ page }) => {
    const initialTitle = await getCalendarTitle(page);
    console.log('Initial month:', initialTitle);

    // Click next month
    await page.click('.fc-next-button');
    await page.waitForTimeout(1000);

    const nextMonthTitle = await getCalendarTitle(page);
    console.log('Next month:', nextMonthTitle);
    expect(nextMonthTitle).not.toBe(initialTitle);

    // Click previous month
    await page.click('.fc-prev-button');
    await page.waitForTimeout(1000);

    const backToInitialTitle = await getCalendarTitle(page);
    console.log('Back to initial:', backToInitialTitle);
    expect(backToInitialTitle).toBe(initialTitle);

    // Click today button only if enabled (it's disabled when already on current period)
    const todayBtn = page.locator('.fc-today-button');
    const isDisabled = await todayBtn.isDisabled();
    if (!isDisabled) {
      await todayBtn.click();
      await page.waitForTimeout(1000);
    }
    console.log('Today button state:', isDisabled ? 'disabled (already on current period)' : 'clicked');
  });

});
