/**
 * Page des membres d'un rôle : retrait d'un rôle global depuis la liste.
 * Le test crée son compte et le supprime avec ses attributions.
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/authorization-role-members-smoke.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const LOGIN = `pwrole${Date.now()}${process.pid}`;
let db;
let userId;
let roleId;

test.beforeAll(async () => {
    db = await mysql.createConnection(DB_CONFIG);
    const [[role]] = await db.query("SELECT id FROM types_roles WHERE nom = 'backup_db'");
    roleId = role.id;
    const [user] = await db.query(
        `INSERT INTO users (username, password, email, last_ip)
         VALUES (?, 'x', ?, '127.0.0.1')`, [LOGIN, `${LOGIN}@example.invalid`]);
    userId = user.insertId;
});

test.afterAll(async () => {
    try {
        if (userId) {
            await db.query('DELETE FROM authorization_audit_log WHERE target_user_id = ?', [userId]);
            await db.query('DELETE FROM user_roles_per_section WHERE user_id = ?', [userId]);
            await db.query('DELETE FROM users WHERE id = ?', [userId]);
        }
    } finally {
        await db.end();
    }
});

/**
 * @feature Authentification et autorisations
 * Scénario: Un rôle valable pour tout le club s'ajoute et se retire après confirmation
 *   Étant donné un administrateur du club devant les titulaires d'un rôle valable pour tout le club
 *   Quand il y ajoute une personne
 *   Alors elle figure dans la liste
 *   Quand il demande son retrait puis renonce à le confirmer
 *   Alors elle y figure toujours
 *   Quand il demande son retrait et le confirme
 *   Alors un message annonce que le rôle est retiré
 *   Et elle n'y figure plus
 */
test('a global role is added, then removed after confirmation', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login('testadmin', 'password');

    await page.goto(`/index.php/authorization/role_members/${roleId}`);
    const row = page.locator(`#membersTable tr[data-user-id="${userId}"]`);
    await expect(row).toHaveCount(0);

    await page.locator('#selectUser').selectOption(String(userId), { force: true });
    await page.locator('#btnAddMember').click();
    await page.waitForLoadState('load');
    await page.locator('#membersTable_filter input').fill(LOGIN);
    await expect(row).toBeVisible();

    let question = '';
    page.once('dialog', async (d) => { question = d.message(); await d.dismiss(); });
    await row.locator('.btn-remove-member').click();
    expect(question).toContain(LOGIN);
    await expect(row).toBeVisible();

    page.once('dialog', (d) => d.accept());
    await row.locator('.btn-remove-member').click();
    await expect(page.locator('#alertBox .alert-success')).toContainText('Rôle retiré');
    await expect(row).toHaveCount(0);
});
