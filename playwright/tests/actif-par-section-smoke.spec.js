/**
 * Smoke test — Actif par section (migration membres.actif → user_roles_per_section)
 *
 * Vérifie que le sélecteur de pilote du formulaire de vol planeur affiche uniquement
 * les membres ayant le rôle 'user' dans la section active, et pas les membres sans ce rôle.
 *
 * Test user: testplanchiste (rôles planchiste + user, section Planeur id=1,
 * ou première section du club quand il n'a pas de section Planeur)
 *
 * Assertions clés, sur deux membres créés par le test :
 * - membres.actif=0 MAIS rôle 'user' dans la section → DOIT apparaître
 *   (preuve que le filtre utilise les rôles, pas membres.actif)
 * - aucun rôle 'user' dans la section → NE DOIT PAS apparaître
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/actif-par-section-smoke.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { sectionOuPremiere } = require('./helpers/clubDonnees');

// Section Planeur (1) quand le club l'a, sinon sa première section
const PLANCHISTE = { username: 'testplanchiste', password: 'password', section: null };

// Deux membres créés par le test, chacun avec un compte client dans la section :
// l'un désactivé sur sa fiche mais actif dans la section (doit apparaître),
// l'autre actif sur sa fiche mais sans activité dans la section (ne doit pas)
const SUFFIXE = String(Date.now()).slice(-5) + String(process.pid).slice(-2);
const ACTIVE_BY_ROLE_ONLY = `pwactif${SUFFIXE}`;
const INACTIVE_IN_SECTION = `pwinact${SUFFIXE}`;
const MEMBRES = [ACTIVE_BY_ROLE_ONLY, INACTIVE_IN_SECTION];

async function retirerMembres(db) {
    const [users] = await db.query('SELECT id FROM users WHERE username IN (?)', [MEMBRES]);
    if (users.length) {
        await db.query('DELETE FROM user_roles_per_section WHERE user_id IN (?)',
            [users.map((u) => u.id)]);
        await db.query('DELETE FROM users WHERE id IN (?)', [users.map((u) => u.id)]);
    }
    await db.query("DELETE FROM comptes WHERE codec = '411' AND pilote IN (?)", [MEMBRES]);
    await db.query('DELETE FROM membres WHERE mlogin IN (?)', [MEMBRES]);
}

test.describe('Actif par section — smoke tests sélecteur pilote', () => {
    // Un seul jeu de membres de test pour tout le fichier
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(async () => {
        PLANCHISTE.section = String(await sectionOuPremiere(1));
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            for (const [login, actif] of [[ACTIVE_BY_ROLE_ONLY, 0], [INACTIVE_IN_SECTION, 1]]) {
                await db.query(
                    `INSERT INTO membres (mlogin, mnom, mprenom, mnumero, ext, actif)
                     VALUES (?, 'Zzpw', ?, 0, 0, ?)`, [login, login, actif]);
                await db.query(
                    `INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit,
                                          club, saisie_par)
                     VALUES (?, ?, 'Compte client du test', '411', 1, 0, 0, ?, 'testadmin')`,
                    [`(411) ${login}`, login, PLANCHISTE.section]);
                await db.query(
                    `INSERT INTO users (username, password, email, last_ip)
                     VALUES (?, 'x', ?, '127.0.0.1')`, [login, `${login}@example.invalid`]);
            }
            await db.query(
                `INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id)
                 SELECT u.id, tr.id, ? FROM users u, types_roles tr
                 WHERE u.username = ? AND tr.nom = 'user'`,
                [PLANCHISTE.section, ACTIVE_BY_ROLE_ONLY]);
        } catch (e) {
            await retirerMembres(db);
            throw e;
        } finally {
            await db.end();
        }
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            await retirerMembres(db);
        } finally {
            await db.end();
        }
    });

    test.beforeEach(async ({ page }) => {
        const loginPage = new LoginPage(page);
        await loginPage.open();
        await loginPage.login(PLANCHISTE.username, PLANCHISTE.password, PLANCHISTE.section);
    });

    /**
     * @feature Membres
     * Scénario: Le planchiste ouvre la saisie d'un vol planeur
     *   Étant donné un planchiste connecté dans sa section
     *   Quand il ouvre la saisie d'un vol planeur
     *   Alors le formulaire s'affiche sans erreur
     */
    test('le formulaire de vol planeur est accessible sans erreur', async ({ page }) => {
        await page.goto('/index.php/vols_planeur/create');
        await page.waitForLoadState('networkidle');

        const body = await page.locator('body').textContent();
        expect(body).not.toContain('A PHP Error was encountered');
        expect(body).not.toContain('404 Not Found');
    });

    /**
     * @feature Membres
     * Scénario: La liste des pilotes propose les pilotes de la section
     *   Étant donné un planchiste connecté dans sa section
     *   Quand il ouvre la saisie d'un vol planeur
     *   Alors la liste des pilotes contient au moins un pilote
     */
    test('le sélecteur de pilote est présent et contient au moins un pilote', async ({ page }) => {
        await page.goto('/index.php/vols_planeur/create');
        await page.waitForLoadState('networkidle');

        const pilotSelect = page.locator('select[name="vppilid"]');
        await expect(pilotSelect).toBeVisible({ timeout: 5000 });

        const options = await pilotSelect.locator('option').all();
        expect(options.length).toBeGreaterThan(1);
    });

    /**
     * @feature Membres
     * Scénario: Un membre actif dans la section est proposé même désactivé sur sa fiche
     *   Étant donné un membre désactivé sur sa fiche mais actif dans la section
     *   Quand le planchiste ouvre la saisie d'un vol planeur
     *   Alors ce membre est proposé comme pilote
     */
    test('un membre avec membres.actif=0 mais rôle user apparaît dans le sélecteur', async ({ page }) => {
        await page.goto('/index.php/vols_planeur/create');
        await page.waitForLoadState('networkidle');

        const pilotSelect = page.locator('select[name="vppilid"]');
        await expect(pilotSelect).toBeVisible({ timeout: 5000 });

        // Désactivé sur sa fiche mais actif dans la section — doit apparaître
        const option = pilotSelect.locator(`option[value="${ACTIVE_BY_ROLE_ONLY}"]`);
        await expect(option).toBeAttached({ timeout: 3000 });
    });

    /**
     * @feature Membres
     * Scénario: Un membre sans activité dans la section n'est pas proposé
     *   Étant donné un membre qui a un compte dans la section mais n'y est pas actif
     *   Quand le planchiste ouvre la saisie d'un vol planeur
     *   Alors ce membre n'est pas proposé comme pilote
     */
    test('un membre sans rôle user dans la section n\'apparaît pas dans le sélecteur', async ({ page }) => {
        await page.goto('/index.php/vols_planeur/create');
        await page.waitForLoadState('networkidle');

        const pilotSelect = page.locator('select[name="vppilid"]');
        await expect(pilotSelect).toBeVisible({ timeout: 5000 });

        // Sans activité dans la section — ne doit pas apparaître
        const option = pilotSelect.locator(`option[value="${INACTIVE_IN_SECTION}"]`);
        await expect(option).not.toBeAttached();
    });

    /**
     * @feature Membres
     * Scénario: La saisie d'un vol fonctionne en vue toutes sections
     *   Étant donné un planchiste qui affiche toutes les sections
     *   Quand il ouvre la saisie d'un vol planeur
     *   Alors la liste des pilotes s'affiche et n'est pas vide
     */
    test('en mode toutes sections le sélecteur fonctionne sans erreur', async ({ page }) => {
        // Passer en mode toutes sections
        await page.goto('/index.php/auth/set_section/0');
        await page.waitForLoadState('networkidle');

        await page.goto('/index.php/vols_planeur/create');
        await page.waitForLoadState('networkidle');

        const body = await page.locator('body').textContent();
        expect(body).not.toContain('A PHP Error was encountered');

        const pilotSelect = page.locator('select[name="vppilid"]');
        await expect(pilotSelect).toBeVisible({ timeout: 5000 });

        const options = await pilotSelect.locator('option').all();
        expect(options.length).toBeGreaterThan(1);
    });
});
