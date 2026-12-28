// @ts-check
/**
 * Isolation entre deux clubs d'un hébergement commun (lot 3 multi-clubs, ENF4).
 *
 * S'exécute sur une installation en hébergement commun (paths.php sans club)
 * dont l'index des adresses déclare au moins deux clubs : celui de l'adresse
 * testée (BASE_URL) et un second. Ailleurs, les tests sont ignorés.
 *
 * Chaque club est lu dans sa déclaration (<data_root>/clubs/<club>/club_plateforme.php) :
 * adresse principale et base. Les données témoins sont créées puis supprimées
 * par le test.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const { csrfPost } = require('./helpers/csrf');
const { GVV_ROOT, isHostedClub, platformIndex, hostedClubPath, includePhp, replaceConfigFile } =
  require('./helpers/gvvPaths');

const ADMIN = { username: 'testadmin', password: 'password' };

/** Les deux clubs à comparer, ou une raison de ne pas tester */
function plateforme() {
  if (!isHostedClub()) return { raison: "pas d'hébergement commun (installation historique ou instance)" };
  const index = platformIndex();
  const host = new URL(process.env.BASE_URL || 'http://gvv.net').host.toLowerCase();
  const premier = index[host];
  const second = Object.values(index).find((c) => c !== premier);
  if (!premier || !second) return { raison: 'il faut deux clubs déclarés, dont celui de BASE_URL' };
  const club = (nom) => {
    const d = includePhp(hostedClubPath(nom, 'club_plateforme.php'));
    return {
      nom,
      url: d.adresse_principale.replace(/\/$/, ''),
      host: new URL(d.adresse_principale).host,
      publicDir: hostedClubPath(nom, 'public'),
      configDir: hostedClubPath(nom, 'config'),
      backupsDir: hostedClubPath(nom, 'backups'),
      db: { host: d.base.hostname, user: d.base.username, password: d.base.password, database: d.base.database },
    };
  };
  return { a: club(premier), b: club(second) };
}

const P = plateforme();
const marker = 'pwiso' + Date.now().toString(36);

/**
 * Mémorise des fichiers de configuration d'un club ; la fonction renvoyée les
 * remet dans cet état (contenu d'origine, ou absence).
 */
function snapshotConfig(club, noms) {
  const avant = noms.map((nom) => {
    const f = path.join(club.configDir, nom + '.php');
    return { f, contenu: fs.existsSync(f) ? fs.readFileSync(f) : null };
  });
  return () => {
    for (const { f, contenu } of avant) {
      if (contenu === null) {
        fs.rmSync(f, { force: true });
      } else {
        replaceConfigFile(f, contenu);
        fs.chmodSync(f, 0o664);
      }
    }
  };
}

/** Valeur d'un paramètre lue dans l'onglet de la page Paramètres du club */
async function parametre(page, club, onglet, champ) {
  await page.goto(club.url + '/index.php/parametres/index/' + onglet);
  return page.locator('#f-' + champ).inputValue();
}

/** Modifie un paramètre depuis la page Paramètres du club */
async function modifierParametre(page, club, onglet, champ, valeur) {
  await page.goto(club.url + '/index.php/parametres/index/' + onglet);
  await page.fill('#f-' + champ, valeur);
  await page.click('#parametres-save');
  await expect(page.locator('#parametres-saved')).toBeVisible();
}

async function login(page, club) {
  await page.goto(club.url + '/index.php/auth/logout');
  await page.goto(club.url + '/index.php/auth/login');
  await page.fill('input[name="username"]', ADMIN.username);
  await page.fill('input[name="password"]', ADMIN.password);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
  expect(page.url(), `connexion de ${ADMIN.username} sur ${club.nom}`).not.toContain('auth/login');
}

