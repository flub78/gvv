// @ts-check
/**
 * Gestion des clubs depuis la console de la plateforme (lot 4 multi-clubs,
 * étape 7 ; EF17) : liste des clubs et leur statut, fiche d'un club,
 * désactivation et réactivation, changement d'adresses, refus de l'ajout
 * d'un club mal saisi, informations sur la plateforme, journal.
 *
 * S'exécute sur une installation en hébergement commun dont la console est
 * configurée et dont l'index des adresses déclare au moins deux clubs : celui
 * de l'adresse testée (BASE_URL) et un second, sur lequel portent les
 * actions. Ailleurs, les tests sont ignorés.
 *
 * Le mot de passe de l'opérateur est provisoire ; les déclarations des deux
 * clubs, l'index des adresses et les réglages de la plateforme sont rétablis
 * à l'identique à la fin.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { GVV_ROOT, isHostedClub, platformIndex, hostedClubPath, includePhp } = require('./helpers/gvvPaths');
const { CONSOLE, reglages, commandePlateforme, operateurProvisoire, remplacerFichier, seConnecter } = require('./helpers/platformConsole');

/** Le club de BASE_URL et le second club, ou une raison de ne pas tester */
function plateforme() {
  if (!isHostedClub() || !reglages) return { raison: "pas d'hébergement commun avec une console configurée" };
  const index = platformIndex();
  const premier = index[new URL(process.env.BASE_URL || 'http://gvv.net').host.toLowerCase()];
  const second = Object.values(index).find((c) => c !== premier);
  if (!premier || !second) return { raison: 'il faut deux clubs déclarés, dont celui de BASE_URL' };
  const club = (nom) => {
    const declaration = hostedClubPath(nom, 'club_plateforme.php');
    const d = includePhp(declaration);
    return { nom, declaration, url: d.adresse_principale.replace(/\/$/, ''), host: new URL(d.adresse_principale).host };
  };
  const a = club(premier);
  // <data_root>/clubs/<club>/club_plateforme.php → <data_root>
  const dataRoot = path.dirname(path.dirname(path.dirname(a.declaration)));
  return { a, b: club(second), dataRoot, index: path.join(dataRoot, 'plateforme/adresses.php') };
}

const P = plateforme();

let MOT_DE_PASSE = '';
let retablirReglages = () => {};
/** @type {Map<string, Buffer>} */
const avant = new Map();

/** Contenu des déclarations des deux clubs et de l'index */
const etatRegistre = () => [P.a.declaration, P.b.declaration, P.index].map((f) => fs.readFileSync(f, 'utf8'));

