// @ts-check
/**
 * Registre des clubs : les commandes de la plateforme changent l'état d'un
 * club, et le site des clubs en tient compte (lot 4 multi-clubs, étape 3).
 *
 * S'exécute sur une installation en hébergement commun dont l'index des
 * adresses déclare au moins deux clubs : celui de l'adresse testée (BASE_URL)
 * et un second, sur lequel portent les commandes. Ailleurs, les tests sont
 * ignorés.
 *
 * Les déclarations des deux clubs et l'index des adresses sont mémorisés
 * avant les tests et rétablis à l'identique à la fin.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { GVV_ROOT, isHostedClub, platformIndex, hostedClubPath, includePhp } = require('./helpers/gvvPaths');

const { remplacerFichier } = require('./helpers/platformConsole');

const PHP = path.join(GVV_ROOT, 'bin/php8');

/** Le club de BASE_URL et le second club, ou une raison de ne pas tester */
function plateforme() {
  if (!isHostedClub()) return { raison: "pas d'hébergement commun (installation historique ou instance)" };
  const index = platformIndex();
  const host = new URL(process.env.BASE_URL || 'http://gvv.net').host.toLowerCase();
  const premier = index[host];
  const second = Object.values(index).find((c) => c !== premier);
  if (!premier || !second) return { raison: 'il faut deux clubs déclarés, dont celui de BASE_URL' };
  const club = (nom) => {
    const declaration = hostedClubPath(nom, 'club_plateforme.php');
    const d = includePhp(declaration);
    return { nom, declaration, url: d.adresse_principale.replace(/\/$/, ''), host: new URL(d.adresse_principale).host };
  };
  const a = club(premier);
  // <data_root>/clubs/<club>/club_plateforme.php → <data_root>/plateforme/adresses.php
  const dataRoot = path.dirname(path.dirname(path.dirname(a.declaration)));
  return { a, b: club(second), index: path.join(dataRoot, 'plateforme/adresses.php') };
}

const P = plateforme();

/**
 * Lance une commande de la plateforme, hors de tout club (sans GVV_TENANT) ;
 * renvoie son code de retour et ses sorties
 */
function commande(...args) {
  const env = { ...process.env };
  delete env.GVV_TENANT;
  const r = spawnSync(PHP, ['index.php', 'plateforme', ...args], { cwd: GVV_ROOT, encoding: 'utf8', env });
  return { code: r.status, sortie: r.stdout + r.stderr };
}

test.describe('Registre des clubs', () => {
  test.describe.configure({ mode: 'serial' });
  test.skip(!!P.raison, P.raison || '');

  /** @type {Map<string, Buffer>} */
  const avant = new Map();

  test.beforeAll(() => {
    for (const f of [P.a.declaration, P.b.declaration, P.index]) avant.set(f, fs.readFileSync(f));
  });

  test.afterAll(() => {
    for (const [f, contenu] of avant) remplacerFichier(f, contenu);
  });

  /**
   * Scénario: Un club désactivé n'est plus servi, puis revient à sa réactivation
   *   Étant donné deux clubs hébergés sur la même installation
   *   Quand l'opérateur désactive le second club depuis le serveur
   *   Alors l'adresse de ce club affiche une page d'indisponibilité, sans donnée du club
   *   Et le premier club reste servi normalement
   *   Quand l'opérateur réactive le second club
   *   Alors son adresse sert de nouveau le club
   */
  test('a deactivated club is unavailable until it is reactivated', async ({ request }) => {
    const desactiver = commande('club', P.b.nom, 'desactiver');
    expect(desactiver.code).toBe(0);
    expect(desactiver.sortie).toContain(P.b.nom);

    await expect.poll(async () => (await request.get(P.b.url + '/', { maxRedirects: 0 })).status(),
      { timeout: 10000 }).toBe(503);
    const page = await (await request.get(P.b.url + '/', { maxRedirects: 0 })).text();
    expect(page).not.toContain('<form');
    expect((await request.get(P.a.url + '/index.php/auth/login')).status()).toBe(200);

    expect(commande('club', P.b.nom, 'activer').code).toBe(0);
    await expect.poll(async () => (await request.get(P.b.url + '/index.php/auth/login', { maxRedirects: 0 })).status(),
      { timeout: 10000 }).toBe(200);
  });

  /**
   * Scénario: L'adresse d'un club ne peut pas être donnée à un autre
   *   Étant donné deux clubs hébergés sur la même installation
   *   Quand l'opérateur ajoute l'adresse du premier club aux adresses du second
   *   Alors la commande est refusée en nommant l'adresse en conflit
   *   Et l'adresse du premier club le sert toujours
   *   Et les adresses des deux clubs n'ont pas changé
   */
  test('an address already taken by another club is refused', async ({ request }) => {
    const declarations = [P.a.declaration, P.b.declaration, P.index].map((f) => fs.readFileSync(f, 'utf8'));

    const r = commande('club', P.b.nom, 'adresses', P.b.url + '/', P.a.host);
    expect(r.code).toBe(1);
    expect(r.sortie).toContain(P.a.host);

    expect([P.a.declaration, P.b.declaration, P.index].map((f) => fs.readFileSync(f, 'utf8'))).toEqual(declarations);
    expect((await request.get(P.a.url + '/index.php/auth/login')).status()).toBe(200);
  });
});
