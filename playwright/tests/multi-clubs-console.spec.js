// @ts-check
/**
 * Contexte plateforme : la console de l'opérateur a sa propre adresse, servie
 * par le même site que les clubs (lot 4 multi-clubs, étape 1).
 *
 * S'exécute sur une installation en hébergement commun dont la plateforme est
 * configurée (plateforme/plateforme.php) ; ailleurs, les tests sont ignorés.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const { isHostedClub, platformSettings } = require('./helpers/gvvPaths');

const reglages = isHostedClub() ? platformSettings() : null;
const CONSOLE = reglages ? reglages.adresse_console.replace(/\/$/, '') : '';
const CLUB = (process.env.BASE_URL || 'http://gvv.net').replace(/\/$/, '');

test.describe('Console de la plateforme', () => {
  test.skip(!reglages, "pas d'hébergement commun avec une console configurée");

  /**
   * Scénario: L'opérateur ouvre la console à son adresse
   *   Étant donné une installation commune à plusieurs clubs dont la console a une adresse
   *   Quand l'opérateur ouvre cette adresse
   *   Alors il voit la console de la plateforme
   *   Et la page ne montre aucun menu ni aucune donnée d'un club
   */
  test('the console address shows the platform console', async ({ page }) => {
    const reponse = await page.goto(CONSOLE + '/');
    expect(reponse?.status()).toBe(200);
    await expect(page).toHaveTitle(/plateforme/i);
    await expect(page.locator('.navbar-brand')).toContainText(/plateforme/i);
    await expect(page.locator('#menu, .dropdown-menu, form[action*="auth/login"]')).toHaveCount(0);
  });

  /**
   * Scénario: Les pages des clubs n'existent pas à l'adresse de la console
   *   Étant donné la console de la plateforme
   *   Quand une page de club, comme la connexion ou le tableau de bord, y est demandée
   *   Alors la page est introuvable
   */
  test('club pages are not found on the console address', async ({ request }) => {
    for (const chemin of ['/index.php/auth/login', '/index.php/welcome', '/index.php/membre/page']) {
      const r = await request.get(CONSOLE + chemin, { maxRedirects: 0 });
      expect(r.status(), chemin).toBe(404);
    }
  });

  /**
   * Scénario: La console n'existe pas à l'adresse d'un club
   *   Étant donné un club hébergé sur la même installation que la console
   *   Quand la page de la console est demandée à l'adresse du club
   *   Alors la page est introuvable
   */
  test('the console is not found on a club address', async ({ request }) => {
    const r = await request.get(CLUB + '/index.php/plateforme', { maxRedirects: 0 });
    expect(r.status()).toBe(404);
  });
});
