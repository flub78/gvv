const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { csrfPost } = require('./helpers/csrf');

const MEMBER = 'testuser';

/**
 * Test to verify that 411 (client) accounts require a pilote association
 * and that duplicates are not allowed in the same section
 */
test.describe('Compte 411 validation rules', () => {

    let db;
    // Noms des comptes saisis par le test en cours, supprimés à la fin
    let accountNames = [];

    /** Nom de compte propre à ce passage, enregistré pour le nettoyage */
    function newAccountName(label) {
        const name = `${label} ${Date.now()}`;
        accountNames.push(name);
        return name;
    }

    /** Section où le membre a déjà (ou n'a pas encore) un compte client */
    async function findSection(withAccount) {
        const [rows] = await db.query(
            `SELECT s.id FROM sections s
             WHERE ${withAccount ? '' : 'NOT'} EXISTS (
                SELECT 1 FROM comptes c
                WHERE c.club = s.id AND c.codec = '411' AND c.pilote = ?)
             ORDER BY s.id LIMIT 1`, [MEMBER]);
        expect(rows.length, 'No suitable section for the test member').toBe(1);
        return rows[0].id;
    }

    async function findAccounts(name) {
        const [rows] = await db.query(
            'SELECT club, codec, pilote FROM comptes WHERE nom = ?', [name]);
        return rows;
    }

    /** Change de section ; la réponse reçue, la session est à jour */
    async function switchSection(page, sectionId) {
        const response = await csrfPost(page,
            '/index.php/user_roles_per_section/set_section',
            { form: { section: String(sectionId) } });
        expect(response.ok()).toBeTruthy();
    }

    /** Envoie le formulaire et attend le chargement de la page suivante */
    async function submitForm(page) {
        await Promise.all([
            page.waitForEvent('load'),
            page.click('input[type="submit"], button[type="submit"]')
        ]);
    }

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
    });

    test.afterEach(async () => {
        for (const name of accountNames) {
            await db.query('DELETE FROM comptes WHERE nom = ?', [name]);
        }
        accountNames = [];
    });

    test.afterAll(async () => {
        if (db) await db.end();
    });

    test.beforeEach(async ({ page }) => {
        // Login as admin
        await page.goto('/index.php/auth/login');
        await page.fill('input[name="username"]', 'testadmin');
        await page.fill('input[name="password"]', 'password');
        await page.click('button[type="submit"], input[type="submit"]');
        await page.waitForLoadState('networkidle');
    });

    /**
     * @feature Comptabilité
     * Scénario: Un compte client doit être rattaché à un membre
     *   Étant donné un administrateur qui crée un compte client
     *   Quand il l'enregistre sans choisir de membre
     *   Alors le compte est refusé
     *   Et un message demande de l'associer à un membre
     */
    test('should reject creation of 411 account without pilote', async ({ page }) => {
        // Navigate to account creation page
        await page.goto('/index.php/comptes/create');
        await page.waitForLoadState('networkidle');

        // Fill in account name
        await page.fill('input[name="nom"]',
            newAccountName('Test Client Sans Pilote'));

        // Select codec 411 (Clients)
        const codecSelect = page.locator('select[name="codec"]');
        await codecSelect.selectOption('411');

        // Wait for any JS to update the form
        await page.waitForTimeout(500);

        // Make sure pilote field is visible and empty (or select empty option)
        const piloteSelect = page.locator('select[name="pilote"]');

        // Check if the pilote select is visible
        const isVisible = await piloteSelect.isVisible();
        if (isVisible) {
            // Try to select empty option or leave empty
            try {
                await piloteSelect.selectOption('');
            } catch (e) {
                // If no empty option, just leave it as is
                console.log('Could not select empty pilote option');
            }
        }

        // Submit the form
        await submitForm(page);

        // Check we're still on the form page (validation failed)
        const isStillOnForm = await page.locator('input[name="nom"]').isVisible();

        expect(isStillOnForm, 'Expected to stay on form due to validation error').toBeTruthy();

        // Verify that an error message about pilote/membre is displayed
        const errorMessages = await page.locator('.text-danger, .alert-danger, .error, .invalid-feedback, p').allTextContents();
        const errorText = errorMessages.join(' ').toLowerCase();

        expect(errorText,
            'Expected error message mentioning pilote or membre requirement').toMatch(/pilote|membre|client|associé/i);
    });

    /**
     * @feature Comptabilité
     * Scénario: Un membre n'a qu'un compte client par section
     *   Étant donné un membre qui a déjà un compte client dans une section
     *   Quand un administrateur lui en crée un second dans cette section
     *   Alors le compte est refusé
     *   Et un message indique que ce membre en possède déjà un
     */
    test('should reject duplicate 411 account for same member in same section', async ({ page }) => {
        await switchSection(page, await findSection(true));

        // Navigate to account creation page
        await page.goto('/index.php/comptes/create');
        await page.waitForLoadState('networkidle');

        // Fill in account name
        const name = newAccountName('Duplicate Test Account');
        await page.fill('input[name="nom"]', name);

        // Select codec 411 (Clients)
        const codecSelect = page.locator('select[name="codec"]');
        await codecSelect.selectOption('411');

        // Wait for pilote field to become visible
        await page.waitForTimeout(500);

        // Select the member who already has a 411 account in this section
        const piloteSelect = page.locator('select[name="pilote"]');
        await expect(piloteSelect).toBeVisible();
        await piloteSelect.selectOption(MEMBER);

        // Submit the form
        await submitForm(page);

        // Check we're still on the form page (validation failed)
        const isStillOnForm = await page.locator('input[name="nom"]').isVisible();

        expect(isStillOnForm, 'Expected to stay on form due to duplicate validation error').toBeTruthy();

        // Verify that an error message about duplicate is displayed
        const errorMessages = await page.locator('.text-danger, .alert-danger, .error, .invalid-feedback, p').allTextContents();
        const errorText = errorMessages.join(' ').toLowerCase();

        expect(errorText,
            'Expected error message mentioning duplicate or existing account').toMatch(/possède déjà un compte client/i);
        expect(await findAccounts(name)).toHaveLength(0);
    });

    /**
     * @feature Comptabilité
     * Scénario: Un membre peut avoir un compte client dans une autre section
     *   Étant donné un membre sans compte client dans une section
     *   Et qui en possède un dans une autre section
     *   Quand un administrateur lui en crée un dans la première
     *   Alors le compte est créé dans cette section, au nom du membre
     */
    test('should allow 411 account for same member in different section', async ({ page }) => {
        await findSection(true); // the member has an account elsewhere
        const sectionId = await findSection(false);
        await switchSection(page, sectionId);

        // Navigate to account creation page
        await page.goto('/index.php/comptes/create');
        await page.waitForLoadState('networkidle');

        // Generate unique account name
        const uniqueName = newAccountName('Test Other Section Account');

        // Fill in account name
        await page.fill('input[name="nom"]', uniqueName);

        // Select codec 411 (Clients)
        const codecSelect = page.locator('select[name="codec"]');
        await codecSelect.selectOption('411');

        // Wait for pilote field to become visible
        await page.waitForTimeout(500);

        // Select the member - should be allowed because we're in a different section
        const piloteSelect = page.locator('select[name="pilote"]');
        await expect(piloteSelect).toBeVisible();
        await piloteSelect.selectOption(MEMBER);

        // Submit the form
        await submitForm(page);

        // The account exists, in the chosen section
        expect(await findAccounts(uniqueName)).toEqual([
            { club: sectionId, codec: '411', pilote: MEMBER }
        ]);
    });
});
