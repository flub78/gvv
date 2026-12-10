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
const { execFileSync } = require('child_process');

const GVV_ROOT = path.resolve(__dirname, '../..');
const ADMIN = { username: 'testadmin', password: 'password' };

/** Tableau renvoyé par un fichier PHP de configuration */
function includePhp(file) {
  return JSON.parse(execFileSync('php', ['-r', 'echo json_encode(include $argv[1]);', file]).toString());
}

/** Les deux clubs à comparer, ou une raison de ne pas tester */
function plateforme() {
  const pathsFile = path.join(GVV_ROOT, 'application/config/paths.php');
  if (!fs.existsSync(pathsFile)) return { raison: 'pas de paths.php : installation historique' };
  const paths = includePhp(pathsFile);
  if (paths.club) return { raison: 'paths.php désigne un club : instance, pas hébergement commun' };
  const indexFile = path.join(paths.data_root, 'plateforme/adresses.php');
  if (!fs.existsSync(indexFile)) return { raison: "pas d'index des adresses" };
  const index = includePhp(indexFile);
  const host = new URL(process.env.BASE_URL || 'http://gvv.net').host.toLowerCase();
  const premier = index[host];
  const second = Object.values(index).find((c) => c !== premier);
  if (!premier || !second) return { raison: 'il faut deux clubs déclarés, dont celui de BASE_URL' };
  const club = (nom) => {
    const d = includePhp(path.join(paths.data_root, 'clubs', nom, 'club_plateforme.php'));
    return {
      nom,
      url: d.adresse_principale.replace(/\/$/, ''),
      host: new URL(d.adresse_principale).host,
      publicDir: path.join(paths.data_root, 'clubs', nom, 'public'),
      db: { host: d.base.hostname, user: d.base.username, password: d.base.password, database: d.base.database },
    };
  };
  return { a: club(premier), b: club(second) };
}

const P = plateforme();
const marker = 'pwiso' + Date.now().toString(36);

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
