/**
 * Carte de filtre commune aux listes : repliable, avec le nombre de critères
 * actifs dans son titre.
 *
 * @feature Socle technique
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

/**
 * @feature Saisie des vols
 * Scénario: Montrer les vols de toutes les années
 *   Étant donné un utilisateur sur les vols de l'année en cours
 *   Quand il demande toutes les dates dans le filtre
 *   Alors le filtre couvre toutes les années
 *   Quand il réinitialise le filtre
 *   Alors la liste revient à l'année en cours
 */
for (const liste of ['vols_avion', 'vols_planeur']) {
    /**
     * Scénario: Les listes de vols peuvent couvrir toutes les dates
     *   Étant donné un utilisateur sur une liste de vols filtrable
     *   Quand il demande toutes les dates
     *   Alors le filtre couvre toute la période possible et signale ses critères actifs
     *   Et la réinitialisation retire tous les critères
     */
    test(`toutes les dates : ${liste}`, async ({ page }) => {
        await login(page);
        await page.goto(`/index.php/${liste}/page`);
        const debut = page.locator('#filter_date');
        await page.click('#filtre_titre');
        await page.getByRole('button', { name: 'Toutes les dates' }).click();
        await expect(page.locator('#filtre_titre'))
            .toContainText('2 critères actifs');
        await expect(debut).toHaveValue('2000-01-01');
        await expect(page.locator('#date_end')).toHaveValue('2099-12-31');

        await page.getByRole('button', { name: 'Réinitialiser' }).click();
        await expect(page.locator('#filtre_titre')).not.toContainText('critère');
        await expect(debut).toHaveValue('');
    });
}
