/**
 * Goudurix Authorization Tests - New Authorization System
 *
 * Tests that the new code-based authorization system (v2.0) correctly
 * manages access for goudurix, a user with roles:
 *   - user in section Avion (3)
 *   - user in section Général (4)
 *
 * Additional mniveaux bit flags:
 *   - BIT_TRESORIER (8) - treasurer
 *
 * Access is decided by the roles held in each section.
 *
 * Compared to obelix:
 *   - Has tresorier access: compta/page, comptes/page, welcome/compta
 *   - Only in sections Avion + Général (no Planeur, no ULM)
 *   - Does NOT have planchiste role: stats pages remain denied
 *   - Does NOT have CA role: achats, terrains, rapports, licences, programmes denied
 *   - Does NOT have bureau role: configuration denied
 *   - Does NOT have admin role: admin pages denied
 *
 * Usage:
 *   npx playwright test tests/goudurix-authorization.spec.js --reporter=line
 *
 * @feature Authentification et autorisations
 */

const { test, expect } = require('@playwright/test');
const { sansSections } = require('./helpers/clubDonnees');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const GOUDURIX = { username: 'goudurix', password: 'password', section: '3' };

/**
 * Helper: login as goudurix and navigate to a route
 */
async function loginAndGoto(page, route, section) {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(GOUDURIX.username, GOUDURIX.password, section || GOUDURIX.section);
    await loginPage.goto(route);
    await page.waitForLoadState('domcontentloaded');
}

/**
 * Helper: check if access is granted (not on deny page, no error)
 * Note: Do NOT check for '403' as a substring - normal pages contain account numbers like "403xxx"
 */
async function expectAccessGranted(page, route) {
    const url = page.url();
    const content = await page.content();
    const denied = url.includes('/auth/deny') || url.includes('/auth/login')
        || content.includes('Accès non autorisé') || content.includes('Accès refusé')
        || content.includes('Accès réservé aux administrateurs');

    expect(denied, `Expected access GRANTED for ${route} but was denied (URL: ${url})`).toBeFalsy();
}

/**
 * Helper: check if access is denied (redirect to deny/login page or error message)
 */
async function expectAccessDenied(page, route) {
    const url = page.url();
    const content = await page.content();
    const denied = url.includes('/auth/deny') || url.includes('/auth/login')
        || content.includes('Accès non autorisé') || content.includes('Accès refusé')
        || content.includes('Accès réservé aux administrateurs')
        || content.includes('Mot de passe');

    expect(denied, `Expected access DENIED for ${route} but was granted (URL: ${url})`).toBeTruthy();
}

