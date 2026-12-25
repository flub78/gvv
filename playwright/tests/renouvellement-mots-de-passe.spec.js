/**
 * @feature Authentification et autorisations
 *
 * Changement de mot de passe exigé par un administrateur, du choix des
 * utilisateurs jusqu'au nouveau mot de passe.
 *
 * Les comptes de test sont créés avant et supprimés après, y compris en cas
 * d'échec. Aucun e-mail n'est envoyé.
 *
 * Usage :
 *   cd playwright
 *   npx playwright test tests/renouvellement-mots-de-passe.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

const VISE = `pwr_v_${Date.now()}`;
const AUTRE = `pwr_a_${Date.now()}`;
const ACTUEL = 'tulipe marteau canal';
const NOUVEAU = 'violon sable cafetière orange';
const MOTIF = 'Renforcement de la sécurité';

/** Empreinte calculée par GVV lui-même */
function empreinte(motDePasse) {
  const racine = path.resolve(__dirname, '../..');
  const code = "require $argv[1] . '/application/libraries/Mot_de_passe.php';"
    + ' echo Mot_de_passe::hacher($argv[2]);';
  return execFileSync('php', ['-r', code, racine, motDePasse], { encoding: 'utf8' }).trim();
}

async function supprimer(db) {
  await db.execute('DELETE FROM acceptance_items WHERE target_user_login = ?', [VISE]);
  for (const username of [VISE, AUTRE]) {
    const [rows] = await db.execute('SELECT id FROM users WHERE username = ?', [username]);
    for (const { id } of rows) {
      await db.execute('DELETE FROM user_roles_per_section WHERE user_id = ?', [id]);
      await db.execute('DELETE FROM user_autologin WHERE user_id = ?', [id]);
      await db.execute('DELETE FROM user_profile WHERE user_id = ?', [id]);
      await db.execute('DELETE FROM users WHERE id = ?', [id]);
    }
    await db.execute('DELETE FROM membres WHERE mlogin = ?', [username]);
  }
}

