/**
 * @feature Authentification et autorisations
 *
 * Renouvellement périodique des mots de passe, comptes inactifs et suivi dans
 * la liste des utilisateurs.
 *
 * Les comptes de test sont supprimés et le délai d'inactivité du club est
 * rétabli, y compris en cas d'échec. Le délai choisi est le plus long
 * possible, pour ne gêner aucun autre test. Aucun e-mail n'est envoyé.
 *
 * Usage :
 *   cd playwright
 *   npx playwright test tests/regles-mots-de-passe.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

const ANCIEN = `pwp_a_${Date.now()}`;
const INACTIF = `pwp_i_${Date.now()}`;
const MOT_DE_PASSE = 'tulipe marteau canal';
const CLE = 'password_inactivity_months';

/** Empreinte calculée par GVV lui-même */
function empreinte(motDePasse) {
  const racine = path.resolve(__dirname, '../..');
  const code = "require $argv[1] . '/application/libraries/Mot_de_passe.php';"
    + ' echo Mot_de_passe::hacher($argv[2]);';
  return execFileSync('php', ['-r', code, racine, motDePasse], { encoding: 'utf8' }).trim();
}

async function supprimer(db) {
  for (const username of [ANCIEN, INACTIF]) {
    const [rows] = await db.execute('SELECT id FROM users WHERE username = ?', [username]);
    for (const { id } of rows) {
      await db.execute('DELETE FROM user_roles_per_section WHERE user_id = ?', [id]);
      await db.execute('DELETE FROM user_autologin WHERE user_id = ?', [id]);
      await db.execute('DELETE FROM user_profile WHERE user_id = ?', [id]);
      await db.execute('DELETE FROM users WHERE id = ?', [id]);
    }
  }
}

