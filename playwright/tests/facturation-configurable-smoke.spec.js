/**
 * @feature Facturation et tarifs
 *
 * Choix de la facturation configurable. Le réglage vaut pour tout le club :
 * le test ne l'enregistre pas, d'autres tests saisissent des vols en
 * parallèle. Le comportement après le choix est vérifié par
 * FacturationConfigurableTest (PHPUnit).
 */
const { test, expect } = require('@playwright/test');

/**
 * Scénario: L'administrateur trouve la facturation configurable
 *   Étant donné un administrateur du club
 *   Quand il ouvre les paramètres des finances
 *   Alors il peut choisir la facturation configurable
 *   Et il peut aussi choisir la facturation propre à un club
 */
test('billing module offers configurable and club modules', async ({ page }) => {
  await page.goto('/auth/login');
  await page.fill('input[name="username"]', 'testadmin');
  await page.fill('input[name="password"]', 'password');
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');

  await page.goto('/parametres/index/finances');
  const choix = page.locator('select:has(option[value="accabs"])');
  await expect(choix).toHaveCount(1);
  for (const module of ['configurable', 'cpta', 'accabs']) {
    await choix.selectOption(module);
    await expect(choix).toHaveValue(module);
  }
});
