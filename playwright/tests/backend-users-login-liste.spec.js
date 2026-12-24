/**
 * Liste des utilisateurs : comptes jamais connectés et comptes exclus.
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/backend-users-login-liste.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

// Unique par processus : les tests du fichier peuvent tourner en parallèle
const PREFIX = `zzliste${process.pid}x${Date.now() % 100000}`;
const NEVER = `${PREFIX}a`;
const OLD = `${PREFIX}b`;
const RECENT = `${PREFIX}c`;

async function cleanup(conn) {
  await conn.query('DELETE FROM users WHERE username IN (?)',
    [[NEVER, OLD, RECENT]]);
}

// Liste des utilisateurs, réduite aux trois comptes du test
async function openList(page) {
  await page.goto('/index.php/auth/login');
  await page.fill('input[name="username"]', 'testadmin');
  await page.fill('input[name="password"]', 'password');
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('domcontentloaded');

  await page.goto('/index.php/backend/users');
  // Le filtre du tableau réagit aux touches, pas à fill()
  await page.locator('.dataTables_filter input').pressSequentially(PREFIX);
  const rows = page.locator('table.dataTable tbody tr');
  await expect(rows).toHaveCount(3);
  return rows;
}

test.describe('Liste des utilisateurs', () => {
  let conn;

  test.beforeAll(async () => {
    conn = await mysql.createConnection(DB_CONFIG);
    await cleanup(conn);
    const accounts = [[NEVER, null], [OLD, '2012-02-08 09:40:25'],
      [RECENT, '2025-04-16 14:34:44']];
    for (const [name, lastLogin] of accounts) {
      // Sans dernière connexion, la valeur par défaut de la base s'applique.
      // Le mot de passe '!' ne correspond à aucune saisie.
      const row = { username: name, password: '!', last_ip: '127.0.0.1',
        email: `${name}@example.com`, created: '2011-06-19 18:46:00' };
      if (name === OLD) row.banned = 1;
      if (lastLogin) row.last_login = lastLogin;
      await conn.query('INSERT INTO users SET ?', row);
    }
  });

  test.afterAll(async () => {
    if (!conn) return;
    try {
      await cleanup(conn);
    } finally {
      await conn.end();
    }
  });

  /**
   * @feature Authentification et autorisations
   * Scénario: Un compte jamais utilisé est signalé comme tel
   *   Étant donné un compte qui ne s'est jamais connecté
   *   Et deux comptes qui se sont connectés à des dates différentes
   *   Quand l'administrateur consulte la liste des utilisateurs
   *   Alors la dernière connexion du premier compte est « Jamais »
   *   Et les autres comptes affichent la date de leur dernière connexion
   *   Et le tri par dernière connexion place « Jamais » avant la plus ancienne
   */
  test('never connected account shows Jamais and sorts first', async ({ page }) => {
    const rows = await openList(page);

    const loginOf = (name) => rows.filter({ hasText: name })
      .locator('td').nth(5);
    // innerText : seul le texte visible compte
    await expect(loginOf(NEVER)).toHaveText('Jamais', { useInnerText: true });
    await expect(loginOf(OLD)).toHaveText('2012-02-08', { useInnerText: true });
    await expect(loginOf(RECENT))
      .toHaveText('2025-04-16', { useInnerText: true });

    const names = () => rows.locator('td:nth-child(2)').allInnerTexts();
    const header = page.locator('table.dataTable thead th').nth(5);
    await header.click();
    await expect.poll(names).toEqual([NEVER, OLD, RECENT]);
    await header.click();
    await expect.poll(names).toEqual([RECENT, OLD, NEVER]);
  });

  /**
   * @feature Authentification et autorisations
   * Scénario: Un compte exclu est reconnaissable dans la liste
   *   Étant donné un compte exclu et un compte autorisé
   *   Quand l'administrateur consulte la liste des utilisateurs
   *   Alors la colonne « Exclu » indique « Oui » pour le compte exclu
   *   Et elle indique « Non » pour le compte autorisé
   */
  test('banned account shows Oui', async ({ page }) => {
    const rows = await openList(page);
    const bannedOf = (name) => rows.filter({ hasText: name })
      .locator('td').nth(3);
    await expect(bannedOf(OLD)).toHaveText('Oui');
    await expect(bannedOf(RECENT)).toHaveText('Non');
  });
});
