/**
 * Playwright smoke tests — Mes réservations & scheduler de rappels
 *
 * Tests:
 * - Accès à la page "Mes futures réservations"
 * - Page chargée sans erreur PHP
 * - Bouton "Ajouter une réservation" présent
 * - Formulaire de préférences de rappel visible
 * - Sauvegarde des préférences (canal SMS, délai 12h)
 * - URL publique scheduler : secret invalide → 403
 * - URL publique scheduler : secret valide → JSON avec clé "sent"
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/mes-reservations-smoke.spec.js --reporter=line
 *
 * @feature Réservations
 */

const { test, expect } = require('@playwright/test');
const { applyProgramConfig } = require('./helpers/agendaGoogleConfig');

// Secret du planificateur, posé par le test dans le réglage que GVV lit pour
// le club (propre au club en hébergement commun) et retiré à la fin
const SCHEDULER_SECRET = `pw-sched-${Date.now()}`;

const LOGIN_URL        = '/index.php/auth/login';
const MES_RESA_URL     = '/index.php/mes_reservations';
const SCHED_BAD_URL    = '/index.php/reservation_scheduler/run/BAD_SECRET';
const SCHED_GOOD_URL   = `/index.php/reservation_scheduler/run/${SCHEDULER_SECRET}`;
const SAVE_PREFS_URL   = '/index.php/mes_reservations/save_preferences';

const ADMIN_USER = { username: 'testadmin', password: 'password' };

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

test.describe('Mes réservations — smoke tests', () => {

  /**
   * Scénario: Un utilisateur accède à ses réservations
   *   Étant donné un utilisateur connecté
   *   Quand il ouvre ses réservations
   *   Alors la page s'affiche sans erreur
   */
  test('page chargée sans erreur PHP', async ({ page }) => {
    await login(page, ADMIN_USER);
    await page.goto(MES_RESA_URL);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const title = await page.textContent('h5');
    expect(title).toContain('réservations');
  });

  /**
   * Scénario: Une réservation peut être ajoutée depuis la liste personnelle
   *   Étant donné un utilisateur sur ses réservations
   *   Quand il consulte la page
   *   Alors l'ajout d'une réservation est proposé
   */
  test('bouton Ajouter une réservation présent', async ({ page }) => {
    await login(page, ADMIN_USER);
    await page.goto(MES_RESA_URL);
    await page.waitForLoadState('networkidle');

    const btn = page.locator('a:has-text("Ajouter")');
    await expect(btn).toBeVisible();
  });

  /**
   * Scénario: Les préférences de rappel sont réglables depuis ses réservations
   *   Étant donné un utilisateur sur ses réservations
   *   Quand il consulte la page
   *   Alors il peut choisir le moyen et le délai de rappel, puis les enregistrer
   */
  test('formulaire préférences de rappel visible', async ({ page }) => {
    await login(page, ADMIN_USER);
    await page.goto(MES_RESA_URL);
    await page.waitForLoadState('networkidle');

    await expect(page.locator('input[name="reminder_channel"]').first()).toBeVisible();
    await expect(page.locator('input[name="reminder_period_hours"]')).toBeVisible();
    await expect(page.locator('button:has-text("Enregistrer")')).toBeVisible();
  });

  /**
   * Scénario: Un utilisateur choisit un rappel par SMS 12 heures avant
   *   Étant donné un utilisateur sur ses réservations
   *   Quand il choisit le SMS et un délai de 12 heures, puis enregistre
   *   Alors un message confirme l'enregistrement
   */
  test('sauvegarde préférences canal sms et délai 12h', async ({ page }) => {
    await login(page, ADMIN_USER);
    await page.goto(MES_RESA_URL);
    await page.waitForLoadState('networkidle');

    await page.check('input[name="reminder_channel"][value="sms"]');
    await page.fill('input[name="reminder_period_hours"]', '12');
    await page.click('button:has-text("Enregistrer")');
    await page.waitForLoadState('networkidle');

    await checkNoPhpErrors(page);
    const body = await page.textContent('body');
    expect(body).toContain('Préférences enregistrées');

    // Restore default
    await page.check('input[name="reminder_channel"][value="email"]');
    await page.fill('input[name="reminder_period_hours"]', '24');
    await page.click('button:has-text("Enregistrer")');
    await page.waitForLoadState('networkidle');
  });

});

test.describe('Scheduler de rappels — smoke tests', () => {
  test.describe.configure({ mode: 'serial' });

  let restoreConfig;

  test.beforeAll(() => {
    restoreConfig = applyProgramConfig({ reservation_scheduler_secret: SCHEDULER_SECRET });
  });

  test.afterAll(() => {
    if (restoreConfig) restoreConfig();
  });

  /**
   * @feature Réservations
   * Scénario: Le déclenchement des rappels est refusé sans le secret du club
   *   Étant donné un club qui a choisi un secret de déclenchement des rappels
   *   Quand quelqu'un appelle l'adresse de déclenchement avec un autre secret
   *   Alors l'appel est refusé
   */
  test('URL publique avec secret invalide retourne 403', async ({ page }) => {
    const response = await page.goto(SCHED_BAD_URL);
    expect(response.status()).toBe(403);
    const body = await page.textContent('body');
    expect(body).toContain('Forbidden');
  });

  /**
   * @feature Réservations
   * Scénario: Le déclenchement des rappels avec le secret du club envoie les rappels dus
   *   Étant donné un club qui a choisi un secret de déclenchement des rappels
   *   Quand la tâche planifiée appelle l'adresse de déclenchement avec ce secret
   *   Alors les rappels dus sont traités
   *   Et le compte rendu indique combien ont été envoyés
   */
  test('URL publique avec secret valide retourne JSON avec clé sent', async ({ page }) => {
    // Le serveur peut servir quelques instants l'ancien réglage (cache d'opcodes)
    let response;
    await expect.poll(async () => {
      response = await page.goto(SCHED_GOOD_URL);
      return response.status();
    }, { timeout: 10000 }).toBe(200);

    const text = await page.textContent('body');
    let json;
    try {
      json = JSON.parse(text);
    } catch {
      throw new Error('Réponse non JSON : ' + text.substring(0, 200));
    }
    expect(json).toHaveProperty('sent');
    expect(json).toHaveProperty('source', 'public_url');
  });

});
