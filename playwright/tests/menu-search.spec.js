/**
 * @feature Recherche dans le menu
 *
 * Recherche dans la barre de menu : au fil de la frappe, les entrées du
 * menu et les cartes des tableaux de bord accessibles sont proposées.
 *
 * Usage:
 *   npx playwright test tests/menu-search.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

async function connecter(page, username) {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(username, 'password');
}

test.describe('Recherche dans le menu', () => {

    test.afterEach(async ({ page }) => {
        await page.goto('/index.php/auth/logout');
    });

    /**
     * Scénario: L'administrateur retrouve une carte d'un tableau de bord
     *   Étant donné un administrateur connecté
     *   Quand il tape le nom d'une carte de l'administration système
     *   Alors cette carte lui est proposée avec le tableau de bord où elle se trouve
     *   Et la choisir ouvre la page de la carte
     */
    test('admin finds a dashboard card and opens it', async ({ page }) => {
        await connecter(page, 'testadmin');
        const champ = page.locator('#menu-search input');
        await expect(champ).toBeVisible();

        await champ.fill('ressources sys');
        const proposition = page.locator('#menu-search .menu-search-results a',
            { hasText: 'Ressources système' });
        await expect(proposition).toBeVisible({ timeout: 15000 });
        await expect(proposition).toContainText('Administration système');

        await champ.press('ArrowDown');
        await champ.press('Enter');
        await expect(page).toHaveURL(/admin\/system_resources/);
    });

    /**
     * Scénario: Seul l'administrateur trouve le renouvellement des mots de passe
     *   Étant donné un administrateur connecté
     *   Quand il cherche le renouvellement des mots de passe
     *   Alors une seule entrée lui est proposée, qui ouvre cet écran
     *   Quand un simple membre fait la même recherche
     *   Alors aucune entrée ne lui est proposée
     */
    test('only the admin finds the password renewal page', async ({ page }) => {
        await connecter(page, 'testadmin');
        const champ = page.locator('#menu-search input');
        const resultats = page.locator('#menu-search .menu-search-results');
        await champ.fill('renouvellement des mots');
        await expect(resultats.locator('a')).toHaveCount(1, { timeout: 15000 });
        await resultats.locator('a').click();
        await expect(page).toHaveURL(/renouvellement_mots_de_passe/);

        await page.goto('/index.php/auth/logout');
        await connecter(page, 'testuser');
        await champ.fill('renouvellement des mots');
        await expect(resultats).toContainText('Aucune entrée ne correspond',
            { timeout: 15000 });
        await expect(resultats.locator('a')).toHaveCount(0);
    });

    /**
     * Scénario: L'utilisateur sait que des résultats ne sont pas affichés
     *   Étant donné un administrateur connecté
     *   Quand il tape une recherche qui correspond à de très nombreuses entrées
     *   Alors seule une partie des entrées lui est proposée
     *   Et un message lui indique combien d'autres correspondent et l'invite à préciser
     */
    test('admin is told that more results exist', async ({ page }) => {
        await connecter(page, 'testadmin');
        const champ = page.locator('#menu-search input');
        await champ.fill('e');
        const resultats = page.locator('#menu-search .menu-search-results');
        await expect(resultats).toContainText(/\d+ autres résultats/,
            { timeout: 15000 });
        await expect(resultats.locator('a')).toHaveCount(15);
    });

    /**
     * Scénario: Un membre retrouve une entrée du menu
     *   Étant donné un membre connecté
     *   Quand il tape une partie du nom d'une entrée de son menu
     *   Alors l'entrée lui est proposée
     *   Et la choisir ouvre la même page que le menu
     */
    test('member finds a menu entry and opens it', async ({ page }) => {
        await connecter(page, 'testuser');
        // Entrée qui s'ouvre dans la page courante
        const entree = page.locator(
            '#mynavbar .dropdown-menu a.dropdown-item[href]:not([target="_blank"])')
            .filter({ hasNotText: '»' })
            .filter({ hasText: /\S{4,}/ });
        const lien = entree.first();
        const titre = (await lien.textContent()).replace(/\s+/g, ' ').trim();
        const cible = await lien.evaluate(a => a.href);

        const champ = page.locator('#menu-search input');
        await champ.fill(titre);
        const proposition = page.locator('#menu-search .menu-search-results a')
            .filter({ hasText: titre }).first();
        await expect(proposition).toBeVisible();
        await proposition.click();
        await expect(page).toHaveURL(cible);
    });

    /**
     * Scénario: Un membre ne se voit pas proposer ce qui lui est interdit
     *   Étant donné un membre connecté qui n'administre pas le club
     *   Quand il tape le nom d'une carte de l'administration système
     *   Alors aucune entrée ne lui est proposée
     *   Et un message le lui indique
     */
    test('member is not offered admin cards', async ({ page }) => {
        await connecter(page, 'testuser');
        const champ = page.locator('#menu-search input');
        await champ.fill('ressources sys');
        const resultats = page.locator('#menu-search .menu-search-results');
        await expect(resultats).toContainText('Aucune entrée ne correspond',
            { timeout: 15000 });
        await expect(resultats.locator('a')).toHaveCount(0);
    });
});
