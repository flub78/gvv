/**
 * Playwright smoke tests — Paiements en ligne : configuration admin HelloAsso (EF5)
 *
 * Tests:
 * 1. Access denied for a non-admin user (asterix)
 * 2. Admin user (testadmin) can reach the form and select a section
 * 3. Saving the config shows a success message and values are reloaded correctly
 * 4. [SKIP] Test-connexion button (requires live sandbox credentials)
 *
 * Test users:
 *   testadmin / password — admin (role_id=2)
 *   asterix   / password — regular user (role_id=1, section 1 Planeur)
 *
 * La configuration de la section testée est relevée avant les tests et
 * remise telle quelle à la fin, même en cas d'échec. Le compte de passage
 * choisi est un compte créé par le test, supprimé à la fin, avec le code 467
 * du plan comptable si le test a dû l'ajouter.
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/paiements-en-ligne-admin-config.spec.js --reporter=line
 *
 * @feature Paiements en ligne
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { releverLignes, remettreLignes } = require('./helpers/dbSnapshot');

// ─── Serial mode ──────────────────────────────────────────────────────────────
test.describe.configure({ mode: 'serial' });

// ─── Configuration ────────────────────────────────────────────────────────────

const ADMIN_USER     = 'testadmin';
const PILOT_USER     = 'asterix';
const PASSWORD       = 'password';
// Section Général (4) quand le club l'a, sinon sa première section
let SECTION_ID = null;
const ADMIN_CONFIG_URL = '/index.php/paiements_en_ligne/admin_config';

// DB access : paramètres de la base du club testé (fichiers non suivis par git)
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');

const MARQUE = `PW passage ${Date.now()}`;

// Test config values written during save test
const TEST_CLIENT_ID  = 'test_client_playwright';
const TEST_SLUG       = 'aeroclub-playwright-test';

// ─── DB helpers ───────────────────────────────────────────────────────────────

let db;
let releve = [];
let comptePassageId = null;
let codeAjoute = false;   // code 467 ajouté au plan comptable par le test

const CONFIG_SECTION = 'club = ? AND plateforme = \'helloasso\'';

// ─── Login helpers ────────────────────────────────────────────────────────────

async function loginAs(page, username, section = null) {
    await page.goto('/index.php/auth/logout');
    await page.waitForLoadState('domcontentloaded');

    await page.goto('/index.php/auth/login');
    await page.waitForLoadState('domcontentloaded');
    await page.fill('input[name="username"]', username);
    await page.fill('input[name="password"]', PASSWORD);

    const sectionSelect = page.locator('select[name="section"]');
    // Section choisie seulement si le club l'a (sinon celle proposée)
    if (section && await sectionSelect.count() > 0
        && await sectionSelect.locator(`option[value="${section}"]`).count() > 0) {
        await sectionSelect.selectOption(String(section));
    }
    await page.click('input[type="submit"], button[type="submit"]');
    await page.waitForLoadState('domcontentloaded');

    // Dismiss "Message du jour" modal if present
    try {
        const btn = page.locator('button:has-text("OK"), button:has-text("ok")');
        if (await btn.isVisible({ timeout: 2000 })) {
            await btn.click();
            await page.waitForTimeout(500);
        }
    } catch (_) {}
}

// ─── Tests ────────────────────────────────────────────────────────────────────

test.describe('EF5 — Admin config HelloAsso', () => {

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG_EXACT);
        const [[section]] = await db.query(
            'SELECT id FROM sections WHERE id <> 0 ORDER BY id = 4 DESC, id LIMIT 1');
        SECTION_ID = section.id;
        releve = await releverLignes(db, 'paiements_en_ligne_config',
            CONFIG_SECTION, [SECTION_ID]);
        // Le compte de passage doit être un 467 : code ajouté au plan
        // comptable du club s'il ne l'a pas
        const [code] = await db.query("SELECT pcode FROM planc WHERE pcode = '467'");
        if (code.length === 0) {
            await db.query("INSERT INTO planc (pcode, pdesc) VALUES ('467', ?)", [MARQUE]);
            codeAjoute = true;
        }
        const [r] = await db.query(
            `INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par)
             VALUES (?, '', ?, '467', 1, 0, 0, ?, 'testadmin')`,
            [MARQUE, MARQUE, SECTION_ID]);
        comptePassageId = r.insertId;
    });

    test.afterAll(async () => {
        if (!db) return;
        try {
            await remettreLignes(db, 'paiements_en_ligne_config',
                CONFIG_SECTION, [SECTION_ID], releve);
            await db.query('DELETE FROM comptes WHERE `desc` = ?', [MARQUE]);
            if (codeAjoute) {
                await db.query("DELETE FROM planc WHERE pcode = '467' AND pdesc = ?", [MARQUE]);
            }
        } finally {
            await db.end();
        }
    });

    // ── Access control ───────────────────────────────────────────────────────

    /**
     * Scénario: Un pilote ne peut pas configurer les paiements en ligne
     *   Étant donné un pilote connecté sans droit d'administration
     *   Quand il ouvre la configuration des paiements en ligne
     *   Alors l'accès lui est refusé
     */
    test('non-admin user is denied access to admin_config', async ({ page }) => {
        await loginAs(page, PILOT_USER, SECTION_ID);

        await page.goto(ADMIN_CONFIG_URL);
        await page.waitForLoadState('domcontentloaded');

        const url     = page.url();
        const content = await page.content();

        const isDenied =
            url.includes('/auth/deny') ||
            url.includes('/auth/login') ||
            content.includes('Accès non autorisé') ||
            content.includes('Accès refusé') ||
            content.includes('Accès réservé aux administrateurs') ||
            content.includes('réservé');

        expect(isDenied,
            `Expected access DENIED for ${PILOT_USER} on admin_config (URL: ${url})`
        ).toBe(true);
    });

    // ── Admin can reach the form ──────────────────────────────────────────────

    /**
     * Scénario: Un administrateur accède à la configuration des paiements en ligne
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la configuration des paiements en ligne
     *   Alors la page HelloAsso s'affiche sans erreur
     *   Et il peut choisir une section
     */
    test('admin user can open admin_config without PHP errors', async ({ page }) => {
        await loginAs(page, ADMIN_USER);

        await page.goto(ADMIN_CONFIG_URL);
        await page.waitForLoadState('domcontentloaded');

        const bodyText = await page.textContent('body');
        expect(bodyText).not.toContain('Fatal error');
        expect(bodyText).not.toContain('Parse error');
        expect(bodyText).not.toContain('A PHP Error was encountered');
        expect(bodyText).not.toContain('An uncaught Exception was encountered');

        // Section selector visible
        await expect(page.locator('select.form-select').first()).toBeVisible();

        // Page title present
        await expect(page.locator('h3')).toContainText('HelloAsso');
    });

    /**
     * Scénario: L'administrateur configure les paiements d'une section
     *   Étant donné un administrateur connecté
     *   Quand il choisit une section dans la configuration des paiements en ligne
     *   Alors il peut saisir les identifiants HelloAsso de la section
     *   Et il peut régler le bar, le compte de passage et les montants limites
     *   Et il peut enregistrer
     */
    test('admin selects a section and config form is shown', async ({ page }) => {
        await loginAs(page, ADMIN_USER);

        await page.goto(`${ADMIN_CONFIG_URL}?section=${SECTION_ID}`);
        await page.waitForLoadState('domcontentloaded');

        const bodyText = await page.textContent('body');
        expect(bodyText).not.toContain('Fatal error');
        expect(bodyText).not.toContain('A PHP Error was encountered');

        // The three config cards should be present
        await expect(page.locator('text=Client ID')).toBeVisible();
        await expect(page.locator('text=Slug')).toBeVisible();
        await expect(page.locator('input[name="client_id"]')).toBeVisible();
        await expect(page.locator('input[name="account_slug"]')).toBeVisible();

        // Bar config card
        await expect(page.locator('input[name="has_bar"]')).toBeVisible();

        // Transaction params card
        await expect(page.locator('select[name="compte_passage"]')).toBeVisible();
        await expect(page.locator('input[name="montant_min"]')).toBeVisible();
        await expect(page.locator('input[name="montant_max"]')).toBeVisible();

        // Save button
        await expect(page.locator('button[value="save"]')).toBeVisible();
    });

    // ── Save and reload ───────────────────────────────────────────────────────

    /**
     * @feature Paiements en ligne
     * Scénario: L'administrateur enregistre la configuration HelloAsso d'une section
     *   Étant donné un administrateur sur la configuration des paiements d'une section
     *   Quand il saisit l'identifiant client, le nom du compte HelloAsso et le compte de passage
     *   Et qu'il enregistre
     *   Alors l'enregistrement est confirmé
     *   Et les valeurs saisies sont retrouvées en rouvrant la configuration
     */
    test('saving config shows success and values are reloaded', async ({ page }) => {
        await loginAs(page, ADMIN_USER);

        await page.goto(`${ADMIN_CONFIG_URL}?section=${SECTION_ID}`);
        await page.waitForLoadState('domcontentloaded');

        // Fill test values
        await page.fill('input[name="client_id"]', TEST_CLIENT_ID);
        await page.fill('input[name="account_slug"]', TEST_SLUG);

        // compte_passage is mandatory : the test's own 467 account
        await page.locator('select[name="compte_passage"]')
            .selectOption(String(comptePassageId));

        // Submit
        await page.click('button[value="save"]');
        await page.waitForLoadState('domcontentloaded');

        const bodyAfterSave = await page.textContent('body');
        expect(bodyAfterSave).not.toContain('Fatal error');

        // Success message
        const hasSuccess =
            bodyAfterSave.includes('enregistrée') ||
            bodyAfterSave.includes('Configuration saved') ||
            bodyAfterSave.includes('Configuration opgeslagen') ||
            page.url().includes('section=' + SECTION_ID);

        expect(hasSuccess,
            'Expected a success message or a redirect back to the config page'
        ).toBe(true);

        // Reload same URL and verify values are preserved
        await page.goto(`${ADMIN_CONFIG_URL}?section=${SECTION_ID}`);
        await page.waitForLoadState('domcontentloaded');

        const clientIdValue = await page.inputValue('input[name="client_id"]');
        expect(clientIdValue).toBe(TEST_CLIENT_ID);

        const slugValue = await page.inputValue('input[name="account_slug"]');
        expect(slugValue).toBe(TEST_SLUG);
    });

    // ── [SKIP] Test connexion button ──────────────────────────────────────────

    /**
     * Scénario: L'administrateur vérifie la connexion à HelloAsso
     *   Étant donné une section configurée avec des identifiants HelloAsso de test valides
     *   Quand l'administrateur teste la connexion
     *   Alors l'application lui annonce que la connexion a réussi
     */
    test.skip('test-connexion button returns success in sandbox mode', async ({ page }) => {
        // Skipped: requires live HelloAsso sandbox credentials configured in DB.
        // To run manually: configure section 1 with valid sandbox client_id/secret,
        // then remove the test.skip() marker.
        await loginAs(page, ADMIN_USER);
        await page.goto(`${ADMIN_CONFIG_URL}?section=${SECTION_ID}`);
        await page.waitForLoadState('domcontentloaded');

        // Click test connection button and wait for AJAX result
        await page.click('button.btn-outline-info');
        await page.waitForTimeout(3000);

        const resultText = await page.textContent('#test-result');
        expect(resultText).toContain('succès');
    });

});
