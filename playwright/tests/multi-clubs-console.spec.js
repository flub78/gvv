// @ts-check
/**
 * Console de la plateforme : sa propre adresse, servie par le même site que
 * les clubs, et son accès réservé à l'opérateur (lot 4 multi-clubs, étapes 1
 * et 2 ; EF18, ENF4).
 *
 * S'exécute sur une installation en hébergement commun dont la plateforme est
 * configurée (plateforme/plateforme.php) ; ailleurs, les tests sont ignorés.
 *
 * Le test définit un mot de passe d'opérateur tiré au hasard, par la commande
 * du serveur, puis remet les réglages de la plateforme et les compteurs
 * d'échecs de connexion dans leur état d'origine.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { GVV_ROOT, isHostedClub, platformSettings } = require('./helpers/gvvPaths');

const reglages = isHostedClub() ? platformSettings() : null;
const CONSOLE = reglages ? reglages.adresse_console.replace(/\/$/, '') : '';
const CLUB = (process.env.BASE_URL || 'http://gvv.net').replace(/\/$/, '');
const PHP = path.join(GVV_ROOT, 'bin/php8');
const MOT_DE_PASSE = 'Console-' + crypto.randomBytes(12).toString('hex');
const ADMIN_CLUB = { username: 'testadmin', password: 'password' };

/** Fichiers de la plateforme que le test modifie */
function fichiersPlateforme() {
  const pointeur = JSON.parse(execFileSync(PHP, ['-r',
    'echo json_encode(include $argv[1]);', path.join(GVV_ROOT, 'application/config/paths.php')]).toString());
  const dir = path.join(pointeur.data_root, 'plateforme');
  return { reglages: path.join(dir, 'plateforme.php'), securite: path.join(dir, 'securite') };
}

/** Mémorise les réglages et les compteurs d'échecs ; la fonction renvoyée les rétablit */
function snapshot() {
  const f = fichiersPlateforme();
  const reglagesAvant = fs.readFileSync(f.reglages);
  const lister = () => (fs.existsSync(f.securite) ? fs.readdirSync(f.securite) : []);
  const compteursAvant = new Map(lister().map((n) => [n, fs.readFileSync(path.join(f.securite, n))]));
  return () => {
    fs.writeFileSync(f.reglages, reglagesAvant);
    for (const n of lister()) {
      if (!compteursAvant.has(n)) fs.unlinkSync(path.join(f.securite, n));
    }
    for (const [n, contenu] of compteursAvant) fs.writeFileSync(path.join(f.securite, n), contenu);
  };
}

/** Efface les compteurs d'échecs créés depuis le début du test */
let retablir = () => {};

async function seConnecter(page, motDePasse) {
  await page.goto(CONSOLE + '/index.php/plateforme/connexion');
  await page.fill('#mot_de_passe', motDePasse);
  await page.click('#form_connexion button[type=submit]');
}

