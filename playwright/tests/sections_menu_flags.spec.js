/**
 * Playwright smoke tests for section menu visibility flags
 *
 * Validates that:
 * - The three new fields (gestion_planeurs, gestion_avions, libelle_menu_avions)
 *   appear in the section edit form.
 * - The Planeurs and Avions/ULM navigation menus are shown/hidden based on
 *   the section flags.
 * - A custom libelle_menu_avions replaces the default menu label.
 *
 * @see application/migrations/072_section_menu_flags.php
 * @see doc/design_notes/section_menu_visibility_plan.md
 *
 * @feature Sections
 */

const { test, expect } = require('@playwright/test');

// Section 1 (Planeur) is used as the test target; it is modified then restored.
const TEST_SECTION_ID = 1;
const CUSTOM_LABEL = 'MoteurTest';

async function login(page) {
    await page.goto('/index.php/auth/login');
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', 'testadmin');
    await page.fill('input[name="password"]', 'password');
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function selectSection(page, sectionId) {
    // POST to set_section to update the session, then navigate to welcome.
    // Avoids the AJAX → window.location.href redirect race condition.
    await page.evaluate(async (id) => {
        await fetch('/index.php/user_roles_per_section/set_section', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: `section=${id}`,
        });
    }, String(sectionId));
    await page.goto('/index.php/welcome');
    await page.waitForLoadState('networkidle');
}

async function editSection(page, sectionId) {
    await page.goto(`/index.php/sections/edit/${sectionId}`);
    await page.waitForLoadState('networkidle');
}

async function saveSection(page) {
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

// ==================== Form field tests ====================

test.describe('Section form — new fields', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
    });

    /**
     * Scénario: Une section peut déclarer qu'elle gère des planeurs
     *   Étant donné un administrateur modifiant une section
     *   Quand il consulte le formulaire
     *   Alors la gestion des planeurs peut être cochée
     */
    test('should display gestion_planeurs checkbox in section form', async ({ page }) => {
        await editSection(page, TEST_SECTION_ID);
        const field = page.locator('input[name="gestion_planeurs"][type="checkbox"]');
        await expect(field).toBeVisible();
    });

    /**
     * Scénario: Une section peut déclarer qu'elle gère des avions
     *   Étant donné un administrateur modifiant une section
     *   Quand il consulte le formulaire
     *   Alors la gestion des avions peut être cochée
     */
    test('should display gestion_avions checkbox in section form', async ({ page }) => {
        await editSection(page, TEST_SECTION_ID);
        const field = page.locator('input[name="gestion_avions"][type="checkbox"]');
        await expect(field).toBeVisible();
    });

    /**
     * Scénario: Une section peut renommer son menu des avions
     *   Étant donné un administrateur modifiant une section
     *   Quand il consulte le formulaire
     *   Alors le nom du menu des avions peut être saisi
     */
    test('should display libelle_menu_avions text field in section form', async ({ page }) => {
        await editSection(page, TEST_SECTION_ID);
        const field = page.locator('input[name="libelle_menu_avions"]');
        await expect(field).toBeVisible();
    });
});

// ==================== Menu visibility tests ====================

