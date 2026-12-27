// @ts-check
/**
 * Ajout d'un club à l'hébergement commun, par la ligne de commande de la
 * plateforme (lot 4 multi-clubs, étape 5) et par la console (étape 7) : le
 * club ajouté est servi à son adresse et son premier administrateur s'y
 * connecte. Retrait complet d'un club ajouté (étape 6).
 *
 * S'exécute sur une installation en hébergement commun qui dispose d'une base
 * de test vide et d'une adresse de test servie par le site des clubs
 * (application/config/club_test.php, modèle club_test.example.php). Ailleurs,
 * le test est ignoré.
 *
 * Le club ajouté est retiré après chaque test, même en cas d'échec :
 * déclaration, index des adresses, répertoire du club, et base de test vidée.
 * Le mot de passe de la console est provisoire, puis rétabli.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { CONSOLE, operateurProvisoire, seConnecter } = require('./helpers/platformConsole');
const { CLUB_DE_TEST: T, php, attendreClubDeTest, retirerClubDeTest: retirer } =
  require('./helpers/clubDeTest');

const CLUB = 'test-ajout';
const retirerClubDeTest = () => retirer(CLUB);

test.describe('Ajout d\'un club', () => {
  test.skip(!!T.raison, T.raison || '');

  test.afterEach(() => retirerClubDeTest());

  /**
   * Scénario: Un club ajouté par l'opérateur accueille son premier administrateur
   *   Étant donné une base vide créée par l'opérateur pour un nouveau club
   *   Quand l'opérateur ajoute le club depuis le serveur, avec son adresse, son identité et son premier administrateur
   *   Alors la commande annonce que le club est ajouté, à son adresse
   *   Et le premier administrateur se connecte à l'adresse du club
   *   Et il y voit le nom de son club
   *   Mais un compte de test du schéma initial ne s'y connecte pas
   */
  test('an added club welcomes its first administrator', async ({ page }) => {
    const motDePasse = 'pw-' + crypto.randomBytes(8).toString('hex');
    const nom = 'Club ajouté par Playwright';
    const saisie = [T.adresse, '', 'CAP', nom, T.base.hostname, T.base.database, T.base.username, T.base.password,
      'premier.admin', 'premier.admin@example.org', motDePasse].join('\n') + '\n';

    const r = php(['index.php', 'plateforme', 'club', CLUB, 'ajouter'], saisie);
    expect(r.code, r.sortie).toBe(0);
    expect(r.sortie).toContain(T.adresse);

    await verifierClubAjoute(page, nom, motDePasse);
  });

  /**
   * Scénario: L'opérateur ajoute un club depuis la console
   *   Étant donné une base vide créée par l'opérateur pour un nouveau club
   *   Quand l'opérateur remplit le formulaire d'ajout de la console avec l'adresse, l'identité, l'accès à la base et le premier administrateur
   *   Alors la console annonce que le club est ajouté, à son adresse
   *   Et le club figure, actif, dans la liste des clubs
   *   Et son premier administrateur s'y connecte et voit le nom de son club
   */
  test('the operator adds a club from the console', async ({ page, request }) => {
    const motDePasse = 'pw-' + crypto.randomBytes(8).toString('hex');
    const nom = 'Club ajouté depuis la console';
    const { motDePasse: operateur, retablir } = await operateurProvisoire(request);
    try {
      await seConnecter(page, operateur);
      await page.goto(CONSOLE + '/index.php/plateforme/ajout');
      const saisie = {
        '#club': CLUB, '#adresse_principale': T.adresse, '#sigle': 'CAC', '#nom': nom,
        '#base_serveur': T.base.hostname, '#base_nom': T.base.database, '#base_utilisateur': T.base.username,
        '#admin_identifiant': 'premier.admin', '#admin_email': 'premier.admin@example.org',
      };
      for (const [champ, valeur] of Object.entries(saisie)) await page.fill(champ, valeur);
      // Secrets saisis à part : lus dans club_test.php (non suivi) ou tirés au hasard
      await page.fill('#base_mot_de_passe', T.base.password);
      for (const champ of ['#admin_mot_de_passe', '#admin_confirmation']) await page.fill(champ, motDePasse);
      await page.click('#form_ajout button[type=submit]');

      await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
      await expect(page.locator('#message_console')).toContainText(T.adresse);
      await expect(page.locator(`#clubs tr[data-club="${CLUB}"]`)).toHaveAttribute('data-statut', 'actif');
      await verifierClubAjoute(page, nom, motDePasse);
    } finally {
      retablir();
    }
  });

  /**
   * Scénario: L'opérateur retire un club depuis la console, jusqu'à sa suppression
   *   Étant donné un club ajouté par l'opérateur, en service à son adresse
   *   Quand l'opérateur prépare son retrait depuis la console
   *   Alors le club est désactivé et son archive de remise est produite
   *   Quand il confirme la suppression en saisissant l'identifiant du club
   *   Alors la console annonce le club supprimé et nomme la base et l'utilisateur à supprimer sur le serveur
   *   Et le club ne figure plus dans la liste
   *   Et son adresse ne mène plus à aucun club
   *   Et son archive de remise reste disponible
   */
  test('the operator removes a club from the console, down to its deletion', async ({ page, request }) => {
    test.setTimeout(180000);
    const motDePasse = 'pw-' + crypto.randomBytes(8).toString('hex');
    const saisie = [T.adresse, '', 'CAR', 'Club à retirer', T.base.hostname, T.base.database, T.base.username,
      T.base.password, 'premier.admin', 'premier.admin@example.org', motDePasse].join('\n') + '\n';
    const ajout = php(['index.php', 'plateforme', 'club', CLUB, 'ajouter'], saisie);
    expect(ajout.code, ajout.sortie).toBe(0);
    const remises = path.join(T.dataRoot, 'plateforme/remises');
    const avant = new Set(fs.existsSync(remises) ? fs.readdirSync(remises) : []);

    const { motDePasse: operateur, retablir } = await operateurProvisoire(request);
    try {
      await seConnecter(page, operateur);
      await page.goto(CONSOLE + '/index.php/plateforme/fiche/' + CLUB);
      await page.click('#form_preparer_retrait button[type=submit]');
      await expect(page.locator('#message_console')).toHaveClass(/alert-success/, { timeout: 150000 });
      const archive = await page.locator('#retrait_club tr[data-archive]').first().getAttribute('data-archive') || '';

      await page.fill('#confirmation', CLUB);
      await page.click('#form_supprimer_club button[type=submit]');
      await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
      await expect(page.locator('#message_console')).toContainText(T.base.database);
      await expect(page.locator('#message_console')).toContainText(T.base.username);
      await expect(page.locator(`#clubs tr[data-club="${CLUB}"]`)).toHaveCount(0);
      await expect(page.locator(`tr[data-archive="${archive}"]`)).toHaveCount(1);
      expect(fs.existsSync(path.join(T.dataRoot, 'clubs', CLUB))).toBe(false);
      await expect.poll(async () => (await request.get(T.adresse, { maxRedirects: 0 })).status(),
        { timeout: 10000 }).not.toBe(200);
    } finally {
      retablir();
      for (const n of fs.existsSync(remises) ? fs.readdirSync(remises) : []) {
        if (!avant.has(n)) fs.unlinkSync(path.join(remises, n));
      }
    }
  });
});

/** Le premier administrateur se connecte au club ajouté et y voit son nom ; un compte de test non */
async function verifierClubAjoute(page, nom, motDePasse) {
  const url = T.adresse.replace(/\/$/, '');
  await attendreClubDeTest();
  await page.goto(url + '/index.php/auth/login');
  await page.fill('input[name="username"]', 'testadmin');
  await page.fill('input[name="password"]', 'password');
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
  expect(page.url()).toContain('auth/login');

  await page.goto(url + '/index.php/auth/login');
  await page.fill('input[name="username"]', 'premier.admin');
  await page.fill('input[name="password"]', motDePasse);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
  expect(page.url()).not.toContain('auth/login');
  await expect(page.locator('body')).toContainText(nom);
}