test.describe('Gestion des clubs depuis la console', () => {
  test.describe.configure({ mode: 'serial' });
  test.skip(!!P.raison, P.raison || '');

  test.beforeAll(async ({ request }) => {
    for (const f of [P.a.declaration, P.b.declaration, P.index]) avant.set(f, fs.readFileSync(f));
    ({ motDePasse: MOT_DE_PASSE, retablir: retablirReglages } = await operateurProvisoire(request));
  });

  test.afterAll(() => {
    for (const [f, contenu] of avant) remplacerFichier(f, contenu);
    retablirReglages();
  });

  test.beforeEach(async ({ page }) => {
    await seConnecter(page, MOT_DE_PASSE);
    await expect(page.locator('#accueil_console')).toBeVisible();
  });

  /**
   * Scénario: L'opérateur désactive un club depuis la console, puis le réactive
   *   Étant donné deux clubs hébergés sur la même installation
   *   Quand l'opérateur ouvre la fiche du second club et le désactive
   *   Alors la console annonce que le club est désactivé
   *   Et l'adresse du club affiche une page d'indisponibilité
   *   Et la liste des clubs le montre désactivé, à côté du premier club toujours actif
   *   Quand l'opérateur le réactive
   *   Alors la console l'annonce et son adresse sert de nouveau le club
   */
  test('the operator deactivates then reactivates a club', async ({ page, request }) => {
    await page.click(`#clubs tr[data-club="${P.b.nom}"] a[href*="fiche"]`);
    await expect(page.locator('#fiche_club')).toHaveAttribute('data-club', P.b.nom);
    await expect(page.locator('#statut_club')).toContainText(/actif|active|actief/);

    await page.click('#form_statut button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
    await expect(page.locator('#message_console')).toContainText(P.b.nom);
    await expect(page.locator('#statut_club')).toContainText(/désactivé|deactivated|gedeactiveerd/);
    await expect.poll(async () => (await request.get(P.b.url + '/', { maxRedirects: 0 })).status(),
      { timeout: 10000 }).toBe(503);

    await page.goto(CONSOLE + '/');
    await expect(page.locator(`#clubs tr[data-club="${P.b.nom}"]`)).toHaveAttribute('data-statut', 'desactive');
    await expect(page.locator(`#clubs tr[data-club="${P.a.nom}"]`)).toHaveAttribute('data-statut', 'actif');

    await page.click(`#clubs tr[data-club="${P.b.nom}"] a[href*="fiche"]`);
    await page.click('#form_statut button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
    await expect(page.locator('#statut_club')).toContainText(/actif|active|actief/);
    await expect.poll(async () => (await request.get(P.b.url + '/index.php/auth/login', { maxRedirects: 0 })).status(),
      { timeout: 10000 }).toBe(200);
  });

  /**
   * Scénario: L'opérateur change les adresses d'un club, mais ne peut pas lui donner celle d'un autre
   *   Étant donné deux clubs hébergés sur la même installation
   *   Quand l'opérateur ajoute une adresse secondaire au second club depuis sa fiche
   *   Alors la console annonce que les adresses sont enregistrées
   *   Et la fiche et la commande du serveur montrent la nouvelle adresse
   *   Quand il essaie de lui donner l'adresse du premier club
   *   Alors la console refuse en nommant l'adresse en conflit
   *   Et rien n'a changé dans les déclarations des clubs
   *   Et le formulaire garde l'adresse saisie pour qu'il la corrige
   */
  test('the operator changes the addresses of a club, but not to another club address', async ({ page }) => {
    const secondaire = 'alias-console-test.' + P.b.host.split(':')[0];
    await page.goto(CONSOLE + '/index.php/plateforme/fiche/' + P.b.nom);
    await page.fill('#adresses_secondaires', secondaire);
    await page.click('#form_adresses button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
    await expect(page.locator('#fiche_club').locator('xpath=following::dl[1]')).toContainText(secondaire);
    expect(commandePlateforme(['club', P.b.nom]).sortie).toContain(secondaire);

    const avantRefus = etatRegistre();
    await page.fill('#adresses_secondaires', P.a.host);
    await page.click('#form_adresses button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-danger/);
    await expect(page.locator('#message_console')).toContainText(P.a.host);
    expect(etatRegistre()).toEqual(avantRefus);
    await expect(page.locator('#adresses_secondaires')).toHaveValue(P.a.host);

    await page.fill('#adresses_secondaires', '');
    await page.click('#form_adresses button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
  });

  /**
   * Scénario: Un ajout de club mal saisi est refusé avec toutes ses raisons, sans rien créer
   *   Étant donné l'opérateur sur le formulaire d'ajout d'un club
   *   Quand il saisit un identifiant invalide, l'adresse d'un club existant et deux mots de passe différents pour l'administrateur
   *   Alors l'ajout est refusé et chaque raison est affichée
   *   Et les valeurs saisies sont conservées, sauf les mots de passe
   *   Et aucun club n'a été déclaré ni aucun répertoire créé
   */
  test('a badly filled club addition is refused with every reason, creating nothing', async ({ page }) => {
    const clubsAvant = fs.readdirSync(path.join(P.dataRoot, 'clubs')).sort();
    const avantRefus = etatRegistre();
    await page.click('#bouton_ajout');
    await page.fill('#club', 'Club Invalide!');
    await page.fill('#adresse_principale', P.a.url + '/');
    await page.fill('#sigle', 'CI');
    await page.fill('#nom', 'Club invalide');
    await page.fill('#base_nom', 'base_inexistante');
    await page.fill('#base_utilisateur', 'utilisateur_inexistant');
    await page.fill('#base_mot_de_passe', 'secret-base');
    await page.fill('#admin_identifiant', 'premier.admin');
    await page.fill('#admin_email', 'premier.admin@example.org');
    await page.fill('#admin_mot_de_passe', 'mot-de-passe-1');
    await page.fill('#admin_confirmation', 'mot-de-passe-2');
    await page.click('#form_ajout button[type=submit]');

    await expect(page.locator('#message_console')).toHaveClass(/alert-danger/);
    await expect(page.locator('#message_console li')).toHaveCount(2);
    await expect(page.locator('#message_console')).toContainText(/identifiant de club invalide/);
    await expect(page.locator('#club')).toHaveValue('Club Invalide!');
    await expect(page.locator('#nom')).toHaveValue('Club invalide');
    await expect(page.locator('#base_mot_de_passe')).toHaveValue('');
    await expect(page.locator('#admin_mot_de_passe')).toHaveValue('');

    await page.fill('#club', 'club-refuse');
    for (const champ of ['#base_mot_de_passe', '#admin_mot_de_passe', '#admin_confirmation']) {
      await page.fill(champ, 'mot-de-passe-1');
    }
    await page.click('#form_ajout button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-danger/);
    await expect(page.locator('#message_console')).toContainText(P.a.host);

    expect(fs.readdirSync(path.join(P.dataRoot, 'clubs')).sort()).toEqual(clubsAvant);
    expect(etatRegistre()).toEqual(avantRefus);
  });

  /**
   * Scénario: L'opérateur consulte l'état de la plateforme et régénère l'index des adresses
   *   Étant donné des clubs déclarés sur l'installation commune
   *   Quand l'opérateur ouvre les informations de la console
   *   Alors il voit la version du code effectivement installée, la racine des données, le nombre de clubs et l'état de l'index des adresses
   *   Quand il régénère l'index des adresses
   *   Alors la console annonce le nombre d'adresses de l'index
   *   Et les clubs restent servis à leurs adresses
   */
  test('the operator reads the platform information and regenerates the address index', async ({ page, request }) => {
    await page.click('#menu_console a[href*="informations"]');
    const commit = execFileSync('git', ['-C', GVV_ROOT, 'rev-parse', '--short', 'HEAD']).toString().trim();
    await expect(page.locator('#info_code tr[data-info="version"]')).toContainText(commit);
    await expect(page.locator('#info_donnees tr[data-info="racine"]')).toContainText(P.dataRoot);
    await expect(page.locator('#info_plateforme tr[data-info="clubs"]')).toContainText(/\d+/);
    await expect(page.locator('#info_plateforme tr[data-info="index"]')).not.toHaveClass(/table-warning/);

    await page.click('#form_index button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
    await expect(page.locator('#message_console')).toContainText(/\d+/);
    expect((await request.get(P.a.url + '/index.php/auth/login')).status()).toBe(200);
  });

  /**
   * Scénario: Le journal de la console montre les actions de l'opérateur
   *   Étant donné l'opérateur qui vient de désactiver puis de réactiver un club depuis la console
   *   Quand il ouvre le journal de la console
   *   Alors il y voit ces actions, avec le club concerné, la plus récente en premier
   *   Et elles sont datées à l'heure locale
   */
  test('the console log shows the operator actions', async ({ page }) => {
    await page.click('#menu_console a[href*="journal"]');
    const lignes = page.locator('#journal tbody tr');
    await expect(lignes.filter({ hasText: 'club_desactiver' }).filter({ hasText: P.b.nom }).first()).toBeVisible();
    const actions = await lignes.locator('td:nth-child(3)').allTextContents();
    expect(actions.indexOf('club_activer')).toBeLessThan(actions.indexOf('club_desactiver'));

    // La connexion qui ouvre ce test est la plus récente : à l'heure locale, à une minute près
    const [jour, heure] = (await lignes.first().locator('td').first().textContent() || '').split(' ');
    const [j, m, a] = jour.split('/').map(Number);
    const [h, min, sec] = heure.split(':').map(Number);
    expect(Math.abs(new Date(a, m - 1, j, h, min, sec).getTime() - Date.now())).toBeLessThan(60000);
  });
});
