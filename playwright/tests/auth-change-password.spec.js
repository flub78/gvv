/**
 * @feature Authentification et autorisations
 *
 * Mot de passe à l'ancien format : converti à la connexion, remplacé par le
 * membre, puis par l'administrateur, selon les mêmes règles.
 *
 * Le compte de test est créé avant et supprimé après, y compris en cas d'échec.
 *
 * Usage :
 *   cd playwright
 *   npx playwright test tests/auth-change-password.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

const USERNAME = `pw_court_${Date.now()}`;
const MOT_DE_PASSE_COURT = 'abc12';
const NOUVEAU = 'violon <sable> & café orange';
const ATTRIBUE = 'tulipe marteau canal';

/** Empreinte à l'ancien format, calculée par GVV lui-même */
function empreinte(motDePasse) {
  const racine = path.resolve(__dirname, '../..');
  const code = "define('BASEPATH', 1); require $argv[1] . '/application/libraries/Mot_de_passe.php';"
    + ' echo Mot_de_passe::hacher_ancien($argv[2]);';
  return execFileSync('php', ['-r', code, racine, motDePasse], { encoding: 'utf8' }).trim();
}

async function supprimer(db) {
  const [rows] = await db.execute('SELECT id FROM users WHERE username = ?', [USERNAME]);
  for (const { id } of rows) {
    await db.execute('DELETE FROM user_roles_per_section WHERE user_id = ?', [id]);
    await db.execute('DELETE FROM user_autologin WHERE user_id = ?', [id]).catch(() => {});
    await db.execute('DELETE FROM user_profile WHERE user_id = ?', [id]).catch(() => {});
    await db.execute('DELETE FROM users WHERE id = ?', [id]);
  }
}

