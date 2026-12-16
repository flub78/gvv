// @ts-check
/**
 * Gestion des clubs depuis la console de la plateforme (lot 4 multi-clubs,
 * étapes 6 et 7 ; EF17, EF20) : liste des clubs et leur statut, fiche d'un
 * club, désactivation et réactivation, changement d'adresses, refus de
 * l'ajout d'un club mal saisi, informations sur la plateforme, journal,
 * préparation du retrait et archive de remise, refus de la suppression.
 *
 * S'exécute sur une installation en hébergement commun dont la console est
 * configurée et dont l'index des adresses déclare au moins deux clubs : celui
 * de l'adresse testée (BASE_URL) et un second, sur lequel portent les
 * actions. Ailleurs, les tests sont ignorés.
 *
 * Le mot de passe de l'opérateur est provisoire ; les déclarations des deux
 * clubs, l'index des adresses et les réglages de la plateforme sont rétablis
 * à l'identique à la fin, et les archives de remise produites par les tests
 * sont supprimées.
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

/** Archives de remise présentes */
const remises = () => {
  const dir = path.join(P.dataRoot, 'plateforme/remises');
  return fs.existsSync(dir) ? fs.readdirSync(dir) : [];
};
/** @type {Set<string>} */
let remisesAvant = new Set();
let repertoireRemisesAvant = true;

/** Contenu des déclarations des deux clubs et de l'index */
const etatRegistre = () => [P.a.declaration, P.b.declaration, P.index].map((f) => fs.readFileSync(f, 'utf8'));

