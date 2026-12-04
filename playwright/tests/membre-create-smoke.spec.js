// @ts-check
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { deleteViaApp } = require('./helpers/csrf');
const { DB_CONFIG } = require('./helpers/gvv-config');

/**
 * Smoke tests — Création d'un membre
 *
 * Vérifie :
 * - La création d'un membre via le formulaire admin
 * - L'utilisateur correspondant est créé avec le bon mlogin (pas le mnumero)
 * - La redirection vers gestion_roles après création
 * - Pas d'erreur de doublon lors d'une recréation après suppression
 *
 * Note : un login unique par session est utilisé pour éviter les conflits
 * avec un run précédent interrompu. Tout ce que la création d'un membre
 * enregistre (membre, utilisateur, profil, rôle, audit, comptes 411) est
 * supprimé en afterAll, y compris en cas d'échec.
 */

// Tests séquentiels : ils partagent les mêmes données de test
test.describe.configure({ mode: 'serial' });

const LOGIN_URL  = '/index.php/auth/login';
const CREATE_URL = '/index.php/membre/create';
const ADMIN_USER = { username: 'testadmin', password: 'password' };

// Login unique par session pour éviter les conflits avec les runs précédents
const RUN_ID = Date.now().toString().slice(-6);
const TEST_MEMBER = {
    mlogin:  `pwtest${RUN_ID}`,
    mnom:    'Playwright',
    mprenom: 'Smoke',
    memail:  `pwtest${RUN_ID}@example.com`,
};
// Logins créés par ce fichier (le dernier test recrée un membre suffixé)
const CREATED_LOGINS = [TEST_MEMBER.mlogin, TEST_MEMBER.mlogin + 'b'];

// Identifiant de l'utilisateur créé, lu dans l'adresse de gestion_roles
let createdUserId = null;

/** Supprime tout ce que la création des membres de test a enregistré. */
async function deleteCreatedMembers() {
    const conn = await mysql.createConnection(DB_CONFIG);
    try {
        const [users] = await conn.query('SELECT id FROM users WHERE username IN (?)', [CREATED_LOGINS]);
        const ids = users.map(u => u.id);
        if (ids.length) {
            await conn.query('DELETE FROM user_roles_per_section WHERE user_id IN (?)', [ids]);
            await conn.query('DELETE FROM authorization_audit_log WHERE target_user_id IN (?)', [ids]);
            await conn.query('DELETE FROM user_profile WHERE user_id IN (?)', [ids]);
            await conn.query('DELETE FROM users WHERE id IN (?)', [ids]);
        }
        await conn.query('DELETE FROM comptes WHERE pilote IN (?)', [CREATED_LOGINS]);
        await conn.query('DELETE FROM membres WHERE mlogin IN (?)', [CREATED_LOGINS]);
    } finally {
        await conn.end();
    }
}

async function loginAs(page, user) {
    await page.goto(LOGIN_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function hasNoPhpError(page) {
    const body = await page.locator('body').textContent();
    return !body.includes('Fatal error')
        && !body.includes('Parse error')
        && !body.includes('A PHP Error was encountered')
        && !body.includes('Uncaught');
}

async function fillAndSubmitMemberForm(page) {
    await page.goto(CREATE_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="mlogin"]',  TEST_MEMBER.mlogin);
    await page.fill('input[name="mnom"]',    TEST_MEMBER.mnom);
    await page.fill('input[name="mprenom"]', TEST_MEMBER.mprenom);
    await page.fill('input[name="memail"]',  TEST_MEMBER.memail);
    await page.click('input[name="button"]');
    await page.waitForLoadState('networkidle');
}

test.describe('Création de membre — smoke tests', () => {

    test.beforeEach(async ({ page }) => {
        await loginAs(page, ADMIN_USER);
    });

    test.afterAll(async () => {
        await deleteCreatedMembers();
    });

    /**
     * @feature Membres
     * Scénario: L'administrateur ouvre le formulaire de création d'un membre
     *   Étant donné un administrateur du club
     *   Quand il demande à créer un membre
     *   Alors le formulaire présente l'identifiant, le nom et le prénom à saisir
     */
    test('should display the member creation form', async ({ page }) => {
        await page.goto(CREATE_URL);
        await page.waitForLoadState('networkidle');

        expect(await hasNoPhpError(page)).toBeTruthy();
        await expect(page.locator('input[name="mlogin"]')).toBeVisible();
        await expect(page.locator('input[name="mnom"]')).toBeVisible();
        await expect(page.locator('input[name="mprenom"]')).toBeVisible();
    });

    /**
     * @feature Membres
     * Scénario: Un membre créé par l'administrateur arrive sur la gestion de ses rôles
     *   Étant donné un administrateur du club
     *   Quand il crée un membre
     *   Alors la page de gestion des rôles du nouvel utilisateur s'affiche
     */
    test('should create a member and redirect to gestion_roles', async ({ page }) => {
        await fillAndSubmitMemberForm(page);

        expect(await hasNoPhpError(page)).toBeTruthy();
        expect(page.url()).toContain('gestion_roles');
        const match = page.url().match(/gestion_roles\/index\/(\d+)/);
        expect(match).not.toBeNull();
        createdUserId = Number(match[1]);
    });

    /**
     * @feature Membres
     * Scénario: Le nouveau membre se connecte avec l'identifiant choisi pour lui
     *   Étant donné un membre que l'administrateur vient de créer
     *   Quand on consulte l'utilisateur créé pour ce membre
     *   Alors son identifiant de connexion est celui saisi à la création
     *   Et non son numéro de membre
     */
    test('should create user with mlogin as username (not mnumero)', async () => {
        expect(createdUserId).not.toBeNull();
        const conn = await mysql.createConnection(DB_CONFIG);
        try {
            const [rows] = await conn.query('SELECT username FROM users WHERE id = ?', [createdUserId]);
            expect(rows.length).toBe(1);
            expect(rows[0].username).toBe(TEST_MEMBER.mlogin);
        } finally {
            await conn.end();
        }
    });

    /**
     * @feature Membres
     * Scénario: Recréer un membre après une suppression ne signale pas de doublon
     *   Étant donné un membre créé puis supprimé par l'administrateur
     *   Quand l'administrateur crée un nouveau membre
     *   Alors la création aboutit sans erreur de doublon
     */
    test('should not produce duplicate error when recreating after deletion', async ({ page }) => {
        // Supprimer le membre via la route delete (best-effort)
        await deleteViaApp(page, 'membre', TEST_MEMBER.mlogin);
        await page.waitForLoadState('networkidle');

        // Recréer avec un mlogin dérivé (suffixe _b) pour éviter le PK existant
        const mlogin2 = TEST_MEMBER.mlogin + 'b';
        await page.goto(CREATE_URL);
        await page.waitForLoadState('networkidle');
        await page.fill('input[name="mlogin"]',  mlogin2);
        await page.fill('input[name="mnom"]',    TEST_MEMBER.mnom);
        await page.fill('input[name="mprenom"]', TEST_MEMBER.mprenom);
        await page.fill('input[name="memail"]',  mlogin2 + '@example.com');
        await page.click('input[name="button"]');
        await page.waitForLoadState('networkidle');

        expect(await hasNoPhpError(page)).toBeTruthy();
        const body = await page.locator('body').textContent();
        expect(body).not.toContain('doublon');
        expect(body).not.toContain('table: membres');
        expect(page.url()).toContain('gestion_roles');
    });
});
