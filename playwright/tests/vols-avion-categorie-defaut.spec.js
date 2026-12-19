/**
 * @feature Saisie des vols
 *
 * Catégorie d'un vol avion saisi par un pilote qui n'a droit qu'à quelques
 * catégories (auto-planchiste) : la catégorie est présélectionnée, et un
 * oubli est signalé clairement au lieu d'une erreur de base de données.
 *
 * Le pilote de test reçoit temporairement les rôles d'un auto-planchiste de
 * la section ULM ; ils lui sont retirés après le test. Aucun vol n'est créé.
 *
 * Usage:
 *   npx playwright test tests/vols-avion-categorie-defaut.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const NOTE = 'test playwright vols-avion-categorie-defaut';
let db;
let userId;

test.describe.configure({ mode: 'serial' });

test.describe('Vols avion : catégorie par défaut', () => {

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
        const [[u]] = await db.query("SELECT id FROM users WHERE username = 'testuser'");
        const [[ulm]] = await db.query("SELECT id FROM sections WHERE nom = 'ULM'");
        test.skip(!u || !ulm, 'pilote de test ou section ULM absents');
        userId = u.id;
        await db.query(
            'INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, notes)'
            + " SELECT ?, id, ?, ? FROM types_roles WHERE nom IN ('user', 'auto_planchiste')",
            [userId, ulm.id, NOTE]);
    });

    test.afterAll(async () => {
        if (db) {
            await db.query('DELETE FROM user_roles_per_section WHERE user_id = ? AND notes = ?',
                [userId, NOTE]);
            await db.end();
        }
    });

    async function ouvrirSaisie(page) {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testuser', 'password', '2');
        await page.goto('/index.php/vols_avion/create');
    }

    /**
     * Scénario: La catégorie du vol est présélectionnée pour un auto-planchiste
     *   Étant donné un pilote qui saisit lui-même ses vols, sans autre rôle
     *   Quand il ouvre la saisie d'un nouveau vol avion
     *   Alors seules les catégories auxquelles il a droit lui sont proposées
     *   Et la catégorie standard est déjà choisie
     */
    test('standard category is preselected', async ({ page }) => {
        await ouvrirSaisie(page);

        await expect(page.locator('input[name=vacategorie]')).toHaveCount(3);
        await expect(page.locator('input[name=vacategorie][value="0"]')).toBeChecked();
        await page.goto('/index.php/auth/logout');
    });

    /**
     * Scénario: Un vol sans catégorie est signalé clairement
     *   Étant donné un pilote qui saisit lui-même ses vols
     *   Quand il enregistre un vol sans catégorie
     *   Alors le formulaire lui demande la catégorie
     *   Et aucune erreur de base de données ne lui est montrée
     */
    test('missing category gets an explicit message', async ({ page }) => {
        await ouvrirSaisie(page);

        await page.evaluate(() => document.querySelectorAll('input[name=vacategorie]')
            .forEach(r => { r.checked = false; }));
        await page.locator('form[name=saisie] [type=submit]').first().click();

        await expect(page.locator('body')).toContainText(/Type de vol.*requis/);
        await expect(page.locator('body')).not.toContainText("doesn't have a default value");
        await expect(page.locator('input[name=vacategorie]').first()).toBeVisible();
        await page.goto('/index.php/auth/logout');
    });
});
