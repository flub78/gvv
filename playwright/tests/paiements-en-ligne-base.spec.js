/**
 * Playwright smoke tests — Paiements en ligne : contrôleur de base (EF6)
 *
 * Tests:
 * 1. /paiements_en_ligne retourne HTTP 200 pour un pilote connecté (liste des transactions)
 * 2. /paiements_en_ligne/confirmation accessible (page de confirmation)
 * 3. /paiements_en_ligne/annulation accessible (page d'annulation)
 * 4. /paiements_en_ligne/erreur accessible (page d'erreur)
 * 5. /paiements_en_ligne/sandbox_available répond JSON (200 ou 503)
 * 6. Accès non connecté redirige vers login
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/paiements-en-ligne-base.spec.js --reporter=line
 *
 * @feature Paiements en ligne
 */

const { test, expect } = require('@playwright/test');

test.describe.configure({ mode: 'serial' });

const USER     = 'asterix';
const PASSWORD = 'password';
const SECTION  = '1';

async function login(page) {
    await page.goto('/index.php/auth/logout');
    await page.waitForLoadState('domcontentloaded');
    await page.goto('/index.php/auth/login');
    await page.waitForLoadState('domcontentloaded');
    await page.fill('input[name="username"]', USER);
    await page.fill('input[name="password"]', PASSWORD);
    const sel = page.locator('select[name="section"]');
    if (await sel.count() > 0) await sel.selectOption(SECTION);
    await page.click('input[type="submit"], button[type="submit"]');
    await page.waitForLoadState('domcontentloaded');
    try {
        const btn = page.locator('button:has-text("OK"), button:has-text("ok")');
        if (await btn.isVisible({ timeout: 2000 })) {
            await btn.click();
            await page.waitForTimeout(500);
        }
    } catch (_) {}
}

test.describe('EF6 — Base controller pages', () => {

    // ── Logged-in access ─────────────────────────────────────────────────────

    /**
     * Scénario: Un pilote accède à la page de ses paiements en ligne
     *   Étant donné un pilote connecté
     *   Quand il ouvre la page des paiements en ligne
     *   Alors la page s'affiche avec son titre, sans erreur
     */
    test('index returns HTTP 200 and no PHP errors for logged-in pilot', async ({ page }) => {
        await login(page);

        await page.goto('/index.php/paiements_en_ligne');
        await page.waitForLoadState('domcontentloaded');

        expect(page.url()).not.toContain('/auth/login');

        const body = await page.textContent('body');
        expect(body).not.toContain('Fatal error');
        expect(body).not.toContain('A PHP Error was encountered');
        expect(body).not.toContain('An uncaught Exception was encountered');

        // Index page should show the title
        await expect(page.locator('h3, .h3')).toBeVisible();
    });

    /**
     * Scénario: La page de confirmation d'un paiement s'affiche
     *   Étant donné un pilote connecté
     *   Quand il arrive sur la page de confirmation d'un paiement
     *   Alors la page s'affiche sans erreur technique
     */
    test('confirmation page is accessible', async ({ page }) => {
        await login(page);

        await page.goto('/index.php/paiements_en_ligne/confirmation');
        await page.waitForLoadState('domcontentloaded');

        const body = await page.textContent('body');
        expect(body).not.toContain('Fatal error');
        expect(body).not.toContain('A PHP Error was encountered');
    });

    /**
     * Scénario: La page d'annulation d'un paiement s'affiche
     *   Étant donné un pilote connecté
     *   Quand il arrive sur la page d'annulation d'un paiement
     *   Alors la page s'affiche sans erreur technique
     */
    test('annulation page is accessible', async ({ page }) => {
        await login(page);

        await page.goto('/index.php/paiements_en_ligne/annulation');
        await page.waitForLoadState('domcontentloaded');

        const body = await page.textContent('body');
        expect(body).not.toContain('Fatal error');
        expect(body).not.toContain('A PHP Error was encountered');
    });

    /**
     * Scénario: La page d'échec d'un paiement s'affiche
     *   Étant donné un pilote connecté
     *   Quand il arrive sur la page d'échec d'un paiement
     *   Alors la page s'affiche sans erreur technique
     */
    test('erreur page is accessible', async ({ page }) => {
        await login(page);

        await page.goto('/index.php/paiements_en_ligne/erreur');
        await page.waitForLoadState('domcontentloaded');

        const body = await page.textContent('body');
        expect(body).not.toContain('Fatal error');
        expect(body).not.toContain('A PHP Error was encountered');
    });

    /**
     * Scénario: L'application indique si l'environnement de test HelloAsso est disponible
     *   Étant donné un utilisateur connecté
     *   Quand on demande si l'environnement de test HelloAsso est disponible
     *   Alors la réponse est clairement oui ou non
     */
    test('sandbox_available returns JSON with status 200 or 503', async ({ page }) => {
        await login(page);

        const response = await page.request.get('/index.php/paiements_en_ligne/sandbox_available');
        expect([200, 503]).toContain(response.status());

        const json = await response.json();
        expect(typeof json.available).toBe('boolean');
    });

    // ── Unauthenticated access ────────────────────────────────────────────────

    /**
     * Scénario: Les paiements en ligne sont réservés aux utilisateurs connectés
     *   Étant donné un visiteur non connecté
     *   Quand il ouvre la page des paiements en ligne
     *   Alors il est renvoyé vers la page de connexion
     */
    test('unauthenticated access to index redirects to login', async ({ page }) => {
        await page.goto('/index.php/auth/logout');
        await page.waitForLoadState('domcontentloaded');

        await page.goto('/index.php/paiements_en_ligne');
        await page.waitForLoadState('domcontentloaded');

        expect(page.url()).toContain('/auth/login');
    });

});
