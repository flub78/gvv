/**
 * Abraracourcix Authorization Tests - New Authorization System
 *
 * Tests that the new code-based authorization system (v2.0) correctly
 * manages access for abraracourcix, a user with roles:
 *   - user in section Planeur (1)
 *   - user in section Avion (3)
 *   - user in section ULM (2)
 *   - user in section Général (4)
 *
 * Additional mniveaux bit flags:
 *   - BIT_REMORQUEUR (8192) - tow pilot
 *   - BIT_FI_AVION (131072) - flight instructor (airplane)
 *   - BIT_CA (64) - member of Conseil d'Administration
 *
 * Access is decided by the roles held in each section.
 *
 * Compared to obelix:
 *   - Has CA access in section avion (3) only: achats, terrains, rapports/ffvv, welcome/ca, licences, programmes
 *   - Has instructor access: programmes (via CA bit)
 *   - Does NOT have planchiste role: stats pages remain denied (legacy dx_auth check)
 *   - Does NOT have tresorier role: accounting pages remain denied
 *   - Does NOT have bureau role: configuration remains denied
 *   - Does NOT have admin role: admin pages remain denied
 *
 * Expected (not yet implemented - tests FAIL):
 *   - As instructeur avion (BIT_FI_AVION) in section avion:
 *     → Formation/Instruction section visible on dashboard
 *     → formation_* routes accessible
 *   - As CA member: "Administration du club" section visible on dashboard
 *     ONLY in section avion (3) where they are CA
 *
 * Root cause: welcome/index uses $this->dx_auth->is_role('ca') (legacy) for $is_ca,
 * not the new authorization system. For abraracourcix (role_id=1='user' in users table),
 * $is_ca = false → Formation and Administration du club sections are hidden.
 *
 * Usage:
 *   npx playwright test tests/abraracourcix-authorization.spec.js --reporter=line
 *
 * @feature Authentification et autorisations
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');

const ABRARACOURCIX = { username: 'abraracourcix', password: 'password', section: '1' };

/**
 * Helper: login as abraracourcix and navigate to a route
 */
