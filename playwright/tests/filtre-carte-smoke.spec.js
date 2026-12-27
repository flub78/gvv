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