test.describe('Isolation entre deux clubs hébergés', () => {
  test.skip(!!P.raison, P.raison || '');
  // Témoins communs aux tests : un seul worker les crée et les supprime
  test.describe.configure({ mode: 'serial' });

  /** @type {mysql.Connection} */ let dbA;
  /** @type {mysql.Connection} */ let dbB;
  const membreA = marker + 'a';
  const membreB = marker + 'b';
  const image = 'zz_' + marker + '.png';

  test.beforeAll(async () => {
    dbA = await mysql.createConnection(P.a.db);
    dbB = await mysql.createConnection(P.b.db);
    await dbA.query("INSERT INTO membres (mlogin, mnom, mprenom, memail, actif) VALUES (?, 'Isolation', 'ClubA', NULL, 1)", [membreA]);
    await dbB.query("INSERT INTO membres (mlogin, mnom, mprenom, memail, actif) VALUES (?, 'Isolation', 'ClubB', NULL, 1)", [membreB]);
    fs.mkdirSync(P.a.publicDir, { recursive: true });
    // PNG d'un pixel
    fs.writeFileSync(path.join(P.a.publicDir, image), Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64'));
  });

  test.afterAll(async () => {
    if (dbA) {
      await dbA.query('DELETE FROM membres WHERE mlogin = ?', [membreA]);
      await dbA.end();
    }
    if (dbB) {
      await dbB.query('DELETE FROM membres WHERE mlogin = ?', [membreB]);
      await dbB.end();
    }
    fs.rmSync(path.join(P.a.publicDir, image), { force: true });
  });

  /**
   * Scénario: Une adresse qui n'est déclarée pour aucun club est refusée
   *   Étant donné un serveur qui héberge plusieurs clubs
   *   Quand on le consulte sous une adresse qui n'appartient à aucun club
   *   Alors la page n'existe pas
   *   Et elle ne montre rien d'aucun club
   */
  test('an undeclared address is refused without club data', async ({ request }) => {
    const response = await request.get(P.a.url + '/index.php/auth/login', {
      headers: { Host: 'inconnu-' + marker + '.' + P.a.host },
      maxRedirects: 0,
    });
    expect(response.status()).toBe(404);
    const body = await response.text();
    expect(body).not.toContain('username');
    expect(body).not.toContain(P.a.host);
    expect(body).not.toContain(P.b.host);
  });

  /**
   * Scénario: Un membre d'un club n'existe pas dans l'autre
   *   Étant donné deux clubs hébergés sur le même serveur
   *   Et un membre inscrit dans chacun d'eux
   *   Quand l'administrateur d'un club ouvre la fiche de chacun des deux membres
   *   Alors il voit la fiche du membre de son club
   *   Mais pas celle du membre de l'autre club
   */
  test('each club only sees the members of its own database', async ({ page }) => {
    for (const [club, sien, autre] of [[P.a, membreA, membreB], [P.b, membreB, membreA]]) {
      await login(page, club);
      await page.goto(club.url + '/index.php/membre/edit/' + sien);
      await expect(page.locator('body')).toContainText(club === P.a ? 'ClubA' : 'ClubB');
      await page.goto(club.url + '/index.php/membre/edit/' + autre);
      await expect(page.locator('body')).not.toContainText(club === P.a ? 'ClubB' : 'ClubA');
    }
  });

  /**
   * Scénario: Le compte de base de données d'un club ne peut pas lire la base de l'autre
   *   Étant donné deux clubs hébergés, chacun avec sa base et son compte
   *   Quand le compte d'un club tente de lire les membres de l'autre club
   *   Alors la lecture est refusée
   */
  test("a club's database account cannot read the other club's database", async () => {
    await expect(dbB.query(`SELECT COUNT(*) FROM \`${P.a.db.database}\`.membres`)).rejects.toThrow(/denied/i);
    if (P.a.db.user !== P.b.db.user) {
      await expect(dbA.query(`SELECT COUNT(*) FROM \`${P.b.db.database}\`.membres`)).rejects.toThrow(/denied/i);
    }
  });

  /**
   * Scénario: Une session ouverte sur un club n'ouvre rien sur l'autre
   *   Étant donné un administrateur connecté sur un club
   *   Quand on présente son cookie de session à l'autre club
   *   Alors l'autre club demande de se connecter
   */
  test("a session cookie copied to the other club opens nothing", async ({ browser }) => {
    const contexteA = await browser.newContext();
    const pageA = await contexteA.newPage();
    await login(pageA, P.a);
    const cookies = await contexteA.cookies(P.a.url);
    expect(cookies.length).toBeGreaterThan(0);
    await contexteA.close();

    const contexteB = await browser.newContext();
    await contexteB.addCookies(cookies.map((c) => ({
      name: c.name, value: c.value, domain: P.b.host.split(':')[0], path: c.path || '/',
    })));
    const pageB = await contexteB.newPage();
    await pageB.goto(P.b.url + '/index.php/welcome');
    expect(pageB.url()).toContain('auth/login');
    await contexteB.close();
  });

  /**
   * Scénario: Un réglage modifié par un club ne change rien pour l'autre
   *   Étant donné deux clubs hébergés sur le même serveur
   *   Quand l'administrateur d'un club change le sigle de son club
   *   Alors son club affiche le nouveau sigle
   *   Mais l'autre club garde le sien
   *   Et les réglages communs aux clubs ne sont pas modifiés
   */
  test("a setting changed by one club does not change the other", async ({ page }) => {
    const restaurer = snapshotConfig(P.b, ['club']);
    const commun = path.join(GVV_ROOT, 'application/config/club.php');
    const communAvant = fs.existsSync(commun) ? fs.readFileSync(commun, 'utf8') : null;
    try {
      await login(page, P.a);
      const sigleA = await parametre(page, P.a, 'club', 'sigle_club');

      await login(page, P.b);
      await modifierParametre(page, P.b, 'club', 'sigle_club', marker);
      expect(await parametre(page, P.b, 'club', 'sigle_club')).toBe(marker);

      await login(page, P.a);
      expect(await parametre(page, P.a, 'club', 'sigle_club')).toBe(sigleA);
      expect(fs.existsSync(commun) ? fs.readFileSync(commun, 'utf8') : null).toBe(communAvant);
    } finally {
      restaurer();
    }
  });

  /**
   * Scénario: L'administrateur d'un club hébergé diagnostique son club sans accéder aux outils du serveur
   *   Étant donné un club hébergé sur un serveur commun
   *   Quand son administrateur ouvre le tableau de bord de développement et de test
   *   Alors les outils de diagnostic de son club lui sont proposés
   *   Et il peut consulter les réglages du serveur PHP et l'onglet Système de la configuration
   *   Mais un outil qui écrit dans les fichiers de l'installation lui est refusé
   */
  test("a hosted club's administrator diagnoses the club but never reaches the server tools", async ({ page }) => {
    await login(page, P.b);
    await page.goto(P.b.url + '/index.php/welcome/section/dev');
    await expect(page.locator('a[href*="login_as"]')).toBeVisible();

    const info = await page.request.get(P.b.url + '/index.php/admin/info');
    expect(info.status()).toBe(200);
    await page.goto(P.b.url + '/index.php/parametres/index/systeme');
    await expect(page.locator('[data-param="info.migration"]')).toBeVisible();

    const coverage = await page.request.get(P.b.url + '/index.php/coverage', { maxRedirects: 0 });
    expect(coverage.status()).toBe(403);
  });

  /**
   * Scénario: L'administrateur d'un club hébergé corrige les données de son club
   *   Étant donné un club hébergé
   *   Quand son administrateur ouvre le tableau de bord de l'administration système
   *   Alors la fusion et le renommage de membres, la réouverture d'exercice et les dates de gel lui sont proposés
   *   Et il peut les ouvrir
   *   Mais un membre qui n'administre pas le club se les voit refuser
   */
  test("a hosted club's administrator can correct the club data", async ({ page }) => {
    const corrections = ['membres_fusion', 'membres/renommer', 'comptes/decloture', 'dates_gel/page'];
    await login(page, P.a);
    await page.goto(P.a.url + '/index.php/welcome/section/admin_sys');
    for (const adresse of corrections) {
      await expect(page.locator(`#corrections-club ~ .row a[href*="${adresse}"]`)).toBeVisible();
      const ouverte = await page.request.get(P.a.url + '/index.php/' + adresse);
      expect(ouverte.status(), adresse).toBe(200);
    }

    await page.goto(P.a.url + '/index.php/auth/logout');
    await page.goto(P.a.url + '/index.php/auth/login');
    await page.fill('input[name="username"]', 'abraracourcix');
    await page.fill('input[name="password"]', 'password');
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
    for (const adresse of corrections) {
      const refusee = await page.request.get(P.a.url + '/index.php/' + adresse, { maxRedirects: 0 });
      expect(refusee.status(), adresse).not.toBe(200);
    }
  });

  /**
   * Scénario: Un club hébergé n'envoie qu'avec son propre compte d'envoi
   *   Étant donné un club qui a réglé son compte d'envoi d'e-mails
   *   Et un autre club, sur le même serveur, qui ne l'a pas réglé
   *   Quand l'administrateur de chaque club ouvre ses réglages de messagerie
   *   Alors le premier club voit son compte d'envoi réglé
   *   Mais l'autre club voit qu'il n'en a pas, au lieu de recevoir celui du premier
   *   Et chacun peut régler lui-même son compte d'envoi de SMS
   */
  test("a hosted club only sends with its own sending account", async ({ page }) => {
    const reglageClub = (club) => fs.existsSync(path.join(club.configDir, 'email.php'))
      && /smtp_pass/.test(fs.readFileSync(path.join(club.configDir, 'email.php'), 'utf8'));
    test.skip(!reglageClub(P.a) || reglageClub(P.b),
      "il faut un premier club avec son compte d'envoi et un second sans");

    for (const [club, regle] of [[P.a, true], [P.b, false]]) {
      await login(page, club);
      await page.goto(club.url + '/index.php/parametres/index/messagerie');
      const statut = page.locator('[data-param="smtp_pass"] .secret-status');
      await expect(statut).toHaveClass(regle ? /bg-success/ : /bg-secondary/);
      await expect(page.locator('#f-brevo_sms_api_key')).toBeVisible();
      await expect(page.locator('#f-brevo_sms_sender')).toBeVisible();
    }
  });

  /**
   * Scénario: Une restauration ne modifie que le club qui la fait
   *   Étant donné deux clubs hébergés sur le même serveur
   *   Et une sauvegarde faite par l'un d'eux
   *   Quand ce club restaure sa sauvegarde
   *   Alors il retrouve les données sauvegardées
   *   Et la sauvegarde est rangée chez lui seulement
   *   Mais les données de l'autre club ne changent pas
   */
  test('a restore only changes the club that runs it', async ({ page }) => {
    test.setTimeout(180000);
    const sauve = marker + 's';
    const sentinelle = marker + 't';
    // Sans la fausse sauvegarde que admin-restore-mobile.spec.js crée et
    // supprime en parallèle : elle ne vient d'aucun club
    const lister = (club) => (fs.existsSync(club.backupsDir)
      ? fs.readdirSync(club.backupsDir) : [])
      .filter((f) => !f.endsWith('_migration_999.zip'));
    const listerB = () => lister(P.b);
    const listerA = () => lister(P.a);
    const avantB = listerB();
    const avantA = listerA();
    let sauvegarde = null;
    // Pilotes de longue date de l'autre club : le nombre total de membres
    // varie pendant le test, d'autres tests en créant et en supprimant
    const anciensA = async () => (await dbA.query(
      `SELECT mlogin, mnom, mprenom FROM membres WHERE mlogin IN (
         SELECT vapilid FROM volsa WHERE vadate < CURDATE() - INTERVAL 1 YEAR
         UNION SELECT vppilid FROM volsp WHERE vpdate < CURDATE() - INTERVAL 1 YEAR)
       ORDER BY mlogin`))[0];
    try {
      await dbB.query("INSERT INTO membres (mlogin, mnom, mprenom, memail, actif) VALUES (?, 'Isolation', 'Sauvegarde', NULL, 1)", [sauve]);
      await login(page, P.b);
      await csrfPost(page, P.b.url + '/index.php/admin/backup_server', { maxRedirects: 0 });
      const nouveaux = listerB().filter((f) => !avantB.includes(f) && /\.zip$/.test(f));
      expect(nouveaux, 'sauvegarde rangée chez le club qui la fait').toHaveLength(1);
      sauvegarde = nouveaux[0];
      expect(listerA(), "rien chez l'autre club").toEqual(avantA);

      await dbB.query('DELETE FROM membres WHERE mlogin = ?', [sauve]);
      await dbA.query("INSERT INTO membres (mlogin, mnom, mprenom, memail, actif) VALUES (?, 'Isolation', 'Sentinelle', NULL, 1)", [sentinelle]);
      const membresA = await anciensA();

      const restore = await csrfPost(page, P.b.url + '/index.php/admin/restore_from_backup/' + sauvegarde, { timeout: 150000 });
      expect(restore.status()).toBe(200);

      const [lignesB] = await dbB.query('SELECT mlogin FROM membres WHERE mlogin = ?', [sauve]);
      expect(lignesB, 'données sauvegardées retrouvées').toHaveLength(1);
      expect(await anciensA(), "membres de l'autre club inchangés").toEqual(membresA);
      const [lignesA] = await dbA.query('SELECT mlogin FROM membres WHERE mlogin IN (?, ?)', [sentinelle, sauve]);
      expect(lignesA.map((r) => r.mlogin)).toEqual([sentinelle]);
    } finally {
      await dbB.query('DELETE FROM membres WHERE mlogin = ?', [sauve]);
      await dbA.query('DELETE FROM membres WHERE mlogin = ?', [sentinelle]);
      // Toute sauvegarde apparue pendant le test, même si leur nombre était faux
      for (const f of listerB().filter((x) => !avantB.includes(x))) {
        fs.rmSync(path.join(P.b.backupsDir, f), { force: true });
      }
      for (const f of listerA().filter((x) => !avantA.includes(x))) {
        fs.rmSync(path.join(P.a.backupsDir, f), { force: true });
      }
    }
  });

  /**
   * Scénario: Une image publique d'un club n'est pas servie par l'autre
   *   Étant donné une image publique déposée par un club
   *   Quand on la demande à ce club
   *   Alors elle est servie
   *   Mais l'autre club ne la sert pas, même sous un chemin détourné vers le premier club
   */
  test("a club's public file is not served by the other club", async ({ request }) => {
    const chezA = await request.get(P.a.url + '/index.php/public_files/' + image);
    expect(chezA.status()).toBe(200);

    const chezB = await request.get(P.b.url + '/index.php/public_files/' + image);
    expect(chezB.status()).not.toBe(200);

    const detour = encodeURIComponent('../../' + P.a.nom + '/public/' + image);
    const forge = await request.get(P.b.url + '/index.php/public_files/' + detour);
    expect(forge.status()).not.toBe(200);
  });
});