async function loginAndGoto(page, route, section) {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(ABRARACOURCIX.username, ABRARACOURCIX.password, section || ABRARACOURCIX.section);
    await loginPage.goto(route);
    await page.waitForLoadState('domcontentloaded');
    // Close "Message du jour" modal if it re-appears after navigating to welcome
    const modalOkButton = page.locator('button:has-text("OK")');
    if (await modalOkButton.isVisible({ timeout: 2000 }).catch(() => false)) {
        await modalOkButton.click();
        await page.waitForTimeout(300);
    }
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

test.describe('Abraracourcix Authorization - New Auth System', () => {

    // ============================================================
    // ALLOWED ROUTES - abraracourcix has 'user' role (all sections)
    // ============================================================
    test.describe('Allowed routes (role: user)', () => {

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir la page d'accueil
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil
         *   Alors l'accès lui est accordé
         */
        test('welcome dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome');
            await expectAccessGranted(page, 'welcome');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les vols planeur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les vols planeur
         *   Alors l'accès lui est accordé
         */
        test('vols_planeur/page - flight log viewing', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/page');
            await expectAccessGranted(page, 'vols_planeur/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir la liste des membres
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la liste des membres
         *   Alors l'accès lui est accordé
         */
        test('membre/page - member list', async ({ page }) => {
            await loginAndGoto(page, 'membre/page');
            await expectAccessGranted(page, 'membre/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir la liste des planeurs
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la liste des planeurs
         *   Alors l'accès lui est accordé
         */
        test('planeur/page - glider fleet', async ({ page }) => {
            await loginAndGoto(page, 'planeur/page');
            await expectAccessGranted(page, 'planeur/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir la liste des avions
         *   Étant donné un instructeur avion membre du conseil dans la section avion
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
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les statistiques de vol planeur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les statistiques de vol planeur
         *   Alors l'accès lui est accordé
         */
        test('vols_planeur/statistic - flight statistics', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/statistic', '1');
            await expectAccessGranted(page, 'vols_planeur/statistic');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir la liste des sections
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la liste des sections
         *   Alors l'accès lui est accordé
         */
        test('sections/page - sections list', async ({ page }) => {
            await loginAndGoto(page, 'sections/page');
            await expectAccessGranted(page, 'sections/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les tarifs
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les tarifs
         *   Alors l'accès lui est accordé
         */
        test('tarifs/page - tariffs list', async ({ page }) => {
            await loginAndGoto(page, 'tarifs/page');
            await expectAccessGranted(page, 'tarifs/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les vols avion
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les vols avion
         *   Alors l'accès lui est accordé
         */
        test('vols_avion/page - aircraft flights', async ({ page }) => {
            await loginAndGoto(page, 'vols_avion/page');
            await expectAccessGranted(page, 'vols_avion/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les tickets
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les tickets
         *   Alors l'accès lui est accordé
         */
        test('tickets/page - flight tickets', async ({ page }) => {
            await loginAndGoto(page, 'tickets/page');
            await expectAccessGranted(page, 'tickets/page');
        });


        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les conditions de vol des pilotes
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les conditions de vol des pilotes
         *   Alors l'accès lui est accordé
         */
        test('alarmes - pilot conditions', async ({ page }) => {
            await loginAndGoto(page, 'alarmes');
            await expectAccessGranted(page, 'alarmes');
        });
    });

    // ============================================================
    // ALLOWED ROUTES - CA role (section avion = 3, seule section où abraracourcix est CA)
    // ============================================================
    test.describe('Allowed routes (role: CA, section avion)', () => {

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les achats
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les achats
         *   Alors l'accès lui est accordé
         */
        test('achats/page - purchases', async ({ page }) => {
            await loginAndGoto(page, 'achats/page', '3');
            await expectAccessGranted(page, 'achats/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les terrains
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les terrains
         *   Alors l'accès lui est accordé
         */
        test('terrains/page - airfields', async ({ page }) => {
            await loginAndGoto(page, 'terrains/page', '3');
            await expectAccessGranted(page, 'terrains/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les rapports fédéraux
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les rapports fédéraux
         *   Alors l'accès lui est accordé
         */
        test('rapports/ffvv - FFVV reports', async ({ page }) => {
            await loginAndGoto(page, 'rapports/ffvv', '3');
            await expectAccessGranted(page, 'rapports/ffvv');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir l'espace du conseil
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre l'espace du conseil
         *   Alors l'accès lui est accordé
         */
        test('welcome/ca - CA dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome/ca', '3');
            await page.waitForTimeout(1000);
            await expectAccessGranted(page, 'welcome/ca');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir la gestion des licences
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la gestion des licences
         *   Alors l'accès lui est accordé
         */
        test('licences/page - licences management', async ({ page }) => {
            await loginAndGoto(page, 'licences/page', '3');
            await expectAccessGranted(page, 'licences/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les programmes de formation
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les programmes de formation
         *   Alors l'accès lui est accordé
         */
        test('programmes - training programs (CA can manage)', async ({ page }) => {
            await loginAndGoto(page, 'programmes', '3');
            await expectAccessGranted(page, 'programmes');
        });
    });

    // ============================================================
    // INSTRUCTION SECTION - instructeur avion (BIT_FI_AVION) en section avion (3)
    //
    // Abraracourcix a le rôle 'instructeur' en section avion (section_id=3)
    // via user_roles_per_section (nouveau système d'auth).
    // La carte Formation doit être visible sur le dashboard (nouvelle navigation
    // par tuiles) et les routes associées doivent être accessibles.
    // ============================================================
    test.describe('Instruction section (role: instructeur en section avion)', () => {

        /**
         * Scénario: Un instructeur voit l'accès à la formation
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil de la section avion
         *   Alors l'accès à la formation est présenté
         */
        test('dashboard section avion - carte Formation visible pour instructeur avion', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '3'); // section 3 = avion
            const formationTile = page.locator('a.section-tile.formation');
            await expect(
                formationTile,
                'La carte Formation doit être visible sur le dashboard en section avion pour un instructeur'
            ).toBeVisible();
        });

        /**
         * Scénario: Un instructeur ouvre l'espace de formation depuis l'accueil
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il choisit la formation sur la page d'accueil
         *   Alors l'espace de formation s'ouvre
         */
        test('dashboard section avion - clic sur la carte Formation', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '3');
            await page.locator('a.section-tile.formation').click();
            await page.waitForLoadState('domcontentloaded');
            await expectAccessGranted(page, 'welcome/section/formation');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les inscriptions en formation
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les inscriptions en formation
         *   Alors l'accès lui est accordé
         */
        test('formation_inscriptions - gestion des inscriptions (instructeur avion)', async ({ page }) => {
            await loginAndGoto(page, 'formation_inscriptions', '3');
            await expectAccessGranted(page, 'formation_inscriptions');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les séances de formation
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les séances de formation
         *   Alors l'accès lui est accordé
         */
        test('formation_seances - séances de formation (instructeur avion)', async ({ page }) => {
            await loginAndGoto(page, 'formation_seances', '3');
            await expectAccessGranted(page, 'formation_seances');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les autorisations de vol solo
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les autorisations de vol solo
         *   Alors l'accès lui est accordé
         */
        test('formation_autorisations_solo - autorisations solo (instructeur avion)', async ({ page }) => {
            await loginAndGoto(page, 'formation_autorisations_solo', '3');
            await expectAccessGranted(page, 'formation_autorisations_solo');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les séances théoriques
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les séances théoriques
         *   Alors l'accès lui est accordé
         */
        test('formation_seances_theoriques - séances théoriques (instructeur avion)', async ({ page }) => {
            await loginAndGoto(page, 'formation_seances_theoriques', '3');
            await expectAccessGranted(page, 'formation_seances_theoriques');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion peut ouvrir les rapports de formation
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les rapports de formation
         *   Alors l'accès lui est accordé
         */
        test('formation_rapports - rapports de formation (instructeur avion)', async ({ page }) => {
            await loginAndGoto(page, 'formation_rapports', '3');
            await expectAccessGranted(page, 'formation_rapports');
        });
    });

    // ============================================================
    // ADMINISTRATION DU CLUB - visible dans toutes les sections dès
    // que l'utilisateur est CA dans au moins une section.
    //
    // Abraracourcix a le rôle 'ca' dans la section avion (section_id=3).
    // Le dashboard affiche la carte "Administration du club" dans toutes
    // les sections actives si is_ca_any_section est vrai.
    // ============================================================
    test.describe('Dashboard - section Administration du club (CA dans au moins une section)', () => {

        /**
         * Scénario: Un membre du conseil voit l'administration du club dans sa section
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil de la section avion
         *   Alors l'administration du club est présentée
         */
        test('section avion (3) - Administration du club visible', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '3');
            const content = await page.content();
            expect(
                content,
                'Section Administration du club doit être visible en section avion (CA)'
            ).toContain('Administration du club');
        });

        /**
         * Scénario: Un membre du conseil garde l'administration du club en section planeur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil de la section planeur
         *   Alors l'administration du club est présentée
         */
        test('section planeur (1) - Administration du club visible (CA dans une autre section)', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '1');
            const content = await page.content();
            expect(
                content,
                'Section Administration du club doit être visible en section planeur (CA dans section avion)'
            ).toContain('Administration du club');
        });

        /**
         * Scénario: Un membre du conseil garde l'administration du club en section ULM
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil de la section ULM
         *   Alors l'administration du club est présentée
         */
        test('section ULM (2) - Administration du club visible (CA dans une autre section)', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '2');
            const content = await page.content();
            expect(
                content,
                'Section Administration du club doit être visible en section ULM (CA dans section avion)'
            ).toContain('Administration du club');
        });

        /**
         * Scénario: Un membre du conseil garde l'administration du club en section générale
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil de la section générale
         *   Alors l'administration du club est présentée
         */
        test('section générale (4) - Administration du club visible (CA dans une autre section)', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '4');
            const content = await page.content();
            expect(
                content,
                'Section Administration du club doit être visible en section générale (CA dans section avion)'
            ).toContain('Administration du club');
        });
    });

    // ============================================================
    // MAINTENANCE - abraracourcix n'est pas mecano, la section
    // Maintenance ne doit pas être visible sur le dashboard
    // ============================================================
    test.describe('Dashboard - section Maintenance non visible (pas mecano)', () => {

        /**
         * Scénario: La maintenance est masquée à qui n'est pas mécanicien
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la page d'accueil de la section avion
         *   Alors la maintenance n'est pas présentée
         */
        test('section avion (3) - Maintenance non visible (pas mecano)', async ({ page }) => {
            await loginAndGoto(page, 'welcome', '3');
            const content = await page.content();
            expect(
                content,
                'Section Maintenance ne doit PAS être visible : abraracourcix n\'est pas mecano'
            ).not.toContain('section/maintenance');
        });
    });

    // ============================================================
    // DENIED ROUTES - planchiste stats (requires planchiste role via legacy dx_auth)
    // Abraracourcix has no planchiste role
    // ============================================================
    test.describe('Denied routes - planchiste stats pages', () => {

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir les cumuls de vol planeur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les cumuls de vol planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/cumuls - cumulative stats', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/cumuls', '1');
            await expectAccessDenied(page, 'vols_planeur/cumuls');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir l'historique des vols planeur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre l'historique des vols planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/histo - history', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/histo', '1');
            await expectAccessDenied(page, 'vols_planeur/histo');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir les statistiques de vol par âge
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les statistiques de vol par âge
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/age - age statistics', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/age', '1');
            await expectAccessDenied(page, 'vols_planeur/age');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir les jours de vol planeur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre les jours de vol planeur
         *   Alors l'accès lui est refusé
         */
        test('vols_planeur/jours_de_vol - flying days', async ({ page }) => {
            await loginAndGoto(page, 'vols_planeur/jours_de_vol', '1');
            await expectAccessDenied(page, 'vols_planeur/jours_de_vol');
        });
    });

    // ============================================================
    // DENIED ROUTES - accounting (requires tresorier)
    // Abraracourcix has no tresorier role
    // ============================================================
    test.describe('Denied routes - accounting (tresorier)', () => {

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir le journal comptable
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre le journal comptable
         *   Alors l'accès lui est refusé
         */
        test('compta/page - accounting entries', async ({ page }) => {
            await loginAndGoto(page, 'compta/page');
            await expectAccessDenied(page, 'compta/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir le plan comptable
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre le plan comptable
         *   Alors l'accès lui est refusé
         */
        test('comptes/page - chart of accounts', async ({ page }) => {
            await loginAndGoto(page, 'comptes/page');
            await expectAccessDenied(page, 'comptes/page');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir l'espace comptable
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre l'espace comptable
         *   Alors l'accès lui est refusé
         */
        test('welcome/compta - accounting dashboard', async ({ page }) => {
            await loginAndGoto(page, 'welcome/compta');
            await page.waitForTimeout(1000);
            await expectAccessDenied(page, 'welcome/compta');
        });
    });

    // ============================================================
    // DENIED ROUTES - bureau (requires bureau role)
    // Abraracourcix has no bureau role
    // ============================================================
    test.describe('Denied routes - bureau', () => {

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir la configuration du club
         *   Étant donné un instructeur avion membre du conseil dans la section avion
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
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir la sauvegarde du système
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la sauvegarde du système
         *   Alors l'accès lui est refusé
         */
        test('admin/backup - system backup', async ({ page }) => {
            await loginAndGoto(page, 'admin/backup');
            await expectAccessDenied(page, 'admin/backup');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir la gestion des droits
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la gestion des droits
         *   Alors l'accès lui est refusé
         */
        test('authorization - authorization management', async ({ page }) => {
            await loginAndGoto(page, 'authorization');
            await expectAccessDenied(page, 'authorization');
        });

        /**
         * Scénario: Un membre du conseil, instructeur avion ne peut pas ouvrir la connexion au nom d'un autre utilisateur
         *   Étant donné un instructeur avion membre du conseil dans la section avion
         *   Quand il ouvre la connexion au nom d'un autre utilisateur
         *   Alors l'accès lui est refusé
         */
        test('login_as - user impersonation', async ({ page }) => {
            await loginAndGoto(page, 'login_as');
            await expectAccessDenied(page, 'login_as');
        });
    });
});