async function login(page, username, motDePasse) {
  await page.goto('/auth/logout');
  await page.goto('/auth/login');
  await page.fill('input[name="username"]', username);
  await page.fill('input[name="password"]', motDePasse);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

test.describe('Renouvellement périodique et comptes inactifs', () => {
  test.describe.configure({ mode: 'serial' });

  let db;
  let reglage;
  const ids = {};

  test.beforeAll(async () => {
    db = await mysql.createConnection({ ...DB_CONFIG, dateStrings: true });
    [reglage] = await db.execute('SELECT * FROM configuration WHERE cle = ?', [CLE]);
    // Mot de passe de 13 mois ; compte sans connexion depuis 11 ans
    for (const [username, change, connexion] of [
      [ANCIEN, 'NOW() - INTERVAL 13 MONTH', 'NOW()'],
      [INACTIF, 'NULL', 'NOW() - INTERVAL 132 MONTH'],
    ]) {
      const [r] = await db.execute(
        `INSERT INTO users (username, password, email, last_ip, created, password_changed_at, last_login)
         VALUES (?, ?, ?, '127.0.0.1', NOW() - INTERVAL 140 MONTH, ${change}, ${connexion})`,
        [username, empreinte(MOT_DE_PASSE), `${username}@example.org`]);
      ids[username] = r.insertId;
      await db.execute(
        `INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, granted_at)
         SELECT ?, t.id, (SELECT MIN(id) FROM sections WHERE id > 0), NOW()
           FROM types_roles t WHERE t.nom = 'user'`, [r.insertId]);
    }
  });

  test.afterAll(async () => {
    try {
      await db.execute('DELETE FROM configuration WHERE cle = ?', [CLE]);
      for (const ligne of reglage) {
        await db.query('INSERT INTO configuration SET ?', ligne);
      }
      await supprimer(db);
    } finally {
      await db.end();
    }
  });

  /**
   * Scénario: L'administrateur impose une périodicité, puis l'arrête
   *   Étant donné un membre dont le mot de passe a 13 mois
   *   Quand l'administrateur lui impose un changement tous les 12 mois
   *   Alors le récapitulatif annonce qu'il devra le changer dès maintenant
   *   Et la règle confirmée figure parmi les règles en vigueur
   *   Quand le membre se connecte
   *   Alors il est ramené au changement de mot de passe, avec la durée et l'âge
   *   Quand l'administrateur arrête la règle
   *   Alors le membre navigue librement
   */
  test('administrator sets then stops a periodic renewal', async ({ page }) => {
    await login(page, 'testadmin', 'password');
    await page.goto('/renouvellement_mots_de_passe');
    await page.selectOption('#utilisateurs', [String(ids[ANCIEN])]);
    await page.check('#type_periodique');
    await page.fill('#mois', '12');
    await page.click('#verifier');
    await expect(page.locator('#comptes tbody tr')).toHaveCount(1);
    await expect(page.locator('#comptes tbody tr')).toContainText('Dès maintenant');
    await page.click('#confirmer');
    await expect(page.locator('.alert-success')).toContainText('tous les 12 mois');
    const regle = page.locator('#regles tbody tr', { hasText: ANCIEN });
    await expect(regle).toContainText('tous les 12 mois');

    await login(page, ANCIEN, MOT_DE_PASSE);
    await expect(page).toHaveURL(/change_password/);
    await expect(page.locator('#changement_exige')).toContainText('(13 mois)');

    await login(page, 'testadmin', 'password');
    await page.goto('/renouvellement_mots_de_passe');
    await regle.locator('[type="checkbox"]').check();
    await page.click('#arreter');
    await expect(page.locator('.alert-success')).toContainText('Règles arrêtées : 1');
    await expect(regle).toHaveCount(0);

    await login(page, ANCIEN, MOT_DE_PASSE);
    await page.goto('/reservations');
    await expect(page).not.toHaveURL(/change_password/);
  });

  /**
   * Scénario: L'administrateur invalide les comptes inactifs
   *   Étant donné un compte sans connexion depuis 11 ans
   *   Quand l'administrateur choisit un délai de 10 ans
   *   Alors ce compte figure parmi les comptes concernés
   *   Quand il active la règle
   *   Alors le titulaire est refusé avec un message qui propose « Mot de passe oublié »
   *   Quand il arrête la règle, même avec un délai non valable dans le champ
   *   Alors le titulaire se connecte de nouveau
   */
  test('administrator invalidates inactive accounts', async ({ page }) => {
    await login(page, 'testadmin', 'password');
    await page.goto('/renouvellement_mots_de_passe');
    await page.fill('#mois_inactivite', '120');
    await page.click('#voir_inactifs');
    await expect(page.locator('#comptes')).toContainText(INACTIF);
    await page.click('#confirmer');
    await expect(page.locator('#etat_inactivite')).toContainText('120 mois');

    await login(page, INACTIF, MOT_DE_PASSE);
    await expect(page).toHaveURL(/auth\/login/);
    await expect(page.locator('p.error')).toContainText('Mot de passe oublié');

    await login(page, 'testadmin', 'password');
    await page.goto('/renouvellement_mots_de_passe');
    await page.fill('#mois_inactivite', '2');
    await page.click('#arreter_inactivite');
    await expect(page.locator('#etat_inactivite')).toContainText('non activée');

    await login(page, INACTIF, MOT_DE_PASSE);
    await expect(page).not.toHaveURL(/auth\/login/);
  });

  /**
   * Scénario: L'administrateur retrouve les comptes dans un état donné
   *   Étant donné un membre à qui un changement est demandé et un autre à qui rien n'est demandé
   *   Quand l'administrateur filtre la liste des utilisateurs sur les changements exigés
   *   Alors le premier y figure avec l'auteur de la demande, pas le second
   */
  test('user list is filtered by state', async ({ page }) => {
    await db.execute(
      "INSERT INTO password_renewals (user_id, created_by) VALUES (?, 'testadmin')", [ids[ANCIEN]]);
    await login(page, 'testadmin', 'password');
    await page.goto('/backend/users');
    await page.click('#filtre_titre');
    await page.selectOption('#etat', 'exige');
    await page.click('button[name="filtrer"]');
    await expect(page.locator('#etat')).toHaveValue('exige');
    const recherche = page.locator('.dataTables_filter input');
    const lignes = page.locator('table.dataTable tbody tr');
    await recherche.clear();
    await recherche.pressSequentially(ANCIEN);
    await expect(lignes).toHaveCount(1);
    await expect(lignes).toContainText('Demandé par testadmin');
    await recherche.clear();
    await recherche.pressSequentially(INACTIF);
    await expect(page.locator('table.dataTable tbody')).not.toContainText(INACTIF);
  });
});
