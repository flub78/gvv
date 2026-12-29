/**
 * Obelix Authorization Tests - New Authorization System
 *
 * Tests that the new code-based authorization system (v2.0) correctly
 * manages access for obelix, a user with roles:
 *   - planchiste in section Planeur (1)
 *   - auto_planchiste in section ULM (2)
 *   - user in section Général (4)
 *
 * Access is decided by the roles held in each section.
 *
 * Usage:
 *   npx playwright test tests/obelix-authorization.spec.js --reporter=line
 *
 * @feature Authentification et autorisations
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

const OBELIX = { username: 'obelix', password: 'password', section: '1' };

/**
 * Helper: login as obelix and navigate to a route
 */
async function loginAndGoto(page, route, section) {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(OBELIX.username, OBELIX.password, section || OBELIX.section);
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

test.describe('Obelix Authorization - New Auth System', () => {

    // ============================================================
    // ALLOWED ROUTES - obelix has 'user' role (all sections)
    // ============================================================
    test.describe('Allowed routes (role: user)', () => {

        /**
         * Scénario: Un planchiste planeur peut ouvrir la page d'accueil
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la page d'accueil
         *   Alors l'accès lui est accordé
         */
        test('welcome dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            await expectAccessGranted(page, 'welcome');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir les vols planeur
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les vols planeur
         *   Alors l'accès lui est accordé
         */
        test('vols_planeur/page - flight log viewing', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/page');
            await expectAccessGranted(page, 'vols_planeur/page');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir la liste des membres
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la liste des membres
         *   Alors l'accès lui est accordé
         */
        test('membre/page - member list', async ({ page }) => {
            await loginAndGoto(page, 'membre/page');
            await expectAccessGranted(page, 'membre/page');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir la liste des planeurs
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la liste des planeurs
         *   Alors l'accès lui est accordé
         */
        test('planeur/page - glider fleet', async ({ page }) => {
            await loginAndGoto(page, 'planeur/page');
            await expectAccessGranted(page, 'planeur/page');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir la liste des avions
         *   Étant donné un planchiste de la section planeur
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
         * Scénario: Un planchiste planeur peut ouvrir les statistiques de vol planeur
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les statistiques de vol planeur
         *   Alors l'accès lui est accordé
         */
        test('vols_planeur/statistic - flight statistics', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/statistic', '1');
            await expectAccessGranted(page, 'vols_planeur/statistic');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir la liste des sections
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la liste des sections
         *   Alors l'accès lui est accordé
         */
        test('sections/page - sections list', async ({ page }) => {
            await loginAndGoto(page, 'sections/page');
            await expectAccessGranted(page, 'sections/page');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir les tarifs
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les tarifs
         *   Alors l'accès lui est accordé
         */
        test('tarifs/page - tariffs list', async ({ page }) => {
            await loginAndGoto(page, 'tarifs/page');
            await expectAccessGranted(page, 'tarifs/page');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir les vols avion
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les vols avion
         *   Alors l'accès lui est accordé
         */
        test('vols_avion/page - aircraft flights', async ({ page }) => {
            await loginAndGoto(page, 'vols_avion/page');
            await expectAccessGranted(page, 'vols_avion/page');
        });

        /**
         * Scénario: Un planchiste planeur peut ouvrir les tickets
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les tickets
         *   Alors l'accès lui est accordé
         */
        test('tickets/page - flight tickets', async ({ page }) => {
            await loginAndGoto(page, 'tickets/page');
            await expectAccessGranted(page, 'tickets/page');
        });


        /**
         * Scénario: Un planchiste planeur peut ouvrir les conditions de vol des pilotes
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les conditions de vol des pilotes
         *   Alors l'accès lui est accordé
         */
        test('alarmes - pilot conditions', async ({ page }) => {
            await loginAndGoto(page, 'alarmes');
            await expectAccessGranted(page, 'alarmes');
        });
    });

    // ============================================================
    // DENIED ROUTES - planchiste stats (requires more than planchiste)
    // ============================================================
    test.describe('Denied routes - planchiste stats pages', () => {

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les cumuls de vol planeur
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les cumuls de vol planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/cumuls - cumulative stats', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/cumuls', '1');
            await expectAccessDenied(page, 'vols_planeur/cumuls');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir l'historique des vols planeur
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre l'historique des vols planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/histo - history', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/histo', '1');
            await expectAccessDenied(page, 'vols_planeur/histo');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les statistiques de vol par âge
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les statistiques de vol par âge
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/age - age statistics', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/age', '1');
            await expectAccessDenied(page, 'vols_planeur/age');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les jours de vol planeur
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les jours de vol planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/jours_de_vol - flying days', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/jours_de_vol', '1');
            await expectAccessDenied(page, 'vols_planeur/jours_de_vol');
        });
    });

    // ============================================================
    // DENIED ROUTES - accounting (requires tresorier or bureau)
    // ============================================================
    test.describe('Denied routes - accounting (tresorier/bureau)', () => {

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir le journal comptable
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre le journal comptable
         *   Alors l'accès lui est refusé
         */
        test('compta/page - accounting entries', async ({ page }) => {
            await loginAndGoto(page, 'compta/page');
            await expectAccessDenied(page, 'compta/page');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir le plan comptable
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre le plan comptable
         *   Alors l'accès lui est refusé
         */
        test('comptes/page - chart of accounts', async ({ page }) => {
            await loginAndGoto(page, 'comptes/page');
            await expectAccessDenied(page, 'comptes/page');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir l'espace comptable
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre l'espace comptable
         *   Alors l'accès lui est refusé
         */
        test('welcome/compta - accounting dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome/compta');
            await page.waitForTimeout(1000);
            await expectAccessDenied(page, 'welcome/compta');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir la configuration du club
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la configuration du club
         *   Alors l'accès lui est refusé
         */
        test('configuration - club config (requires bureau)', async ({ page }) => {
            await loginAndGoto(page, 'configuration/page');
            await expectAccessDenied(page, 'configuration/page');
        });
    });

    // ============================================================
    // DENIED ROUTES - CA (requires ca role)
    // ============================================================
    test.describe('Denied routes - CA management', () => {

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les achats
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les achats
         *   Alors l'accès lui est refusé
         */
        test('achats/page - purchases', async ({ page }) => {
            await loginAndGoto(page, 'achats/page');
            await expectAccessDenied(page, 'achats/page');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les terrains
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les terrains
         *   Alors l'accès lui est refusé
         */
        test('terrains/page - airfields', async ({ page }) => {
            await loginAndGoto(page, 'terrains/page');
            await expectAccessDenied(page, 'terrains/page');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les rapports fédéraux
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les rapports fédéraux
         *   Alors l'accès lui est refusé
         */
        test('rapports/ffvv - FFVV reports', async ({ page }) => {
            await loginAndGoto(page, 'rapports/ffvv');
            await expectAccessDenied(page, 'rapports/ffvv');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir l'espace du conseil
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre l'espace du conseil
         *   Alors l'accès lui est refusé
         */
        test('welcome/ca - CA dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome/ca');
            await page.waitForTimeout(1000);
            await expectAccessDenied(page, 'welcome/ca');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir la gestion des licences
         *   Étant donné un planchiste de la section planeur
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
    // ============================================================
    test.describe('Denied routes - instructor', () => {

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir les programmes de formation
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre les programmes de formation
         *   Alors l'accès lui est refusé
         */
        test('programmes - training programs', async ({ page }) => {
            await loginAndGoto(page, 'programmes');
            await expectAccessDenied(page, 'programmes');
        });
    });

    // ============================================================
    // ============================================================
    // MAINTENANCE - obelix est mecano en section planeur
    // La section Maintenance doit être visible sur le dashboard
    // ============================================================
    test.describe('Dashboard - section Maintenance visible (mecano section planeur)', () => {

        /**
         * Scénario: Un mécanicien voit la maintenance dans sa section
         *   Étant donné un mécanicien de la section planeur
         *   Quand il ouvre la page d'accueil de la section planeur
         *   Alors la maintenance est présentée
         */
        test('section planeur (1) - Maintenance visible pour mecano', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '1'); // section 1 = planeur
            const content = await page.content();
            expect(
                content,
                'Section Maintenance doit être visible sur le dashboard en section planeur pour un mecano'
            ).toContain('section/maintenance');
        });
    });

    // ============================================================
    // DENIED ROUTES - admin (requires club-admin)
    // ============================================================
    test.describe('Denied routes - admin', () => {

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir la sauvegarde du système
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la sauvegarde du système
         *   Alors l'accès lui est refusé
         */
        test('admin/backup - system backup', async ({ page }) => {
            await loginAndGoto(page, 'admin/backup');
            await expectAccessDenied(page, 'admin/backup');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir la gestion des droits
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la gestion des droits
         *   Alors l'accès lui est refusé
         */
        test('authorization - authorization management', async ({ page }) => {
            await loginAndGoto(page, 'authorization');
            await expectAccessDenied(page, 'authorization');
        });

        /**
         * Scénario: Un planchiste planeur ne peut pas ouvrir la connexion au nom d'un autre utilisateur
         *   Étant donné un planchiste de la section planeur
         *   Quand il ouvre la connexion au nom d'un autre utilisateur
         *   Alors l'accès lui est refusé
         */
        test('login_as - user impersonation', async ({ page }) => {
            await loginAndGoto(page, 'login_as');
            await expectAccessDenied(page, 'login_as');
        });
    });
});