async function login(page, username, motDePasse) {
  await page.goto('/auth/logout');
  await page.goto('/auth/login');
  await page.fill('input[name="username"]', username);
  await page.fill('input[name="password"]', motDePasse);
  // Toutes les sections : l'administrateur n'est pas limité à l'une d'elles
  if (username === 'testadmin') {
    await page.evaluate(() => {
      document.querySelector('select[name="section"]').add(new Option('Toutes', '0', true, true));
    });
  }
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

async function changer(page, nouveau) {
  await page.fill('#old_password', ACTUEL);
  await page.fill('#new_password', nouveau);
  await page.fill('#confirm_new_password', nouveau);
  await page.click('input[name="change"]');
  await page.waitForLoadState('networkidle');
}

test.describe('Changement de mot de passe exigé', () => {
  // Chaque test part de l'état laissé par le précédent
  test.describe.configure({ mode: 'serial' });

  let db;

  test.beforeAll(async () => {
    db = await mysql.createConnection(DB_CONFIG);
    await supprimer(db);
    for (const username of [VISE, AUTRE]) {
      await db.execute(
        "INSERT INTO membres (mlogin, mnom, mprenom, memail) VALUES (?, 'Essai', 'Renouvellement', ?)",
        [username, `${username}@example.org`]);
      const [r] = await db.execute(
        "INSERT INTO users (username, password, email, last_ip) VALUES (?, ?, ?, '127.0.0.1')",
        [username, empreinte(ACTUEL), `${username}@example.org`]);
      await db.execute(
        `INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
         SELECT ?, t.id, (SELECT MIN(id) FROM sections WHERE id > 0), NOW()
           FROM types_roles t WHERE t.nom = 'user'`, [r.insertId]);
    }
    await db.execute(
      `INSERT INTO acceptance_items (title, category, mandatory_level, target_user_login, created_by, created_at)
       VALUES ('Document du test de renouvellement', 'document', 'mandatory_hard', ?, 'testadmin', NOW())`, [VISE]);
  });

  test.afterAll(async () => {
    await supprimer(db);
    await db.end();
  });

  /**
   * Scénario: L'administrateur exige un changement depuis la liste des utilisateurs
   *   Étant donné un administrateur du club sur la liste des utilisateurs
   *   Quand il ouvre le renouvellement, choisit un membre et son propre compte et vérifie
   *   Alors les deux comptes sont affichés et il est averti que le sien en fait partie
   *   Quand il modifie sa sélection, puis décoche son propre compte
   *   Alors l'avertissement disparaît et le nombre de comptes diminue
   *   Quand il décoche tout puis confirme
   *   Alors un message lui demande de cocher un compte
   *   Quand il coche seulement le membre et confirme
   *   Alors un message confirme la demande, qui figure dans les demandes en attente avec son motif
   */
  test('administrator requires a password change', async ({ page }) => {
    await login(page, 'testadmin', 'password');
    await page.goto('/backend/users');
    await page.click('#renouvellement_mots_de_passe');

    const [ids] = await db.execute(
      "SELECT id, username FROM users WHERE username IN (?, 'testadmin')", [VISE]);
    const id = (nom) => String(ids.find((u) => u.username === nom).id);
    await page.selectOption('#utilisateurs', [id(VISE), id('testadmin')]);
    await page.fill('#motif', MOTIF);
    await page.click('#verifier');
    await expect(page.locator('#comptes tbody tr')).toHaveCount(2);
    await expect(page.locator('#votre_compte')).toBeVisible();

    await page.click('#modifier');
    await expect(page.locator('#motif')).toHaveValue(MOTIF);
    await expect(page.locator('#prevenir')).not.toBeChecked();
    await page.click('#verifier');
    await expect(page.locator('#confirmer')).toContainText('(2)');
    const ligneCompte = (nom) => page.locator(`#comptes tbody [value="${id(nom)}"]`);
    await ligneCompte('testadmin').uncheck();
    await expect(page.locator('#votre_compte')).toBeHidden();
    await expect(page.locator('#confirmer')).toContainText('(1)');
    await expect(page.locator('#tout')).not.toBeChecked();

    await page.locator('#tout').check();
    await expect(page.locator('#confirmer')).toContainText('(2)');
    await page.locator('#tout').uncheck();
    await expect(page.locator('#confirmer')).toContainText('(0)');
    await page.click('#confirmer');
    await expect(page.locator('.alert-danger')).toContainText('Cochez au moins un compte');

    await ligneCompte(VISE).check();
    await page.click('#confirmer');
    await expect(page.locator('.alert-success')).toContainText('exigé de 1 utilisateur');
    const ligne = page.locator('#demandes tbody tr', { hasText: VISE });
    await expect(ligne).toContainText(MOTIF);
    await expect(ligne).toContainText('testadmin');
  });

  /**
   * Scénario: Un administrateur à la place du membre n'est pas gêné
   *   Étant donné un membre qui doit changer son mot de passe
   *   Quand un administrateur prend sa place pour l'aider
   *   Alors le changement ne lui est pas demandé
   *   Et il reste exigé du membre
   */
  test('administrator acting as the member is not blocked', async ({ page }) => {
    await login(page, 'testadmin', 'password');
    await page.goto('/login_as');
    await page.evaluate((nom) => {
      const f = document.querySelector('form[action*="login_as/switch_to"]');
      const c = f.querySelector('[name="username"]');
      if (c.tagName === 'SELECT') c.add(new Option(nom, nom, true, true)); else c.value = nom;
      f.submit();
    }, VISE);
    await page.waitForLoadState('networkidle');
    await expect(page).not.toHaveURL(/change_password|login_as/);
    await page.goto('/auth/change_password');
    await expect(page.locator('#old_password')).toBeVisible();
    await expect(page.locator('#changement_exige')).toHaveCount(0);

    const [rows] = await db.execute(
      `SELECT r.id FROM password_renewals r JOIN users u ON u.id = r.user_id
        WHERE u.username = ? AND r.completed_at IS NULL AND r.cancelled_at IS NULL`, [VISE]);
    expect(rows).toHaveLength(1);
  });

  /**
   * Scénario: Le membre visé change son mot de passe avant toute autre chose
   *   Étant donné un membre qui doit changer son mot de passe et accepter un document obligatoire
   *   Et qui est aussi connecté dans un second navigateur
   *   Quand il ouvre le calendrier, les réservations ou son espace
   *   Alors il est ramené au changement de mot de passe, qui passe avant le document
   *   Quand il choisit un nouveau mot de passe
   *   Alors la première page demandée lui est proposée
   *   Et le second navigateur est déconnecté avec une explication
   */
  test('targeted member changes the password first', async ({ page, browser }) => {
    const second = await browser.newContext();
    try {
      const autrePage = await second.newPage();
      await login(autrePage, VISE, ACTUEL);
      await expect(autrePage).toHaveURL(/auth\/change_password/);

      await login(page, VISE, ACTUEL);
      await expect(page).toHaveURL(/auth\/change_password/);
      await expect(page.locator('#changement_exige')).toContainText(MOTIF);
      for (const adresse of ['/calendar', '/reservations', '/welcome']) {
        await page.goto(adresse);
        await expect(page, adresse).toHaveURL(/auth\/change_password/);
      }

      await changer(page, 'Vacances2026!');
      await expect(page.locator('.alert-danger')).toContainText('trop facile à deviner');
      await expect(page.locator('#changement_exige')).toBeVisible();

      await changer(page, NOUVEAU);
      await expect(page.locator('.alert-success')).toContainText('a été changé');
      await page.click('#mdp_continuer');
      // Le document obligatoire vient ensuite
      await expect(page).toHaveURL(/acceptance/);

      await autrePage.goto('/welcome');
      await expect(autrePage).toHaveURL(/auth\/login/);
      await expect(autrePage.locator('.error')).toContainText('cette session est fermée');
    } finally {
      await second.close();
    }
  });

  /**
   * Scénario: Un membre non visé n'est pas gêné
   *   Étant donné un membre à qui aucun changement n'est demandé
   *   Quand il se connecte et ouvre une page
   *   Alors elle s'affiche sans changement de mot de passe
   */
  test('other members are not affected', async ({ page }) => {
    await login(page, AUTRE, ACTUEL);
    await page.goto('/reservations');
    await expect(page).not.toHaveURL(/change_password/);
  });
});
