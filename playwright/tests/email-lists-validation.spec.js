/**
 * @feature Listes de diffusion
 */

const { test, expect } = require('@playwright/test');

/**
 * Test validation errors for email list creation
 * Verifies that CodeIgniter validation errors are displayed properly
 */
test.describe('Email Lists - Validation Errors', () => {
    test.beforeEach(async ({ page }) => {
        // Login as testadmin
        await page.goto('/index.php/auth/login');
        await page.fill('input[name="username"]', 'testadmin');
        await page.fill('input[name="password"]', 'password');
        await page.click('button[type="submit"], input[type="submit"]');

        // Wait for login to complete
        await page.waitForLoadState('networkidle');

        // Navigate to create page
        await page.goto('/index.php/email_lists/create');
    });

    /**
     * Scénario: L'erreur sur un nom de liste trop long s'affiche près du nom
     *   Étant donné un responsable sur la page de création d'une liste de diffusion
     *   Quand il valide avec un nom beaucoup trop long
     *   Alors une erreur s'affiche à côté du nom
     */
    test('should show field-specific validation error for name too long', async ({ page }) => {
        // Fill name with more than 255 characters
        const longName = 'A'.repeat(300);

        // Remove HTML5 required attribute to test server-side validation
        await page.evaluate(() => {
            document.querySelector('input[name="name"]').removeAttribute('required');
            document.querySelector('input[name="name"]').removeAttribute('maxlength');
            document.querySelector('select[name="active_member"]').removeAttribute('required');
        });

        await page.fill('input[name="name"]', longName);
        await page.selectOption('select[name="active_member"]', 'active');

        // Submit the form
        await page.click('button[type="submit"]');

        // Wait for page to reload with validation errors
        await page.waitForLoadState('networkidle');

        // Check for validation error near the name field
        const nameFieldContainer = page.locator('.row:has(input[name="name"])');
        await expect(nameFieldContainer.locator('.invalid-feedback')).toBeVisible();

        console.log('✓ Field-specific validation error displayed for name field');
    });

    /**
     * Scénario: Une description de liste trop longue est refusée
     *   Étant donné un responsable sur la page de création d'une liste de diffusion
     *   Quand il valide avec une description beaucoup trop longue
     *   Alors la liste n'est pas créée
     *   Et une erreur s'affiche à côté de la description
     */
    test('should show validation error for description too long', async ({ page }) => {
        // Fill description with more than 1000 characters
        const longDescription = 'B'.repeat(1100);

        // Remove HTML5 maxlength to test server-side validation
        await page.evaluate(() => {
            document.querySelector('textarea[name="description"]').removeAttribute('maxlength');
        });

        await page.fill('input[name="name"]', 'Test List');
        await page.fill('textarea[name="description"]', longDescription);
        await page.selectOption('select[name="active_member"]', 'active');

        // Submit the form
        await page.click('button[type="submit"]');

        // Wait for page to reload with validation errors
        await page.waitForLoadState('networkidle');

        // Check that we're on create or store page (validation may keep us on either)
        await expect(page).toHaveURL(/email_lists\/(create|store)$/);

        // Check for validation error near the description field
        const descFieldContainer = page.locator('.row:has(textarea[name="description"])');
        await expect(descFieldContainer.locator('.invalid-feedback')).toBeVisible();

        console.log('✓ Field-specific validation error displayed for description field');
    });

    /**
     * Scénario: Une liste de diffusion ne peut pas être créée avec un choix falsifié
     *   Étant donné un responsable sur la page de création d'une liste de diffusion
     *   Quand le choix des membres concernés est falsifié avant la validation
     *   Alors la liste n'est pas créée
     *   Et seuls les choix prévus sont proposés
     */
    test('should reject invalid active_member value (security)', async ({ page }) => {
        await page.fill('input[name="name"]', 'Test List');

        // Try to submit with invalid active_member value via JavaScript (simulating form tampering)
        await page.evaluate(() => {
            // Add an invalid option
            const select = document.querySelector('select[name="active_member"]');
            const invalidOption = document.createElement('option');
            invalidOption.value = 'invalid_value';
            invalidOption.text = 'Invalid';
            invalidOption.selected = true;
            select.appendChild(invalidOption);
        });

        // Submit the form
        await page.click('button[type="submit"]');

        // Wait for page to reload
        await page.waitForLoadState('networkidle');

        // Check that we're still on create page (form was rejected)
        await expect(page).toHaveURL(/email_lists\/(create|store)$/);

        // Verify that the invalid value was rejected and field reset to a valid value
        // Backend security validation should have rejected 'invalid_value' and reset to default
        const activeMemSelect = page.locator('select[name="active_member"]');
        const currentValue = await activeMemSelect.inputValue();

        // Should be one of the valid values (active, inactive, all), NOT 'invalid_value'
        expect(['active', 'inactive', 'all']).toContain(currentValue);
        expect(currentValue).not.toBe('invalid_value');

        console.log('✓ Invalid active_member value rejected by backend (security validation)');
    });

    /**
     * Scénario: Une erreur de saisie ne fait pas perdre le reste de la saisie
     *   Étant donné un responsable qui crée une liste de diffusion avec un nom trop long
     *   Quand il valide
     *   Alors la description et le choix des membres concernés sont conservés
     */
    test('should preserve form values after validation error', async ({ page }) => {
        const testName = 'Test List ' + Date.now();
        const testDesc = 'Test description';

        // Remove required/maxlength to trigger server validation
        await page.evaluate(() => {
            document.querySelector('input[name="name"]').removeAttribute('maxlength');
        });

        // Fill with invalid data (name too long)
        await page.fill('input[name="name"]', testName.repeat(20));
        await page.fill('textarea[name="description"]', testDesc);
        await page.selectOption('select[name="active_member"]', 'inactive');

        // Submit the form
        await page.click('button[type="submit"]');

        // Wait for page to reload
        await page.waitForLoadState('networkidle');

        // Verify that description and active_member are preserved
        await expect(page.locator('textarea[name="description"]')).toHaveValue(testDesc);
        await expect(page.locator('select[name="active_member"]')).toHaveValue('inactive');

        console.log('✓ Form values preserved after validation error');
    });
});