test.describe('Gestion des clubs depuis la console', () => {
  test.describe.configure({ mode: 'serial' });
  test.skip(!!P.raison, P.raison || '');

  test.beforeAll(async ({ request }) => {
    for (const f of [P.a.declaration, P.b.declaration, P.index]) avant.set(f, fs.readFileSync(f));
    remisesAvant = new Set(remises());
    repertoireRemisesAvant = fs.existsSync(path.join(P.dataRoot, 'plateforme/remises'));
    ({ motDePasse: MOT_DE_PASSE, retablir: retablirReglages } = await operateurProvisoire(request));
  });

  // Chaque étape est tentée même si une autre échoue, le mot de passe de la
  // console d'abord ; les erreurs sont signalées à la fin.
  test.afterAll(() => {
    const erreurs = [];
    const essayer = (etape) => { try { etape(); } catch (e) { erreurs.push(e.message); } };
    essayer(() => retablirReglages());
    for (const n of remises()) {
      if (!remisesAvant.has(n)) essayer(() => fs.unlinkSync(path.join(P.dataRoot, 'plateforme/remises', n)));
    }
    if (!repertoireRemisesAvant && fs.existsSync(path.join(P.dataRoot, 'plateforme/remises'))) {
      essayer(() => fs.rmdirSync(path.join(P.dataRoot, 'plateforme/remises')));
    }
    for (const [f, contenu] of avant) essayer(() => remplacerFichier(f, contenu));
    if (erreurs.length) throw new Error(erreurs.join('\n'));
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
   *   Et elle donne le niveau de la base de chacun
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
    for (const c of [P.a, P.b]) {
      await expect(page.locator(`#clubs tr[data-club="${c.nom}"] td.niveau_base`)).toHaveText(/^\s*\d+\s*$/);
    }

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
   *   Et il voit s'il reste des réglages propres à un club dans les fichiers communs à tous les clubs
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
    await expect(page.locator('#info_plateforme tr[data-info="config_commune"]')).toBeVisible();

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

  /**
   * Scénario: L'opérateur prépare le retrait d'un club et récupère son archive de remise
   *   Étant donné un club hébergé en service
   *   Quand l'opérateur prépare son retrait depuis sa fiche
   *   Alors la console annonce que le club est désactivé et que son archive de remise est produite
   *   Et l'adresse du club affiche une page d'indisponibilité
   *   Et l'archive apparaît sur la fiche du club et sur l'accueil de la console
   *   Et l'opérateur la télécharge
   *   Mais tant qu'il n'a pas confirmé l'avoir remise au club, elle n'est pas supprimée
   *   Quand il confirme l'avoir remise et la supprime
   *   Alors elle disparaît de la console
   */
  test('the operator prepares the removal of a club and gets its handover archive', async ({ page, request }) => {
    test.setTimeout(180000);
    await page.goto(CONSOLE + '/index.php/plateforme/fiche/' + P.b.nom);
    await page.click('#form_preparer_retrait button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/, { timeout: 150000 });
    await expect(page.locator('#statut_club')).toContainText(/désactivé|deactivated|gedeactiveerd/);
    await expect.poll(async () => (await request.get(P.b.url + '/', { maxRedirects: 0 })).status(),
      { timeout: 10000 }).toBe(503);

    const ligne = page.locator('#retrait_club tr[data-archive]').first();
    const archive = await ligne.getAttribute('data-archive') || '';
    expect(archive).toMatch(new RegExp(`^${P.b.nom}_remise_\\d{8}_\\d{6}\\.tar\\.gz$`));
    await expect(page.locator('#message_console')).toContainText(archive);

    const [telechargement] = await Promise.all([page.waitForEvent('download'), ligne.locator('a.telecharger').click()]);
    expect(telechargement.suggestedFilename()).toBe(archive);
    const taille = fs.statSync(await telechargement.path() || '').size;
    expect(taille).toBe(fs.statSync(path.join(P.dataRoot, 'plateforme/remises', archive)).size);

    await page.goto(CONSOLE + '/');
    const surAccueil = page.locator(`tr[data-archive="${archive}"]`);
    await surAccueil.locator('button[type=submit]').click();
    await expect(page.locator('#message_console')).toHaveClass(/alert-warning/);
    await expect(page.locator(`tr[data-archive="${archive}"]`)).toHaveCount(1);

    await page.locator(`tr[data-archive="${archive}"] input[name=remise_confirmee]`).check();
    await page.locator(`tr[data-archive="${archive}"] button[type=submit]`).click();
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/);
    await expect(page.locator(`tr[data-archive="${archive}"]`)).toHaveCount(0);
    expect(remises()).not.toContain(archive);
  });

  /**
   * Scénario: La suppression d'un club demande son identifiant et une archive de remise
   *   Étant donné un club désactivé dont l'archive de remise existe
   *   Quand l'opérateur demande sa suppression en saisissant un autre identifiant
   *   Alors la suppression est refusée avec sa raison
   *   Et le club reste déclaré, avec ses fichiers
   *   Quand son archive de remise a été supprimée
   *   Alors la console ne propose plus de supprimer le club et dit pourquoi
   */
  test('deleting a club requires its identifier and a handover archive', async ({ page }) => {
    test.setTimeout(180000);
    await page.goto(CONSOLE + '/index.php/plateforme/fiche/' + P.b.nom);
    await page.click('#form_preparer_retrait button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-success/, { timeout: 150000 });
    const archive = await page.locator('#retrait_club tr[data-archive]').first().getAttribute('data-archive') || '';
    const avantRefus = etatRegistre();

    await page.fill('#confirmation', P.a.nom);
    await page.click('#form_supprimer_club button[type=submit]');
    await expect(page.locator('#message_console')).toHaveClass(/alert-danger/);
    await expect(page.locator('#message_console')).toContainText(P.b.nom);
    expect(etatRegistre()).toEqual(avantRefus);
    expect(fs.existsSync(path.dirname(P.b.declaration))).toBe(true);

    fs.unlinkSync(path.join(P.dataRoot, 'plateforme/remises', archive));
    // Une archive du club antérieure aux tests suffirait à permettre la suppression
    if ([...remisesAvant].some((n) => n.startsWith(P.b.nom + '_remise_'))) return;
    await page.goto(CONSOLE + '/index.php/plateforme/fiche/' + P.b.nom);
    await expect(page.locator('#form_supprimer_club')).toHaveCount(0);
    await expect(page.locator('#suppression_impossible')).toBeVisible();
  });
});
