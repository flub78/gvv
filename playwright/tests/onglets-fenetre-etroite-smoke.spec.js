/**
 * @feature Socle technique
 * Barres d'onglets quand la fenêtre est trop étroite pour une seule rangée.
 */
const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

/**
 * Scénario: Tous les onglets restent visibles dans une fenêtre étroite
 *   Étant donné un administrateur sur la page de configuration, qui a
 *     beaucoup d'onglets
 *   Quand sa fenêtre est large, puis de plus en plus étroite
 *   Alors chaque onglet est entièrement visible, sans défilement
 *   Et aucun onglet n'en recouvre un autre
 *   Et le dernier onglet s'ouvre d'un clic
 */
test('all tabs stay visible in a narrow window', async ({ page }) => {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login('testadmin', 'password', '1');
  await page.goto('/parametres');
  const onglets = page.locator('#parametres-tabs .nav-link');
  const nombre = await onglets.count();
  expect(nombre).toBeGreaterThan(3);

  for (const largeur of [1600, 900, 600, 400]) {
    await page.setViewportSize({ width: largeur, height: 900 });
    const cadres = [];
    for (let i = 0; i < nombre; i++) {
      await expect(onglets.nth(i)).toBeInViewport({ ratio: 1 });
      cadres.push(await onglets.nth(i).boundingBox());
    }
    for (let i = 1; i < nombre; i++) {
      const [a, b] = [cadres[i - 1], cadres[i]];
      expect(b.x >= a.x + a.width - 1 || b.y >= a.y + a.height - 1,
        `onglets ${i} et ${i + 1}, fenêtre de ${largeur}`).toBe(true);
    }
  }

  const dernier = await onglets.last().getAttribute('data-tab');
  await onglets.last().click();
  await expect(page.locator('#parametres-tabs .nav-link.active'))
    .toHaveAttribute('data-tab', dernier);
});
