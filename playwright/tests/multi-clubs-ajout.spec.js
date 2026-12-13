// @ts-check
/**
 * Ajout d'un club à l'hébergement commun, par la ligne de commande de la
 * plateforme (lot 4 multi-clubs, étape 5) et par la console (étape 7) : le
 * club ajouté est servi à son adresse et son premier administrateur s'y
 * connecte.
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
const { spawnSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { GVV_ROOT, isHostedClub, includePhp } = require('./helpers/gvvPaths');
const { CONSOLE, reglages, operateurProvisoire, seConnecter } = require('./helpers/platformConsole');

const PHP = path.join(GVV_ROOT, 'bin/php8');
const CLUB = 'test-ajout';

/** Configuration du club de test, ou une raison de ne pas tester */
function clubDeTest() {
  if (!isHostedClub() || !reglages) return { raison: "pas d'hébergement commun avec une console configurée" };
  const fichier = path.join(GVV_ROOT, 'application/config/club_test.php');
  if (!fs.existsSync(fichier)) return { raison: 'pas de base de test : créer application/config/club_test.php' };
  const c = includePhp(fichier);
  const paths = includePhp(path.join(GVV_ROOT, 'application/config/paths.php'));
  return { ...c, dataRoot: paths.data_root };
}

const T = clubDeTest();

/** Lance une commande PHP sans GVV_TENANT, avec une entrée standard */
function php(args, entree = '') {
  const env = { ...process.env };
  delete env.GVV_TENANT;
  const r = spawnSync(PHP, args, { cwd: GVV_ROOT, encoding: 'utf8', input: entree, env });
  return { code: r.status, sortie: r.stdout + r.stderr };
}

/** Retire le club de test, quel que soit l'état où l'ajout l'a laissé */
function retirerClubDeTest() {
  const repertoire = path.join(T.dataRoot, 'clubs', CLUB);
  fs.rmSync(repertoire, { recursive: true, force: true });
  php([path.join(GVV_ROOT, 'bin/gvv_index_adresses.php')]);
  const vider = php(['-r', `
    define('BASEPATH', true);
    require 'application/libraries/Schema_initial.php';
    $b = (include 'application/config/club_test.php')['base'];
    $c = new mysqli($b['hostname'], $b['username'], $b['password'], $b['database']);
    Schema_initial::vider($c);`]);
  expect(vider.code, vider.sortie).toBe(0);
}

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
});

/** Le premier administrateur se connecte au club ajouté et y voit son nom ; un compte de test non */
async function verifierClubAjoute(page, nom, motDePasse) {
  const url = T.adresse.replace(/\/$/, '');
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
