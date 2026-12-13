/**
 * @feature Authentification et autorisations
 *
 * Changement de mot de passe par le membre : un ancien mot de passe trop
 * court peut être remplacé, le nouveau doit respecter la longueur minimale.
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
const NOUVEAU = 'nouveau-mot-de-passe';

/** Empreinte du mot de passe, calculée par GVV lui-même */
function empreinte(motDePasse) {
  const racine = path.resolve(__dirname, '../..');
  const code = "define('BASEPATH', 1); require $argv[1] . '/application/libraries/Premier_administrateur.php';"
    + ' echo Premier_administrateur::empreinte($argv[2]);';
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

async function login(page, motDePasse) {
  await page.goto('/auth/logout');
  await page.goto('/auth/login');
  await page.fill('input[name="username"]', USERNAME);
  await page.fill('input[name="password"]', motDePasse);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

async function changer(page, ancien, nouveau) {
  await page.goto('/auth/change_password');
  await page.fill('#old_password', ancien);
  await page.fill('input[name="new_password"]', nouveau);
  await page.fill('input[name="confirm_new_password"]', nouveau);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

test.describe('Changement de mot de passe', () => {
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
   * Scénario: Un membre remplace un mot de passe devenu trop court
   *   Étant donné un membre dont le mot de passe actuel est plus court que la longueur exigée aujourd'hui
   *   Quand il demande à changer son mot de passe en saisissant un nouveau mot de passe trop court
   *   Alors le changement est refusé
   *   Quand il saisit son ancien mot de passe et un nouveau mot de passe assez long
   *   Alors son mot de passe est changé
   *   Et il se connecte avec le nouveau mot de passe
   */
  test('a member replaces a password that is too short', async ({ page }) => {
    await login(page, MOT_DE_PASSE_COURT);

    await changer(page, MOT_DE_PASSE_COURT, 'court');
    await expect(page.locator('body')).not.toContainText('Votre mot de passe a été changé');

    await changer(page, MOT_DE_PASSE_COURT, NOUVEAU);
    await expect(page.locator('body')).toContainText('Votre mot de passe a été changé');

    await login(page, NOUVEAU);
    await expect(page).not.toHaveURL(/auth\/login/);
  });
});
