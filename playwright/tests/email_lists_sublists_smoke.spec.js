/**
 * @feature Listes de diffusion
 */

// @ts-check
const { test, expect } = require('@playwright/test');

test.describe('Email Lists - Sublists Smoke Test', () => {
    test.beforeEach(async ({ page }) => {
        // Login as testadmin
        await page.goto('/index.php/auth/login');
        await page.fill('input[name="username"]', 'testadmin');
        await page.fill('input[name="password"]', 'password');
        await page.click('button[type="submit"], input[type="submit"]');

        // Wait for redirect after login
        await page.waitForLoadState('networkidle');
    });

    /**
     * Scénario: Les sous-listes sont accessibles depuis la modification d'une liste
     *   Étant donné une liste de diffusion existante
     *   Quand un responsable la modifie et ouvre ses sous-listes
     *   Alors les sous-listes s'affichent
     */
    test('can access sublists tab in edit mode', async ({ page }) => {
        // Navigate to email lists
        await page.goto('/index.php/email_lists');

        // Click first edit button
        const editButton = page.locator('a[href*="/email_lists/edit/"]').first();
        await expect(editButton).toBeVisible();
        await editButton.click();

        // Wait for edit page to load
        await page.waitForLoadState('networkidle');

        // Verify sublists tab exists
        const sublistsTab = page.locator('#sublists-tab');
        await expect(sublistsTab).toBeVisible();

        // Click sublists tab
        await sublistsTab.click();

        // Verify tab content loaded
        const tabContent = page.locator('#sublists');
        await expect(tabContent).toBeVisible();

        // Verify either sublists content or "save first" message is shown
        const hasContent = await page.locator('.sublists-tab-container').isVisible().catch(() => false);
        const hasSaveMessage = await page.locator('text=/save first/i').isVisible().catch(() => false);
        
        expect(hasContent || hasSaveMessage).toBeTruthy();
    });

    test('sublists tab shows appropriate message in creation mode', async ({ page }) => {
        // Navigate to create new list
        await page.goto('/index.php/email_lists/create');

        // Wait for page load
        await page.waitForLoadState('networkidle');

        // Verify sublists tab exists
        const sublistsTab = page.locator('#sublists-tab');
        
        // If tab exists, click it and verify message
        if (await sublistsTab.isVisible()) {
            await sublistsTab.click();
            
            // Should show "save first" message
            const saveMessage = page.locator('text=/save.*first/i');
            await expect(saveMessage).toBeVisible();
        }
    });

    /**
     * Scénario: Voir les sous-listes actuelles et celles qui peuvent être ajoutées
     *   Étant donné une liste de diffusion existante
     *   Quand un responsable ouvre ses sous-listes
     *   Alors les sous-listes actuelles sont présentées, ou leur absence est indiquée
     *   Et les listes disponibles sont proposées
     */
    test('can see current sublists and available lists', async ({ page }) => {
        // Navigate to email lists
        await page.goto('/index.php/email_lists');

        // Click first edit button
        await page.locator('a[href*="/email_lists/edit/"]').first().click();
        await page.waitForLoadState('networkidle');

        // Click sublists tab
        await page.click('#sublists-tab');

        // Wait for tab content
        await page.waitForSelector('#sublists', { state: 'visible' });

        // Check for "Sous-listes actuelles" heading (current sublists section)
        const currentSublistsHeading = page.locator('h6:has-text("Sous-listes actuelles")');
        await expect(currentSublistsHeading).toBeVisible();

        // Check for either configured sublists or "no sublists" message
        const hasNoSublistsMsg = await page.locator('text=/Aucune sous-liste configurée/i').isVisible().catch(() => false);
        const hasSublistsList = await page.locator('h6:has-text("Sous-listes actuelles")').textContent();

        // Either should have "Aucune sous-liste" message or a count > 0
        expect(hasNoSublistsMsg || (hasSublistsList && hasSublistsList.match(/\d+/))).toBeTruthy();

        // Check for "Listes disponibles" heading (available lists section)
        const availableListsHeading = page.locator('h6:has-text("Listes disponibles")');
        await expect(availableListsHeading).toBeVisible();
    });
});
