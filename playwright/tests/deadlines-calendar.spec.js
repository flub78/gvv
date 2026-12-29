/**
 * Playwright smoke tests for Deadlines Calendar feature
 *
 * Tests:
 * - Landing page is the year view (default)
 * - Year view shows 12 month cards
 * - Month title click navigates to month view, back button returns to year view
 * - Year prev/next navigation works
 * - Tooltips exist on event dots
 * - JSON events endpoint returns a valid array
 * - Non-admin pilot is redirected away
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/deadlines-calendar.spec.js --reporter=line
 *
 * @feature Calendrier et présences
 */

const { test, expect } = require('@playwright/test');

const LOGIN_URL    = '/index.php/auth/login';
const CALENDAR_URL = '/index.php/deadlines_calendar';
const EVENTS_URL   = '/index.php/deadlines_calendar/get_events';

const ADMIN_USER = { username: 'testadmin', password: 'password' };
const PILOT_USER = { username: 'testuser',  password: 'password' };

async function login(page, user) {
  await page.goto(LOGIN_URL);
  await page.waitForLoadState('networkidle');
  await page.fill('input[name="username"]', user.username);
  await page.fill('input[name="password"]', user.password);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

async function checkNoPhpErrors(page) {
  const body = await page.textContent('body');
  expect(body).not.toContain('Fatal error');
  expect(body).not.toContain('Parse error');
  expect(body).not.toContain('A PHP Error was encountered');
  expect(body).not.toContain('An uncaught Exception was encountered');
}

async function openCalendar(page) {
  await page.goto(CALENDAR_URL);
  await page.waitForLoadState('networkidle');
}

test.describe('Deadlines Calendar Smoke Tests', () => {

  /**
   * Scénario: Le calendrier des échéances s'ouvre sur l'année entière
   *   Étant donné un administrateur connecté
   *   Quand il ouvre le calendrier des échéances
   *   Alors les douze mois de l'année sont affichés
   */
  test('landing page is the year view by default', async ({ page }) => {
    await login(page, ADMIN_USER);
    await openCalendar(page);
    await checkNoPhpErrors(page);

    // Year view must be visible, FullCalendar hidden
    await expect(page.locator('#year-view')).toBeVisible();
    await expect(page.locator('#calendar')).toBeHidden();

    // 12 month cards
    await expect(page.locator('.year-month-card')).toHaveCount(12);

    // Year title is a 4-digit number
    const title = await page.locator('#year-view-title').textContent();
    expect(title).toMatch(/^\d{4}$/);
  });

  /**
   * Scénario: Changer d'année dans le calendrier des échéances
   *   Étant donné un administrateur qui consulte le calendrier des échéances
   *   Quand il passe à l'année précédente puis à la suivante
   *   Alors l'année affichée diminue d'un an puis revient à l'année de départ
   */
  test('year view prev/next year navigation works', async ({ page }) => {
    await login(page, ADMIN_USER);
    await openCalendar(page);

    const titleBefore = await page.locator('#year-view-title').textContent();
    await page.locator('#year-prev-btn').click();
    await page.waitForTimeout(600);
    const titleAfter = await page.locator('#year-view-title').textContent();
    expect(parseInt(titleAfter)).toBe(parseInt(titleBefore) - 1);

    await page.locator('#year-next-btn').click();
    await page.waitForTimeout(600);
    const titleRestored = await page.locator('#year-view-title').textContent();
    expect(titleRestored).toBe(titleBefore);
  });

  /**
   * Scénario: Ouvrir un mois depuis le calendrier annuel
   *   Étant donné un administrateur qui consulte l'année entière
   *   Quand il choisit un mois
   *   Alors le calendrier de ce mois remplace celui de l'année
   *   Et il est possible de revenir à l'année
   */
  test('clicking month title switches to FullCalendar month view', async ({ page }) => {
    await login(page, ADMIN_USER);
    await openCalendar(page);

    // Click the first month title
    await page.locator('.year-month-title').first().click();
    await page.waitForLoadState('networkidle');

    // Year view hidden, FullCalendar visible
    await expect(page.locator('#year-view')).toBeHidden();
    await expect(page.locator('#calendar')).toBeVisible();
    await expect(page.locator('.fc-toolbar')).toBeVisible();

    // Back-to-year button must appear
    await expect(page.locator('#back-to-year-bar')).toBeVisible();
  });

  /**
   * Scénario: Revenir du mois à l'année entière
   *   Étant donné un administrateur qui consulte un mois du calendrier des échéances
   *   Quand il demande à revenir à l'année
   *   Alors l'année entière est de nouveau affichée
   */
  test('back-to-year button returns to year view from month view', async ({ page }) => {
    await login(page, ADMIN_USER);
    await openCalendar(page);

    // Navigate to month view
    await page.locator('.year-month-title').first().click();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#back-to-year-bar')).toBeVisible();

    // Click back button
    await page.locator('#back-to-year-bar button').click();
    await page.waitForTimeout(600);

    // Back to year view
    await expect(page.locator('#year-view')).toBeVisible();
    await expect(page.locator('#calendar')).toBeHidden();
    await expect(page.locator('#back-to-year-bar')).toBeHidden();
  });

  /**
   * Scénario: Le calendrier mensuel se présente par mois ou en liste
   *   Étant donné un administrateur qui consulte un mois du calendrier des échéances
   *   Quand il regarde les choix d'affichage
   *   Alors l'affichage par mois et l'affichage en liste sont proposés, traduits
   *   Et il peut passer au mois précédent ou suivant
   */
  test('FullCalendar toolbar has translated view buttons, no year button', async ({ page }) => {
    await login(page, ADMIN_USER);
    await openCalendar(page);

    await page.evaluate(() => yearMonthClick(new Date().getFullYear(), 0));
    await page.waitForTimeout(300);

    await expect(page.locator('.fc-prev-button')).toBeVisible();
    await expect(page.locator('.fc-next-button')).toBeVisible();
    await expect(page.locator('.fc-dayGridMonth-button')).toBeVisible();
    await expect(page.locator('.fc-listMonth-button')).toBeVisible();

    // Year button must NOT be in the toolbar
    await expect(page.locator('.fc-yearView-button')).toHaveCount(0);

    // Buttons must have translated text (not English defaults)
    const monthBtn = page.locator('.fc-dayGridMonth-button');
    const btnText = await monthBtn.textContent();
    expect(btnText).not.toBe('month');
  });

  /**
   * Scénario: Le calendrier reçoit la liste des échéances
   *   Étant donné un administrateur connecté
   *   Quand le calendrier demande les échéances
   *   Alors une liste lui est fournie sans erreur
   */
  test('get_events endpoint returns a JSON array', async ({ page }) => {
    await login(page, ADMIN_USER);
    const response = await page.request.get(EVENTS_URL);
    expect(response.status()).toBe(200);
    const json = JSON.parse(await response.text());
    expect(Array.isArray(json)).toBeTruthy();
  });

  /**
   * Scénario: Un simple pilote n'accède pas au calendrier des échéances
   *   Étant donné un pilote sans responsabilité particulière
   *   Quand il veut ouvrir le calendrier des échéances
   *   Alors il est dirigé vers une autre page
   */
  test('non-admin pilot is redirected away from calendar', async ({ page }) => {
    await login(page, PILOT_USER);
    await page.goto(CALENDAR_URL);
    await page.waitForLoadState('networkidle');
    expect(page.url()).not.toContain('deadlines_calendar');
  });

});