test.describe('Navigation menu visibility by section flags', () => {
    test.describe.configure({ mode: 'serial' });

    // Original values read before any test modifies the section.
    let originalGestionPlaneurs = false;
    let originalGestionAvions   = false;
    let originalLibelle         = '';

    test.beforeAll(async ({ browser }) => {
        // Read the current state of section 1 so we can restore it afterwards.
        const ctx  = await browser.newContext();
        const page = await ctx.newPage();
        await login(page);
        await editSection(page, TEST_SECTION_ID);
        originalGestionPlaneurs = await page.locator('input[name="gestion_planeurs"][type="checkbox"]').isChecked();
        originalGestionAvions   = await page.locator('input[name="gestion_avions"][type="checkbox"]').isChecked();
        originalLibelle         = await page.locator('input[name="libelle_menu_avions"]').inputValue();
        await ctx.close();
    });

    test.afterAll(async ({ browser }) => {
        // Restore section 1 to its exact state before the suite ran.
        const ctx  = await browser.newContext();
        const page = await ctx.newPage();
        await login(page);
        await editSection(page, TEST_SECTION_ID);
        const planeurs = page.locator('input[name="gestion_planeurs"][type="checkbox"]');
        const avions   = page.locator('input[name="gestion_avions"][type="checkbox"]');
        const label    = page.locator('input[name="libelle_menu_avions"]');
        if (originalGestionPlaneurs !== await planeurs.isChecked()) {
            if (originalGestionPlaneurs) await planeurs.check(); else await planeurs.uncheck();
        }
        if (originalGestionAvions !== await avions.isChecked()) {
            if (originalGestionAvions) await avions.check(); else await avions.uncheck();
        }
        await label.fill(originalLibelle);
        await saveSection(page);
        await ctx.close();
    });

    test.beforeEach(async ({ page }) => {
        await login(page);
        // Start each test with both flags OFF so all tests begin from a known state.
        await editSection(page, TEST_SECTION_ID);
        const planeurs = page.locator('input[name="gestion_planeurs"][type="checkbox"]');
        const avions   = page.locator('input[name="gestion_avions"][type="checkbox"]');
        if (await planeurs.isChecked()) await planeurs.uncheck();
        if (await avions.isChecked())   await avions.uncheck();
        await page.locator('input[name="libelle_menu_avions"]').fill('');
        await saveSection(page);
    });

    /**
     * Scénario: Une section sans planeur ni avion n'a pas ces menus
     *   Étant donné une section qui ne gère ni planeurs ni avions
     *   Quand un utilisateur choisit cette section
     *   Alors les menus des planeurs et des avions sont absents
     */
    test('flags OFF — both menus hidden', async ({ page }) => {
        await page.goto('/index.php/welcome');
        await page.waitForLoadState('networkidle');

        // Select section 1 via JS (section may be inherited from login redirect)
        await selectSection(page, TEST_SECTION_ID);

        const planeurMenu = page.locator('nav a.nav-link', { hasText: /planeur/i });
        const avionMenu   = page.locator('nav a.nav-link', { hasText: /avion/i });
        await expect(planeurMenu).toHaveCount(0);
        await expect(avionMenu).toHaveCount(0);
    });

    /**
     * Scénario: Une section gérant des planeurs a le menu des planeurs
     *   Étant donné une section qui gère des planeurs
     *   Quand un utilisateur choisit cette section
     *   Alors le menu des planeurs est présent
     */
    test('gestion_planeurs ON — Planeurs menu visible', async ({ page }) => {
        await editSection(page, TEST_SECTION_ID);
        await page.locator('input[name="gestion_planeurs"][type="checkbox"]').check();
        await saveSection(page);

        await selectSection(page, TEST_SECTION_ID);

        const planeurMenu = page.locator('nav a.nav-link.dropdown-toggle', { hasText: /planeur/i });
        await expect(planeurMenu).toBeVisible();
    });

    /**
     * Scénario: Une section gérant des avions a le menu des avions
     *   Étant donné une section qui gère des avions sans nom de menu particulier
     *   Quand un utilisateur choisit cette section
     *   Alors le menu des avions est présent sous son nom habituel
     */
    test('gestion_avions ON — Avions menu visible with default label', async ({ page }) => {
        await editSection(page, TEST_SECTION_ID);
        await page.locator('input[name="gestion_avions"][type="checkbox"]').check();
        await saveSection(page);

        await selectSection(page, TEST_SECTION_ID);

        // Default translation key gvv_menu_airplane — text contains "Avion" in French
        const avionMenu = page.locator('nav a.nav-link.dropdown-toggle', { hasText: /avion/i });
        await expect(avionMenu).toBeVisible();
    });

    /**
     * Scénario: Le menu des avions porte le nom choisi par la section
     *   Étant donné une section qui gère des avions et a renommé leur menu
     *   Quand un utilisateur choisit cette section
     *   Alors le menu porte le nom choisi
     */
    test('libelle_menu_avions set — custom label shown in menu', async ({ page }) => {
        await editSection(page, TEST_SECTION_ID);
        await page.locator('input[name="gestion_avions"][type="checkbox"]').check();
        await page.locator('input[name="libelle_menu_avions"]').fill(CUSTOM_LABEL);
        await saveSection(page);

        await selectSection(page, TEST_SECTION_ID);

        const customMenu = page.locator('nav a.nav-link.dropdown-toggle', { hasText: CUSTOM_LABEL });
        await expect(customMenu).toBeVisible();
    });
});