async function login(page, motDePasse, username = USERNAME) {
  await page.goto('/auth/logout');
  await page.goto('/auth/login');
  await page.fill('input[name="username"]', username);
  await page.fill('input[name="password"]', motDePasse);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

/** Ligne du compte de test dans la liste des utilisateurs */
async function ligneDuCompte(page) {
  await page.goto('/backend/users');
  // Le tableau garde le filtre de la visite précédente
  const filtre = page.locator('.dataTables_filter input');
  await filtre.clear();
  await filtre.pressSequentially(USERNAME);
  const ligne = page.locator('table.dataTable tbody tr');
  await expect(ligne).toHaveCount(1);
  return ligne;
}

async function changer(page, ancien, nouveau) {
  await page.goto('/auth/change_password');
  await page.fill('#old_password', ancien);
  await page.fill('#new_password', nouveau);
  await page.fill('#confirm_new_password', nouveau);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

test.describe('Changement de mot de passe', () => {
  // Chaque test part du mot de passe laissé par le précédent
  test.describe.configure({ mode: 'serial' });

  test.beforeAll(async () => {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      await supprimer(db);
      const [r] = await db.execute(
        "INSERT INTO users (role_id, username, password, email, banned, last_ip, last_login, created)"
        + " VALUES (1, ?, ?, ?, 0, '127.0.0.1', NOW(), NOW())",
        [USERNAME, empreinte(MOT_DE_PASSE_COURT), `${USERNAME}@example.org`]);
      const [[section]] = await db.execute('SELECT id FROM sections ORDER BY id LIMIT 1');
      const [[role]] = await db.execute("SELECT id FROM types_roles WHERE nom = 'user'");
      await db.execute(
        'INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at) VALUES (?, ?, ?, NOW())',
        [r.insertId, role.id, section.id]);
    } finally {
      await db.end();
    }
  });

  test.afterAll(async () => {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      await supprimer(db);
    } finally {
      await db.end();
    }
  });

  /**
   * Scénario: L'administrateur voit quels mots de passe sont encore à l'ancien format
   *   Étant donné un membre qui ne s'est pas connecté depuis la mise à jour
   *   Quand l'administrateur consulte la liste des utilisateurs
   *   Alors le mot de passe de ce membre est signalé « Ancien format »
   *   Quand le membre s'est connecté
   *   Alors ce signalement a disparu
   */
  test('old format mark disappears after login', async ({ page }) => {
    await login(page, 'password', 'testadmin');
    await expect(await ligneDuCompte(page)).toContainText('Ancien format');

    await login(page, MOT_DE_PASSE_COURT);
    await expect(page).not.toHaveURL(/auth\/login/);

    await login(page, 'password', 'testadmin');
    const ligne = await ligneDuCompte(page);
    await expect(ligne).not.toContainText('Ancien format');
    await expect(ligne).toContainText('À jour');
  });

  /**
   * Scénario: Un membre remplace un mot de passe devenu trop court
   *   Étant donné un membre dont le mot de passe actuel est plus court que la longueur exigée aujourd'hui
   *   Quand il choisit son identifiant comme nouveau mot de passe
   *   Alors le changement est refusé et la raison est affichée
   *   Quand il choisit une phrase de quelques mots
   *   Alors son mot de passe est changé
   *   Et il se connecte avec cette phrase
   */
  test('a member replaces a password that is too short', async ({ page }) => {
    await login(page, MOT_DE_PASSE_COURT);

    await changer(page, MOT_DE_PASSE_COURT, USERNAME.toUpperCase());
    await expect(page.locator('.alert-danger'))
      .toContainText("différent de l'identifiant");

    await changer(page, MOT_DE_PASSE_COURT, NOUVEAU);
    await expect(page.locator('body')).toContainText('Votre mot de passe a été changé');

    await login(page, NOUVEAU);
    await expect(page).not.toHaveURL(/auth\/login/);
  });

  /**
   * Scénario: Le membre est guidé pendant la saisie de son nouveau mot de passe
   *   Étant donné un membre qui change son mot de passe
   *   Quand il saisit un mot courant suivi d'une année
   *   Alors la robustesse est jugée insuffisante, avec la raison et un conseil
   *   Quand il saisit une phrase de quelques mots
   *   Alors la robustesse est jugée très bonne, sans autre remarque
   *   Et rien n'est affiché quand il efface sa saisie
   */
  test('strength is shown while typing', async ({ page }) => {
    await login(page, NOUVEAU);
    await page.goto('/auth/change_password');
    const indicateur = page.locator('#robustesse_new_password');
    await expect(indicateur).toBeHidden();

    await page.fill('#new_password', 'Vacances2026!');
    await expect(indicateur).toContainText('insuffisante');
    await expect(indicateur).toContainText('Ajoutez un ou deux mots');

    await page.fill('#new_password', ATTRIBUE);
    await expect(indicateur).toContainText('très bonne');
    await expect(indicateur.locator('.robustesse-message')).toBeEmpty();

    await page.fill('#new_password', '');
    await expect(indicateur).toBeHidden();
  });

  /**
   * Scénario: L'administrateur attribue un mot de passe selon les mêmes règles
   *   Étant donné un administrateur qui modifie le compte d'un membre
   *   Quand il lui attribue son identifiant comme mot de passe
   *   Alors c'est refusé et la raison est affichée
   *   Quand il corrige sa saisie avec une phrase de quelques mots
   *   Alors le membre se connecte avec cette phrase
   */
  test('administrator follows the same rules', async ({ page }) => {
    await login(page, 'password', 'testadmin');
    const ligne = await ligneDuCompte(page);
    await ligne.locator('a[href*="backend/edit/"]').click();

    const attribuer = async (motDePasse) => {
      await page.fill('#password', motDePasse);
      await page.fill('#passconf', motDePasse);
      await expect(page.locator('#robustesse_password')).toBeVisible();
      await page.click('#body input[type="submit"], #body button[type="submit"]');
      await page.waitForLoadState('networkidle');
    };
    await attribuer(USERNAME);
    await expect(page.locator('.alert-danger'))
      .toContainText("différent de l'identifiant");

    await attribuer(ATTRIBUE);
    await expect(page).toHaveURL(/backend\/users/);

    await login(page, ATTRIBUE);
    await expect(page).not.toHaveURL(/auth\/login/);
  });
});
