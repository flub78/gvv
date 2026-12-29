/**
 * @fileoverview Playwright tests for sections display order (ordre_affichage) functionality
 * @description Tests the display order field in the sections management interface.
 *              Validates that the ordre_affichage field is properly displayed in the sections list,
 *              can be edited for existing sections, and is available when creating new sections.
 * 
 * @module tests/sections_ordre_affichage.spec
 * @requires @playwright/test
 * 
 * @author GVV Development Team
 * @version 1.0.0
 * @since 2024
 *
 * @feature Sections
 */

/**
 * Test suite for sections display order functionality
 * @test {Sections} ordre_affichage field management
 */

/**
 * Setup hook - runs before each test
 * Authenticates as admin user and handles section selection if required
 * @async
 * @param {Object} page - Playwright page object
 * @returns {Promise<void>}
 */

/**
 * Test: Verify ordre_affichage column is visible in sections list
 * @test {Table} should display ordre_affichage field in sections list
 * @async
 * @param {Object} page - Playwright page object
 * @returns {Promise<void>}
 */

/**
 * Test: Edit a section and set the ordre_affichage value
 * @test {Form} should be able to edit a section and set ordre_affichage
 * @async
 * @param {Object} page - Playwright page object
 * @returns {Promise<void>}
 */

/**
 * Test: Create a new section with ordre_affichage field
 * @test {Form} should create a new section with ordre_affichage
 * @async
 * @param {Object} page - Playwright page object
 * @returns {Promise<void>}
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');
const { releverLignes, remettreParCle } = require('./helpers/dbSnapshot');

// Use a fixed section ID so tests are deterministic regardless of table ordering.
const TEST_SECTION_ID = 1;
const TEST_SECTION_NAME = 'Section Test Ordre';

async function login(page) {
    await page.goto('/index.php/auth/login');
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', 'testadmin');
    await page.fill('input[name="password"]', 'password');
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function deleteTestSections(page) {
    await page.goto('/index.php/sections/page');
    await page.waitForLoadState('networkidle');
    const dialogHandler = dialog => dialog.accept();
    page.on('dialog', dialogHandler);
    try {
        let found = true;
        while (found) {
            const testRow = page.locator('table tbody tr').filter({ hasText: TEST_SECTION_NAME }).first();
            found = await testRow.count() > 0;
            if (found) {
                await testRow.locator('a[href*="delete"]').click();
                await page.waitForLoadState('networkidle');
            }
        }
    } finally {
        page.off('dialog', dialogHandler);
    }
}

test.describe('Sections ordre affichage', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
    });

    test.afterEach(async ({ page }) => {
        try {
            await deleteTestSections(page);
        } catch (e) {
            // Cleanup failure must not mask test failure
        }
    });

    /**
     * Scénario: La liste des sections indique leur ordre d'affichage
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la liste des sections
     *   Alors l'ordre de chaque section est présenté
     */
    test('should display ordre_affichage field in sections list', async ({ page }) => {
        await page.goto('/index.php/sections/page');
        const headers = await page.locator('table thead th').allTextContents();
        expect(headers).toContain('Ordre');
    });

    /**
     * @feature Sections
     * Scénario: L'administrateur change l'ordre d'affichage d'une section
     *   Étant donné une section du club
     *   Quand l'administrateur modifie son ordre d'affichage
     *   Alors la modification est enregistrée sans erreur
     */
    test('should be able to edit a section and set ordre_affichage', async ({ page }) => {
        // The form saves every field of the section (empty values, default
        // colour): the section is put back exactly as found, even on failure.
        const db = await mysql.createConnection(DB_CONFIG_EXACT);
        const avant = await releverLignes(db, 'sections', 'id = ?', [TEST_SECTION_ID]);
        try {
            // Navigate directly to the edit form of a known section.
            await page.goto(`/index.php/sections/edit/${TEST_SECTION_ID}`);
            await page.waitForLoadState('networkidle');

            const ordreField = page.locator('input[name="ordre_affichage"]');
            await expect(ordreField).toBeVisible();

            // Change the value.
            await ordreField.fill('10');
            await page.click('button[type="submit"], input[type="submit"]');
            await page.waitForLoadState('networkidle');

            const [[section]] = await db.query(
                'SELECT ordre_affichage FROM sections WHERE id = ?', [TEST_SECTION_ID]);
            expect(section.ordre_affichage).toBe(10);
        } finally {
            await remettreParCle(db, 'sections', 'id', avant);
            await db.end();
        }
    });

    /**
     * Scénario: Une section est créée avec son ordre d'affichage
     *   Étant donné un administrateur connecté
     *   Quand il crée une section en indiquant son ordre
     *   Alors la section figure dans la liste
     */
    test('should create a new section with ordre_affichage', async ({ page }) => {
        await page.goto('/index.php/sections/page');
        await page.click('a[href*="sections/create"]');
        await page.waitForSelector('form');

        await page.fill('input[name="nom"]', TEST_SECTION_NAME);
        await page.fill('input[name="description"]', 'Test description');
        await page.fill('input[name="acronyme"]', 'STO');

        const ordreField = page.locator('input[name="ordre_affichage"]');
        await expect(ordreField).toBeVisible();
        await ordreField.fill('99');

        await page.click('button[type="submit"], input[type="submit"]');
        await page.waitForURL('**/sections/page');

        const sections = await page.locator('table tbody tr td').allTextContents();
        expect(sections.some(text => text.includes(TEST_SECTION_NAME))).toBeTruthy();
        // Cleanup handled by afterEach — runs even if the test fails
    });
});
