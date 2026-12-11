/**
 * @feature Sauvegarde et migrations
 *
 * Le schéma initial d'une installation neuve se construit désormais en ligne
 * de commande à partir des migrations : l'ancienne fonction de l'application
 * qui le produisait à partir de la base en service a disparu.
 *
 * Utilisateur de test (bin/create_test_users.sh) : panoramix, administrateur du club.
 *
 * Usage:
 *   npx playwright test tests/schema-initial-carte-retiree.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

const PANORAMIX = { username: 'panoramix', password: 'password', section: '1' };

test.describe('Schéma initial : ancienne fonction retirée', () => {

    /**
     * Scénario: L'ancienne production du schéma initial n'est plus proposée
     *   Étant donné un administrateur du club connecté
     *   Quand il ouvre l'administration de l'application
     *   Alors aucune carte ne propose de produire le schéma initial
     *   Et l'ancienne adresse de cette fonction n'est plus servie
     */
    test('old initial schema page is gone', async ({ page }) => {
        const loginPage = new LoginPage(page);
        await loginPage.open();
        await loginPage.login(PANORAMIX.username, PANORAMIX.password, PANORAMIX.section);

        for (const route of ['welcome/section/admin_sys', 'admin']) {
            await loginPage.goto(route);
            await page.waitForLoadState('domcontentloaded');
            await expect(page.locator('a[href*="generate_initial_schema"]')).toHaveCount(0);
        }

        const response = await page.request.get('index.php/admin/generate_initial_schema');
        expect(response.status()).toBe(404);
    });
});
