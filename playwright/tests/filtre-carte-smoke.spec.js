/**
 * Carte de filtre commune aux listes : repliable, avec le nombre de critères
 * actifs dans son titre.
 */
const { test, expect } = require('@playwright/test');

async function login(page) {
    await page.goto('/index.php/auth/login');
    await page.fill('input[name="username"]', 'testadmin');
    await page.fill('input[name="password"]', 'password');
    await Promise.all([
        page.waitForEvent('load'),
        page.click('button[type="submit"], input[type="submit"]')
    ]);
}

/**
 * @feature Formation
 * Scénario: Filtrer les séances puis réinitialiser le filtre
 *   Étant donné un instructeur sur la liste des séances, au filtre replié
 *   Quand il déplie le filtre et ne demande que les séances libres
 *   Alors le titre du filtre annonce un critère actif
 *   Et il peut replier le filtre en gardant cette indication visible
 *   Quand il revient plus tard sur la liste
 *   Alors son choix est conservé
 *   Quand il réinitialise le filtre
 *   Alors le filtre est replié et n'annonce plus de critère
 */
test('la carte de filtre se déplie, filtre et se réinitialise', async ({ page }) => {
    await login(page);
    await page.goto('/index.php/formation_seances');

    const titre = page.locator('#filtre_titre');
    const type = page.locator('#filter_type');
    await expect(type).toBeHidden();
    await expect(titre).not.toContainText('critère');

    await titre.click();
    await type.selectOption('libre');
    await page.getByRole('button', { name: 'Filtrer', exact: true }).click();
    await expect(titre).toContainText('1 critère actif');
    await expect(type).toBeVisible();

    await titre.click();
    await expect(type).toBeHidden();
    await expect(titre).toContainText('1 critère actif');

    await page.goto('/index.php/welcome');
    await page.goto('/index.php/formation_seances');
    await expect(type).toHaveValue('libre');

    await page.getByRole('button', { name: 'Réinitialiser' }).click();
    await expect(titre).not.toContainText('critère');
    await expect(type).toBeHidden();
    await expect(type).toHaveValue('');
});

/**
 * @feature Cotisations et licences
 * Scénario: Filtrer les cotisations garde l'onglet ouvert
 *   Étant donné un administrateur sur la vue globale des cotisations
 *   Quand il filtre les membres
 *   Alors la vue globale est toujours affichée
 *   Quand il passe à la vue par année et réinitialise le filtre
 *   Alors la vue par année est toujours affichée
 */
test('filtrer les cotisations garde l\'onglet ouvert', async ({ page }) => {
    await login(page);
    await page.goto('/index.php/licences/per_year');
    const titre = page.locator('#filtre_titre');

    await page.click('#tab-global');
    await expect(page.locator('#pane-global')).toBeVisible();
    await page.selectOption('#membres', '');
    await page.getByRole('button', { name: 'Filtrer', exact: true }).click();
    await expect(titre).not.toContainText('critère');
    await expect(page.locator('#pane-global')).toBeVisible();
    await expect(page.locator('#pane-detail')).toBeHidden();

    await page.click('#tab-detail');
    await expect(page.locator('#pane-detail')).toBeVisible();
    await titre.click();
    await page.selectOption('#membres', 'inactive');
    await page.getByRole('button', { name: 'Filtrer', exact: true }).click();
    await expect(titre).toContainText('1 critère actif');
    await page.getByRole('button', { name: 'Réinitialiser' }).click();
    await expect(titre).not.toContainText('critère');
    await expect(page.locator('#pane-detail')).toBeVisible();
    await expect(page.locator('#pane-global')).toBeHidden();
});