test.describe('Console de la plateforme', () => {
  test.describe.configure({ mode: 'serial' });
  test.skip(!reglages, "pas d'hébergement commun avec une console configurée");

  test.beforeAll(async ({ request }) => {
    retablir = snapshot();
    execFileSync(PHP, ['index.php', 'plateforme', 'mot_de_passe'], { cwd: GVV_ROOT, input: MOT_DE_PASSE + '\n' });
    // Le serveur web peut garder un instant l'ancien fichier en cache
    await expect.poll(async () => (await (await request.get(CONSOLE + '/index.php/plateforme/connexion')).text())
      .includes('id="message_console"'), { timeout: 10000 }).toBe(false);
  });

  test.afterAll(() => retablir());

  /**
   * Scénario: L'adresse de la console demande la connexion de l'opérateur
   *   Étant donné une installation commune à plusieurs clubs dont la console a une adresse
   *   Quand quelqu'un ouvre cette adresse sans être connecté
   *   Alors il voit la connexion de l'opérateur, qui ne demande qu'un mot de passe
   *   Et la page ne propose aucune récupération du mot de passe par email
   *   Et elle ne montre aucun menu ni aucune donnée d'un club
   */
  test('the console address asks for the operator sign-in', async ({ page }) => {
    const reponse = await page.goto(CONSOLE + '/');
    expect(reponse?.status()).toBe(200);
    await expect(page.locator('#form_connexion')).toBeVisible();
    await expect(page.locator('#form_connexion input:not([type=hidden])')).toHaveCount(1);
    await expect(page.locator('a[href*="forgot"], a[href*="oubli"], input[type=email]')).toHaveCount(0);
    await expect(page.locator('#menu, .dropdown-menu')).toHaveCount(0);
  });

  /**
   * Scénario: L'opérateur se connecte avec le mot de passe défini sur le serveur, puis se déconnecte
   *   Étant donné un mot de passe d'opérateur défini par une commande sur le serveur
   *   Quand l'opérateur le saisit à la connexion de la console
   *   Alors il voit l'accueil de la console
   *   Et quand il se déconnecte, il revient à la connexion avec un message qui le confirme
   *   Et l'accueil lui redemande alors de se connecter
   */
  test('the operator signs in and out', async ({ page }) => {
    await seConnecter(page, MOT_DE_PASSE);
    await expect(page.locator('#accueil_console')).toBeVisible();

    await page.click('#form_deconnexion button[type=submit]');
    await expect(page.locator('#message_console')).toContainText(/déconnecté|signed out|afgemeld/i);
    await page.goto(CONSOLE + '/');
    await expect(page.locator('#form_connexion')).toBeVisible();
  });

  /**
   * Scénario: Une session ou un compte de club n'ouvre pas la console
   *   Étant donné l'administrateur d'un club connecté à son club
   *   Quand il ouvre la console dans le même navigateur
   *   Alors la console lui demande le mot de passe de l'opérateur
   *   Et ses identifiants de club y sont refusés
   */
  test('a club session or account does not open the console', async ({ page }) => {
    await page.goto(CLUB + '/index.php/auth/login');
    await page.fill('input[name="username"]', ADMIN_CLUB.username);
    await page.fill('input[name="password"]', ADMIN_CLUB.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('domcontentloaded');

    await page.goto(CONSOLE + '/');
    await expect(page.locator('#form_connexion')).toBeVisible();
    await seConnecter(page, ADMIN_CLUB.password);
    await expect(page.locator('#message_console')).toHaveClass(/alert-danger/);
    await expect(page.locator('#accueil_console')).toHaveCount(0);

    await page.goto(CLUB + '/auth/logout');
  });

  /**
   * Scénario: Une action de la console ne peut pas venir d'ailleurs que de la console
   *   Étant donné l'opérateur connecté à la console
   *   Quand une action lui parvient par un simple lien, ou par un formulaire qui ne vient pas de la console
   *   Alors elle est refusée avec un message qui l'explique
   *   Et l'opérateur reste connecté
   */
  test('an action that does not come from a console form is refused', async ({ page }) => {
    await seConnecter(page, MOT_DE_PASSE);
    await expect(page.locator('#accueil_console')).toBeVisible();

    const lien = await page.goto(CONSOLE + '/index.php/plateforme/deconnexion');
    expect(lien?.status()).toBe(403);
    await expect(page.locator('#message_console')).toContainText(/refusée|refused|geweigerd/i);

    const csrf = (await page.context().cookies(CONSOLE)).find((c) => c.name === 'gvv_csrf_cookie')?.value || '';
    const sansJeton = await page.request.post(CONSOLE + '/index.php/plateforme/deconnexion',
      { form: { gvv_csrf_token: csrf }, maxRedirects: 0 });
    expect(sansJeton.status()).toBe(403);

    await page.goto(CONSOLE + '/');
    await expect(page.locator('#accueil_console')).toBeVisible();
    await page.click('#form_deconnexion button[type=submit]');
  });

  /**
   * Scénario: Après plusieurs échecs, la connexion est refusée un temps, et l'opérateur sait pourquoi
   *   Étant donné la connexion de la console
   *   Quand un mauvais mot de passe est saisi plusieurs fois de suite depuis la même adresse
   *   Alors la connexion est refusée avec un message qui annonce le délai
   *   Et même le bon mot de passe est refusé pendant ce délai
   */
  test('repeated failures block sign-in for a while, with a visible reason', async ({ page }) => {
    for (let i = 0; i < 5; i++) {
      await seConnecter(page, 'mauvais-mot-de-passe');
    }
    await expect(page.locator('#message_console')).toContainText(/minute/i);

    await seConnecter(page, MOT_DE_PASSE);
    await expect(page.locator('#message_console')).toContainText(/minute/i);
    await expect(page.locator('#accueil_console')).toHaveCount(0);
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
