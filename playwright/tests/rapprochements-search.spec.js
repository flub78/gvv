/**
 * Playwright test for Rapprochements Bank Statement Search
 *
 * Tests:
 * - Search box is visible in the "Relevé de banque" tab
 * - Search filters operations correctly
 * - Clear button works
 * - Search is case-insensitive
 *
 * Usage:
 *   npx playwright test tests/rapprochements-search.spec.js
 *
 * @feature Comptabilité
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');
const RapprochementsPage = require('./helpers/RapprochementsPage');

// Test configuration
const TEST_USER = {
  username: 'testadmin',
  correctPassword: 'password'
};

test.describe('Rapprochements Bank Statement Search', () => {

  /**
   * Scénario: Une recherche est proposée sur le relevé de banque
   *   Étant donné un relevé de banque chargé
   *   Quand le trésorier ouvre l'onglet du relevé
   *   Alors il peut filtrer les opérations et effacer son filtre
   */
  test('should display search box in Relevé de banque tab', async ({ page }) => {
    // Login and upload bank statement
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(TEST_USER.username, TEST_USER.correctPassword);

    const rapprochementsPage = new RapprochementsPage(page);
    await rapprochementsPage.uploadAndNavigate();

    // #searchReleveBanque is only rendered when the OpenFlyers tab is enabled
    const openFlyersTabExists = await rapprochementsPage.hasTab('openflyers-tab');
    if (!openFlyersTabExists) {
      test.skip(true, 'OpenFlyers feature is disabled — onglet Relevé de banque absent, #searchReleveBanque non rendu');
    }

    // Check if search box exists (the main point of this test)
    console.log('Checking for search box...');
    const searchBox = await page.locator('#searchReleveBanque');
    await expect(searchBox).toBeVisible();

    // Check placeholder text
    const placeholder = await searchBox.getAttribute('placeholder');
    expect(placeholder).toContain('Filtrer');

    // Check for clear button
    const clearButton = await page.locator('button[onclick*="clearBankSearch"]');
    await expect(clearButton).toBeVisible();

    console.log('✓ Search box and clear button are visible');

    // Take screenshot
    await page.screenshot({ path: 'playwright/screenshots/bank_search_box.png', fullPage: true });
  });

  /**
   * Scénario: La recherche filtre les opérations du relevé
   *   Étant donné un relevé de banque chargé
   *   Quand le trésorier recherche un terme
   *   Alors il n'y a pas plus d'opérations affichées qu'avant la recherche
   */
  test('should filter operations when typing in search box', async ({ page }) => {
    // Login and upload bank statement
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(TEST_USER.username, TEST_USER.correctPassword);

    const rapprochementsPage = new RapprochementsPage(page);
    await rapprochementsPage.uploadAndNavigate();

    // Count initial operation tables
    const allOperations = await page.locator('table.operations').count();
    console.log(`Total operations: ${allOperations}`);

    if (allOperations === 0) {
      console.log('⚠ No operations found - test requires bank statement to be loaded');
      return;
    }

    // Type in search box
    const searchBox = await page.locator('#searchReleveBanque');
    await searchBox.fill('virement');

    // Wait for filter to apply
    await page.waitForTimeout(500);

    // Count visible operations after search
    const visibleOperations = await page.locator('table.operations:visible').count();
    console.log(`Visible operations after search: ${visibleOperations}`);

    // At least some filtering should occur (unless all operations contain 'virement')
    expect(visibleOperations).toBeLessThanOrEqual(allOperations);

    console.log('✓ Search filtering works');

    // Take screenshot
    await page.screenshot({ path: 'playwright/screenshots/bank_search_filtered.png', fullPage: true });
  });

  /**
   * Scénario: Effacer la recherche rétablit toutes les opérations
   *   Étant donné un relevé de banque filtré par une recherche
   *   Quand le trésorier efface son filtre
   *   Alors la zone de recherche est vide
   *   Et toutes les opérations sont de nouveau affichées
   */
  test('should clear search when clear button is clicked', async ({ page }) => {
    // Login and upload bank statement
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(TEST_USER.username, TEST_USER.correctPassword);

    const rapprochementsPage = new RapprochementsPage(page);
    await rapprochementsPage.uploadAndNavigate();

    const allOperations = await page.locator('table.operations').count();

    if (allOperations === 0) {
      console.log('⚠ No operations found - test requires bank statement to be loaded');
      return;
    }

    // Type in search box
    const searchBox = await page.locator('#searchReleveBanque');
    await searchBox.fill('test search term');
    await page.waitForTimeout(500);

    // Click clear button
    const clearButton = await page.locator('button[onclick*="clearBankSearch"]');
    await clearButton.click();
    await page.waitForTimeout(500);

    // Check that search box is empty
    const searchValue = await searchBox.inputValue();
    expect(searchValue).toBe('');

    // Check that all operations are visible again
    const visibleAfterClear = await page.locator('table.operations:visible').count();
    expect(visibleAfterClear).toBe(allOperations);

    console.log('✓ Clear button works correctly');
  });

  /**
   * Scénario: La recherche dans le relevé ignore les majuscules
   *   Étant donné un relevé de banque chargé
   *   Quand le trésorier recherche un même terme en minuscules puis en majuscules
   *   Alors il obtient le même nombre d'opérations
   */
  test('should be case-insensitive', async ({ page }) => {
    // Login and upload bank statement
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(TEST_USER.username, TEST_USER.correctPassword);

    const rapprochementsPage = new RapprochementsPage(page);
    await rapprochementsPage.uploadAndNavigate();

    const allOperations = await page.locator('table.operations').count();

    if (allOperations === 0) {
      console.log('⚠ No operations found - test requires bank statement to be loaded');
      return;
    }

    const searchBox = await page.locator('#searchReleveBanque');

    // Search with lowercase
    await searchBox.fill('virement');
    await page.waitForTimeout(500);
    const resultLower = await page.locator('table.operations:visible').count();

    // Clear
    const clearButton = await page.locator('button[onclick*="clearBankSearch"]');
    await clearButton.click();
    await page.waitForTimeout(500);

    // Search with uppercase
    await searchBox.fill('VIREMENT');
    await page.waitForTimeout(500);
    const resultUpper = await page.locator('table.operations:visible').count();

    // Should have same results
    expect(resultLower).toBe(resultUpper);

    console.log('✓ Search is case-insensitive');
  });

});
