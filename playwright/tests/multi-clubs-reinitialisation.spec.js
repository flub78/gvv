// @ts-check
/**
 * Réinitialisation de la base d'un club depuis la console (lot 4
 * multi-clubs, étape 6 bis ; EF48), sur un club créé pour le test.
 *
 * S'exécute sur une installation en hébergement commun qui dispose d'une base
 * de test vide et d'une adresse de test servie par le site des clubs
 * (application/config/club_test.php, modèle club_test.example.php). Ailleurs,
 * les tests sont ignorés.
 *
 * Le club est retiré à la fin, même en cas d'échec, et la base de test est
 * vidée. Le mot de passe de la console est provisoire, puis rétabli.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const crypto = require('crypto');
const { CONSOLE, operateurProvisoire, seConnecter } =
  require('./helpers/platformConsole');
const { CLUB_DE_TEST: T, ajouterClubDeTest, attendreClubDeTest, retirerClubDeTest } =
  require('./helpers/clubDeTest');

const CLUB = 'test-reinit';
const ANCIEN = {
  identifiant: 'admin.ancien',
  motDePasse: 'pw-' + crypto.randomBytes(8).toString('hex'),
};
const NOUVEAU = {
  identifiant: 'admin.neuf',
  motDePasse: 'pw-' + crypto.randomBytes(8).toString('hex'),
};
const URL_CLUB = T.raison ? '' : T.adresse.replace(/\/$/, '');

/** Connexion au club ; vrai si elle est acceptée */
async function connexionClub(page, { identifiant, motDePasse }) {
  await page.goto(URL_CLUB + '/index.php/auth/logout');
  await page.goto(URL_CLUB + '/index.php/auth/login');
  await page.fill('input[name="username"]', identifiant);
  await page.fill('input[name="password"]', motDePasse);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
  return !page.url().includes('auth/login');
}

/** Formulaire de réinitialisation de la fiche du club, rempli */
async function remplirReinitialisation(page, confirmation) {
  await page.goto(CONSOLE + '/index.php/plateforme/fiche/' + CLUB);
  const f = page.locator('#form_reinitialiser_club');
  await f.locator('[name=admin_identifiant]').fill(NOUVEAU.identifiant);
  await f.locator('[name=admin_email]')
    .fill(NOUVEAU.identifiant + '@example.org');
  await f.locator('[name=admin_mot_de_passe]').fill(NOUVEAU.motDePasse);
  await f.locator('[name=admin_confirmation]').fill(NOUVEAU.motDePasse);
  await f.locator('[name=confirmation]').fill(confirmation);
  await f.locator('button[type=submit]').click();
}

test.describe('Réinitialisation de la base d\'un club', () => {
  test.skip(!!T.raison, T.raison || '');
  test.describe.configure({ mode: 'serial' });

  test.beforeAll(async () => {
    const r = ajouterClubDeTest(CLUB, {
      sigle: 'CRI', nom: 'Club des réinitialisations', ...ANCIEN,
    });
    expect(r.code, r.sortie).toBe(0);
    await attendreClubDeTest();
  });

  test.afterAll(() => retirerClubDeTest(CLUB));

  /**
   * Scénario: L'opérateur remet à neuf la base d'un club
   *   Étant donné un club en service avec son administrateur
   *   Quand l'opérateur demande la réinitialisation de sa base sans
   *         ressaisir correctement l'identifiant du club
   *   Alors elle est refusée et l'administrateur du club se connecte toujours
   *   Quand l'opérateur la demande avec le bon identifiant et un nouvel
   *         administrateur
   *   Alors le succès est annoncé sur la fiche du club
   *   Et le nouvel administrateur se connecte au club
   *   Mais l'ancien administrateur n'y est plus reconnu
   */
  test('operator resets a club database from the console',
    async ({ page, request }) => {
      test.setTimeout(180000);
      const { motDePasse: operateur, retablir } =
        await operateurProvisoire(request);
      try {
        await seConnecter(page, operateur);
        await expect(page.locator('#accueil_console')).toBeVisible();

        await remplirReinitialisation(page, 'pas-le-bon');
        await expect(page.locator('#message_console'))
          .toHaveClass(/alert-danger/);
        await expect(page.locator('#reinit_admin_identifiant'))
          .toHaveValue(NOUVEAU.identifiant);
        expect(await connexionClub(page, ANCIEN)).toBe(true);

        await remplirReinitialisation(page, CLUB);
        await expect(page.locator('#message_console'))
          .toHaveClass(/alert-success/);
        await expect(page.locator('#fiche_club')).toBeVisible();

        expect(await connexionClub(page, NOUVEAU)).toBe(true);
        expect(await connexionClub(page, ANCIEN)).toBe(false);
      } finally {
        retablir();
      }
    });
});