test.describe('Goudurix Authorization - New Auth System', () => {

    // ============================================================
    // ALLOWED ROUTES - goudurix has 'user' role (sections Avion + Général)
    // ============================================================
    test.describe('Allowed routes (role: user)', () => {

        /**
         * Scénario: Un trésorier peut ouvrir la page d'accueil
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la page d'accueil
         *   Alors l'accès lui est accordé
         */
        test('welcome dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            await expectAccessGranted(page, 'welcome');
        });

        /**
         * Scénario: Un trésorier peut ouvrir les vols planeur
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les vols planeur
         *   Alors l'accès lui est accordé
         */
        test('vols_planeur/page - flight log viewing', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/page');
            await expectAccessGranted(page, 'vols_planeur/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir la liste des membres
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la liste des membres
         *   Alors l'accès lui est accordé
         */
        test('membre/page - member list', async ({ page }) => {
            await loginAndGoto(page, 'membre/page');
            await expectAccessGranted(page, 'membre/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir la liste des planeurs
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la liste des planeurs
         *   Alors l'accès lui est accordé
         */
        test('planeur/page - glider fleet', async ({ page }) => {
            await loginAndGoto(page, 'planeur/page');
            await expectAccessGranted(page, 'planeur/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir la liste des avions
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la liste des avions
         *   Alors l'accès lui est accordé
         */
        test('avion/page - aircraft fleet', async ({ page }) => {
            await loginAndGoto(page, 'avion/page');
            await expectAccessGranted(page, 'avion/page');
        });

        // vols_planeur/statistic no longer requires the planchiste role since
        // commit a3ea57af ("accès au statistiques planeur") — open to any user.
        /**
         * Scénario: Un trésorier peut ouvrir les statistiques de vol planeur
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les statistiques de vol planeur
         *   Alors l'accès lui est accordé
         */
        test('vols_planeur/statistic - flight statistics', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/statistic', '3');
            await expectAccessGranted(page, 'vols_planeur/statistic');
        });

        /**
         * Scénario: Un trésorier peut ouvrir la liste des sections
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la liste des sections
         *   Alors l'accès lui est accordé
         */
        test('sections/page - sections list', async ({ page }) => {
            await loginAndGoto(page, 'sections/page');
            await expectAccessGranted(page, 'sections/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir les tarifs
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les tarifs
         *   Alors l'accès lui est accordé
         */
        test('tarifs/page - tariffs list', async ({ page }) => {
            await loginAndGoto(page, 'tarifs/page');
            await expectAccessGranted(page, 'tarifs/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir les vols avion
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les vols avion
         *   Alors l'accès lui est accordé
         */
        test('vols_avion/page - aircraft flights', async ({ page }) => {
            await loginAndGoto(page, 'vols_avion/page');
            await expectAccessGranted(page, 'vols_avion/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir les tickets
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les tickets
         *   Alors l'accès lui est accordé
         */
        test('tickets/page - flight tickets', async ({ page }) => {
            await loginAndGoto(page, 'tickets/page');
            await expectAccessGranted(page, 'tickets/page');
        });


        /**
         * Scénario: Un trésorier peut ouvrir les conditions de vol des pilotes
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les conditions de vol des pilotes
         *   Alors l'accès lui est accordé
         */
        test('alarmes - pilot conditions', async ({ page }) => {
            await loginAndGoto(page, 'alarmes');
            await expectAccessGranted(page, 'alarmes');
        });
    });

    // ============================================================
    // ALLOWED ROUTES - tresorier role (via BIT_TRESORIER mniveaux flag)
    // ============================================================
    test.describe('Allowed routes (role: tresorier)', () => {

        /**
         * Scénario: Un trésorier peut ouvrir le journal comptable
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre le journal comptable
         *   Alors l'accès lui est accordé
         */
        test('compta/page - accounting entries', async ({ page }) => {
            await loginAndGoto(page, 'compta/page');
            await expectAccessGranted(page, 'compta/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir le plan comptable
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre le plan comptable
         *   Alors l'accès lui est accordé
         */
        test('comptes/page - chart of accounts', async ({ page }) => {
            await loginAndGoto(page, 'comptes/page');
            await expectAccessGranted(page, 'comptes/page');
        });

        /**
         * Scénario: Un trésorier peut ouvrir l'espace comptable
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre l'espace comptable
         *   Alors l'accès lui est accordé
         */
        test('welcome/compta - accounting dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome/compta');
            await page.waitForTimeout(1000);
            await expectAccessGranted(page, 'welcome/compta');
        });

        /**
         * Scénario: Un trésorier voit la trésorerie sur la page d'accueil
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la page d'accueil
         *   Alors la trésorerie est présentée
         */
        test('dashboard shows Tresorerie section', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            const content = await page.content();
            expect(content, 'Expected "Trésorerie" section to be visible on dashboard for tresorier').toContain('Trésorerie');
        });

        /**
         * Scénario: Un trésorier voit la trésorerie depuis la section générale
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la page d'accueil de la section générale
         *   Alors la trésorerie est présentée
         */
        test('dashboard shows Tresorerie section when logged in with section Général (4)', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '4');
            const content = await page.content();
            expect(content, 'Expected "Trésorerie" visible on dashboard even from section 4').toContain('Trésorerie');
        });

        /**
         * Scénario: Un trésorier garde le menu comptable en section générale
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la page d'accueil de la section générale
         *   Alors le menu comptable est présent
         */
        test('accounting nav menu visible when logged in with section Général (4)', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '4');
            const content = await page.content();
            // The "Compta" nav item (gvv_menu_accounting) must appear for tresorier regardless of section
            expect(content, 'Expected accounting nav menu for tresorier in section 4').toContain('Compta');
        });
    });

    // ============================================================
    // SECTION SELECTOR - only authorized sections visible
    // Goudurix has roles in sections 3 (Avion) and 4 (Général) only.
    // The nav section selector must NOT show sections 1 (Planeur) or 2 (ULM).
    // ============================================================
    test.describe('Section selector - only authorized sections', () => {
        test.beforeAll(async () => {
            test.skip(...await sansSections('Avion', 'Général'));
        });

        /**
         * Scénario: Un trésorier peut choisir la section avion dont il est membre
         *   Étant donné un trésorier de la section avion
         *   Quand il consulte le choix de section
         *   Alors la section avion est proposée
         */
        test('nav section selector shows Avion (3) for goudurix', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            const content = await page.content();
            expect(content, 'Expected Avion in section selector').toContain('Avion');
        });

        /**
         * Scénario: Un trésorier peut choisir la section générale dont il est membre
         *   Étant donné un trésorier de la section avion
         *   Quand il consulte le choix de section
         *   Alors la section générale est proposée
         */
        test('nav section selector shows Général (4) for goudurix', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            const content = await page.content();
            expect(content, 'Expected Général in section selector').toContain('Général');
        });

        /**
         * Scénario: La section planeur n'est pas proposée à qui n'en est pas membre
         *   Étant donné un trésorier de la section avion
         *   Quand il consulte le choix de section
         *   Alors la section planeur n'est pas proposée
         */
        test('nav section selector does NOT show Planeur (1) for goudurix', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            // The section selector dropdown — find the select element for section
            const sectionSelect = page.locator('select[name="section"]');
            const options = await sectionSelect.locator('option').allTextContents();
            expect(options, 'Section selector must not contain Planeur for goudurix').not.toContain('Planeur');
        });

        /**
         * Scénario: La section ULM n'est pas proposée à qui n'en est pas membre
         *   Étant donné un trésorier de la section avion
         *   Quand il consulte le choix de section
         *   Alors la section ULM n'est pas proposée
         */
        test('nav section selector does NOT show ULM (2) for goudurix', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            const sectionSelect = page.locator('select[name="section"]');
            const options = await sectionSelect.locator('option').allTextContents();
            expect(options, 'Section selector must not contain ULM for goudurix').not.toContain('ULM');
        });
    });

    // ============================================================
    // READ ACCESS IN ALL TRESORIER SECTIONS
    // Goudurix is tresorier in sections 3 (Avion) and 4 (Général).
    // Accounting pages must be accessible from either tresorier section.
    // ============================================================
    test.describe('Tresorier - read access in all tresorier sections', () => {

        /**
         * Scénario: Un trésorier accède au journal comptable depuis la section générale
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre le journal comptable depuis la section générale
         *   Alors l'accès lui est accordé
         */
        test('compta/page accessible when logged in with section Général (4)', async ({ page }) => {
            await loginAndGoto(page, 'compta/page', '4');
            await expectAccessGranted(page, 'compta/page');
        });

        /**
         * Scénario: Un trésorier accède au plan comptable depuis la section générale
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre le plan comptable depuis la section générale
         *   Alors l'accès lui est accordé
         */
        test('comptes/page accessible when logged in with section Général (4)', async ({ page }) => {
            await loginAndGoto(page, 'comptes/page', '4');
            await expectAccessGranted(page, 'comptes/page');
        });
    });

    // ============================================================
    // SECTION-BASED WRITE RESTRICTION
    // Goudurix is tresorier in section 3 (Avion) and 4 (Général).
    // Entry 29563 belongs to section 3 (Avion)  → can edit.
    // A recent entry of section 1 (Planeur), created by the test → read-only.
    // ============================================================
    test.describe('Tresorier - section-based write restriction', () => {

        /**
         * Scénario: Un trésorier modifie une écriture de sa section
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre une écriture de la section avion
         *   Alors elle est modifiable, sans mention de lecture seule
         */
        test('edit entry from own section (Avion=3, id=29563) shows modification form', async ({ page }) => {
            await loginAndGoto(page, 'compta/edit/29563', '3');
            await expectAccessGranted(page, 'compta/edit/29563');
            const content = await page.content();
            // MODIFICATION mode: no "autre section" readonly message
            expect(content).not.toContain('trésorier d\'une autre section');
            expect(content).not.toContain('lecture seule');
        });

        /**
         * @feature Authentification et autorisations
         * Scénario: Un trésorier consulte en lecture seule une écriture d'une autre section
         *   Étant donné un trésorier de la section Avion
         *   Et une écriture récente de la section Planeur, ni gelée ni antérieure à la clôture
         *   Quand il ouvre cette écriture
         *   Alors il peut la consulter
         *   Et la page lui indique qu'elle est en lecture seule parce qu'elle appartient à une autre section
         */
        test('edit entry from other section (Planeur=1) shows read-only form', async ({ page }) => {
            // Own fixture: an old entry of the shared database may be before the closing
            // date, whose message would then replace the "other section" one.
            const db = await mysql.createConnection(DB_CONFIG);
            let entryId = null;
            try {
                const [accounts] = await db.query('SELECT id FROM comptes WHERE club = 1 ORDER BY id LIMIT 2');
                expect(accounts.length, 'two accounts of section Planeur').toBe(2);
                const today = new Date().toISOString().slice(0, 10);
                const [res] = await db.query(
                    `INSERT INTO ecritures (annee_exercise, date_creation, date_op, compte1, compte2, montant,
                        description, saisie_par, gel, club, categorie, created_by, created_at, updated_by, updated_at)
                     VALUES (?, ?, ?, ?, ?, 1.00, 'playwright goudurix autre section', 'testadmin', 0, 1, 0,
                        'testadmin', NOW(), 'testadmin', NOW())`,
                    [Number(today.slice(0, 4)), today, today, accounts[0].id, accounts[1].id]);
                entryId = res.insertId;

                await loginAndGoto(page, `compta/edit/${entryId}`, '3');
                // Access is granted (tresorier can view any section)
                await expectAccessGranted(page, `compta/edit/${entryId}`);
                const content = await page.content();
                // VISUALISATION mode: readonly message shown, no submit button
                expect(content).toContain('autre section');
            } finally {
                if (entryId) {
                    await db.query('DELETE FROM ecritures WHERE id = ?', [entryId]);
                }
                await db.end();
            }
        });
    });

    // ============================================================
    // DENIED ROUTES - planchiste stats (requires planchiste role via legacy dx_auth)
    // Goudurix has no planchiste role
    // ============================================================
    test.describe('Denied routes - planchiste stats pages', () => {

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les cumuls de vol planeur
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les cumuls de vol planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/cumuls - cumulative stats', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/cumuls', '3');
            await expectAccessDenied(page, 'vols_planeur/cumuls');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir l'historique des vols planeur
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre l'historique des vols planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/histo - history', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/histo', '3');
            await expectAccessDenied(page, 'vols_planeur/histo');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les statistiques de vol par âge
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les statistiques de vol par âge
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/age - age statistics', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/age', '3');
            await expectAccessDenied(page, 'vols_planeur/age');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les jours de vol planeur
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les jours de vol planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/jours_de_vol - flying days', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/jours_de_vol', '3');
            await expectAccessDenied(page, 'vols_planeur/jours_de_vol');
        });
    });

    // ============================================================
    // DENIED ROUTES - CA (requires ca role)
    // Goudurix has no CA role
    // ============================================================
    test.describe('Denied routes - CA management', () => {

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les achats
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les achats
         *   Alors l'accès lui est refusé
         */
        test('achats/page - purchases', async ({ page }) => {
            await loginAndGoto(page, 'achats/page');
            await expectAccessDenied(page, 'achats/page');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les terrains
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les terrains
         *   Alors l'accès lui est refusé
         */
        test('terrains/page - airfields', async ({ page }) => {
            await loginAndGoto(page, 'terrains/page');
            await expectAccessDenied(page, 'terrains/page');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les rapports fédéraux
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les rapports fédéraux
         *   Alors l'accès lui est refusé
         */
        test('rapports/ffvv - FFVV reports', async ({ page }) => {
            await loginAndGoto(page, 'rapports/ffvv');
            await expectAccessDenied(page, 'rapports/ffvv');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir l'espace du conseil
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre l'espace du conseil
         *   Alors l'accès lui est refusé
         */
        test('welcome/ca - CA dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome/ca');
            await page.waitForTimeout(1000);
            await expectAccessDenied(page, 'welcome/ca');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir la gestion des licences
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la gestion des licences
         *   Alors l'accès lui est refusé
         */
        test('licences/page - licences management', async ({ page }) => {
            await loginAndGoto(page, 'licences/page');
            await expectAccessDenied(page, 'licences/page');
        });
    });

    // ============================================================
    // DENIED ROUTES - instructor (requires instructeur role)
    // Goudurix has no instructor role
    // ============================================================
    test.describe('Denied routes - instructor', () => {

        /**
         * Scénario: Un trésorier ne peut pas ouvrir les programmes de formation
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre les programmes de formation
         *   Alors l'accès lui est refusé
         */
        test('programmes - training programs', async ({ page }) => {
            await loginAndGoto(page, 'programmes');
            await expectAccessDenied(page, 'programmes');
        });
    });

    // ============================================================
    // DENIED ROUTES - bureau (requires bureau role)
    // ============================================================
    test.describe('Denied routes - bureau', () => {

        /**
         * Scénario: Un trésorier ne peut pas ouvrir la configuration du club
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la configuration du club
         *   Alors l'accès lui est refusé
         */
        test('configuration - club config (requires bureau)', async ({ page }) => {
            await loginAndGoto(page, 'configuration/page');
            await expectAccessDenied(page, 'configuration/page');
        });
    });

    // ============================================================
    // DENIED ROUTES - admin (requires club-admin)
    // ============================================================
    test.describe('Denied routes - admin', () => {

        /**
         * Scénario: Un trésorier ne peut pas ouvrir la sauvegarde du système
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la sauvegarde du système
         *   Alors l'accès lui est refusé
         */
        test('admin/backup - system backup', async ({ page }) => {
            await loginAndGoto(page, 'admin/backup');
            await expectAccessDenied(page, 'admin/backup');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir la gestion des droits
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la gestion des droits
         *   Alors l'accès lui est refusé
         */
        test('authorization - authorization management', async ({ page }) => {
            await loginAndGoto(page, 'authorization');
            await expectAccessDenied(page, 'authorization');
        });

        /**
         * Scénario: Un trésorier ne peut pas ouvrir la connexion au nom d'un autre utilisateur
         *   Étant donné un trésorier de la section avion
         *   Quand il ouvre la connexion au nom d'un autre utilisateur
         *   Alors l'accès lui est refusé
         */
        test('login_as - user impersonation', async ({ page }) => {
            await loginAndGoto(page, 'login_as');
            await expectAccessDenied(page, 'login_as');
        });
    });
});
