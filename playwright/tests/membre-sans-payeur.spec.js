/**
 * @feature Membres
 *
 * Fiche membre sans membre payeur : le champ n'est plus proposé, et la fiche
 * s'enregistre normalement.
 *
 * Le membre de test est copié d'asterix au début et supprimé à la fin.
 *
 * Usage :
 *   npx playwright test tests/membre-sans-payeur.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const TEMPLATE_MEMBER = 'asterix';
const MEMBER = `zzpwnp${Date.now() % 100000}`;

test.describe('Fiche membre : plus de membre payeur', () => {
    let db;
    let fixture;

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
        const [rows] = await db.query('SELECT * FROM membres WHERE mlogin = ?', [TEMPLATE_MEMBER]);
        if (rows[0]) {
            fixture = { ...rows[0], mlogin: MEMBER, memail: null, username: null };
            delete fixture.mnumero;   // auto-increment, unique
            await db.query('INSERT INTO membres SET ?', [fixture]);
        }
    });

    test.afterAll(async () => {
        await db.query('DELETE FROM membres WHERE mlogin = ?', [MEMBER]);
        await db.end();
    });

    /**
     * Scénario: La fiche d'un membre ne propose plus de payeur
     *   Étant donné un administrateur qui modifie la fiche d'un membre
     *   Quand il ouvre la fiche
     *   Alors aucun autre membre ne peut y être désigné pour payer ses dépenses
     *   Et la fiche modifiée s'enregistre sans erreur
     */
    test('member form has no paying member and still saves', async ({ page }) => {
        test.skip(!fixture, `Membre modèle ${TEMPLATE_MEMBER} absent`);
        const login = new LoginPage(page);
        await login.open();
        await login.login('testadmin', 'password');

        await page.goto(`/index.php/membre/edit/${MEMBER}`);
        await expect(page.locator('body')).not.toContainText('Membre payeur');
        await expect(page.locator('[name="membre_payeur"]')).toHaveCount(0);

        await page.fill('input[name="ville"]', 'Abbeville PW');
        await page.click('input[name="button"]');
        await page.waitForLoadState('networkidle');
        await expect(page.locator('body')).not.toContainText('A PHP Error was encountered');
        await expect(page.locator('body')).not.toContainText('Unknown column');

        const [[row]] = await db.query('SELECT ville FROM membres WHERE mlogin = ?', [MEMBER]);
        expect(row.ville).toBe('Abbeville PW');
        await page.goto('/index.php/auth/logout');
    });
});
