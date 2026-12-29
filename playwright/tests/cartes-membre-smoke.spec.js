/**
 * @feature Membres
 */

// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const mysql = require('mysql2/promise');
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');
const { clubPath } = require('./helpers/gvvPaths');
const { releverLignes, remettreLignes } = require('./helpers/dbSnapshot');

/**
 * Smoke tests — Impression des cartes de membre (Lot 1)
 *
 * Vérifie :
 * - Accès à la page de génération (cartes_membre/generation)
 * - Présence du formulaire de sélection membres
 * - Accès à la page de configuration des fonds (cartes_membre/config)
 * - Redirection vers login pour les non-connectés
 */

const LOGIN_URL = '/index.php/auth/login';
const TEST_USER = { username: 'testadmin', password: 'password' };

test.describe('Cartes de membre — smoke tests', () => {

    test.beforeEach(async ({ page }) => {
        await page.goto(LOGIN_URL);
        await page.waitForLoadState('networkidle');
        await page.waitForSelector('input[name="username"]', { timeout: 5000 });
        await page.fill('input[name="username"]', TEST_USER.username);
        await page.fill('input[name="password"]', TEST_USER.password);
        await page.click('button[type="submit"], input[type="submit"]');
        await page.waitForLoadState('networkidle');
    });

    /**
     * Scénario: La génération des cartes de membre est accessible
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la génération des cartes
     *   Alors la page s'affiche sans erreur
     */
    test('should access lot selection page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/generation');
        await page.waitForLoadState('networkidle');

        const bodyText = await page.locator('body').textContent();
        expect(bodyText).not.toContain('404 Not Found');
        expect(bodyText).not.toContain('PHP Error was encountered');

        // The page title (h4) should contain the card generation label
        await expect(page.locator('h4')).toContainText('cartes de membre');
    });

    /**
     * Scénario: Les cartes se génèrent pour une année choisie
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la génération des cartes
     *   Alors il peut choisir l'année
     */
    test('should display year selector on lot page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/generation');
        await page.waitForLoadState('networkidle');

        // Scope to the "En lot" tab panel — the page has two year selectors (lot + individuelle)
        await expect(page.locator('#tab-lot select[name="year"]')).toBeVisible();
    });

    /**
     * Scénario: La génération est proposée s'il y a des membres
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la génération des cartes
     *   Alors il peut générer les cartes, ou un message indique qu'il n'y a aucun membre
     */
    test('should display generate button when members exist', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/generation');
        await page.waitForLoadState('networkidle');

        // Either the generate button or the "no members" alert should be present
        const generateBtn = page.locator('button[name="generate"]');
        const noMembersAlert = page.locator('.alert-warning');

        const hasBtn   = await generateBtn.count()      > 0;
        const hasAlert = await noMembersAlert.count() > 0;

        expect(hasBtn || hasAlert).toBeTruthy();
    });

    /**
     * Scénario: L'administrateur choisit les membres dont il veut la carte
     *   Étant donné des membres pouvant recevoir une carte
     *   Quand il ouvre la génération des cartes
     *   Alors les membres sont listés et peuvent être cochés
     */
    test('should display member table with checkboxes when members exist', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/generation');
        await page.waitForLoadState('networkidle');

        const membresCard = page.locator('#membres-card');
        const tableVisible = await membresCard.isVisible();
        if (tableVisible) {
            await expect(membresCard.locator('table')).toBeVisible();
            const checkboxes = membresCard.locator('input[type="checkbox"].membre-cb');
            const count = await checkboxes.count();
            expect(count).toBeGreaterThan(0);
        }
    });

    /**
     * Scénario: La configuration des cartes de membre est accessible
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la configuration des cartes
     *   Alors la page s'affiche sans erreur
     */
    test('should access config page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        const bodyText = await page.locator('body').textContent();
        expect(bodyText).not.toContain('404 Not Found');
        expect(bodyText).not.toContain('PHP Error was encountered');

        await expect(page.locator('h4')).toContainText('onfiguration');
    });

    /**
     * Scénario: Les fonds de carte se choisissent pour chaque année
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la configuration des cartes
     *   Alors il peut choisir l'année
     *   Et il peut déposer un fond pour le recto et un pour le verso
     */
    test('should display year selector and upload forms on config page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        await expect(page.locator('select[name="year"]')).toBeVisible();
        // Two upload forms (recto + verso) + one JSON import in modal = 3 total
        const uploadInputs = page.locator('input[type="file"]');
        await expect(uploadInputs).toHaveCount(3);
    });

    /**
     * Scénario: La configuration des cartes mène à leur génération
     *   Étant donné un administrateur sur la configuration des cartes
     *   Quand il consulte la page
     *   Alors un lien vers la génération est proposé
     */
    test('should show lot page link from config page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        // Use the btn class to target only the page-body link, not the nav dropdown item
        const lotLink = page.locator('a.btn[href*="cartes_membre/generation"]');
        await expect(lotLink).toBeVisible();
    });

    /**
     * Scénario: Il faut être connecté pour générer des cartes
     *   Étant donné un visiteur non connecté
     *   Quand il ouvre la génération des cartes
     *   Alors il est renvoyé vers la page de connexion
     */
    test('should redirect unauthenticated users to login', async ({ page: anonPage }) => {
        // Use a fresh context with no session
        await anonPage.context().clearCookies();
        await anonPage.goto('/index.php/cartes_membre/generation');
        await anonPage.waitForLoadState('networkidle');

        const url = anonPage.url();
        expect(url).toContain('auth/login');
    });

    /**
     * Scénario: Les cartes de plusieurs membres se génèrent en une fois
     *   Étant donné des membres pouvant recevoir une carte
     *   Quand l'administrateur génère les cartes
     *   Alors elles sont produites sans erreur
     */
    test('should generate PDF for batch via POST', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/generation');
        await page.waitForLoadState('networkidle');

        // Only run if there are members to generate cards for
        const generateBtn = page.locator('button[name="generate"]');
        if (await generateBtn.count() === 0) {
            test.skip();
            return;
        }

        // Listen for the PDF download (Output 'I' sends inline PDF)
        const [download] = await Promise.all([
            page.waitForEvent('download', { timeout: 15000 }).catch(() => null),
            generateBtn.click()
        ]);

        // If no download event, the PDF was opened inline — verify we did not land on an error page
        if (!download) {
            const bodyText = await page.locator('body').textContent().catch(() => '');
            // PDF renders natively in some browsers without a download event
            // Acceptable outcomes: empty body (PDF rendered) or no error text
            if (bodyText) {
                expect(bodyText).not.toContain('PHP Error was encountered');
                expect(bodyText).not.toContain('404 Not Found');
            }
        }
    });

    // -----------------------------------------------------------------------
    // Lot 2 — Layout configuration UI (merged into config page)
    // -----------------------------------------------------------------------

    /**
     * Scénario: Le recto et le verso de la carte se configurent séparément
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la configuration des cartes
     *   Alors un onglet est proposé pour le recto et un autre pour le verso
     */
    test('should display recto and verso layout tabs on config page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        await expect(page.locator('#recto-tab')).toBeVisible();
        await expect(page.locator('#verso-tab')).toBeVisible();
    });

    /**
     * Scénario: Les informations du recto de la carte sont configurables
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la configuration des cartes
     *   Alors au moins une information du recto est proposée
     */
    test('should display variable fields table on config recto tab', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        // Recto tab is active by default — at least 1 variable field
        const rows = page.locator('#tab-recto table tbody tr');
        expect(await rows.count()).toBeGreaterThanOrEqual(1);
    });

    /**
     * Scénario: La disposition des cartes peut être exportée et importée
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la configuration des cartes
     *   Alors l'export et l'import de la disposition sont proposés
     */
    test('should show export and import buttons on config page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        await expect(page.locator('a[href*="layout_export"]')).toBeVisible();
        await expect(page.locator('button[data-bs-target="#importModal"]')).toBeVisible();
    });

    /**
     * @feature Cartes de membre
     * Scénario: L'administrateur enregistre la mise en page des cartes de l'année
     *   Étant donné l'administrateur sur la configuration des cartes de membre
     *   Quand il enregistre la mise en page
     *   Alors un message confirme l'enregistrement, sans erreur
     */
    test('should save layout and show confirmation', async ({ page }) => {
        // Mise en page de l'année telle que trouvée (réglage et fichier),
        // remise à la fin même si le test échoue
        const annee = new Date().getFullYear();
        const cle = `carte_layout_${annee}`;
        const fichier = clubPath('uploads', 'configuration', `${cle}.json`);
        const contenuAvant = fs.existsSync(fichier) ? fs.readFileSync(fichier) : null;
        const db = await mysql.createConnection(DB_CONFIG_EXACT);
        const reglageAvant = await releverLignes(db, 'configuration', 'cle = ?', [cle]);
        try {
            await page.goto('/index.php/cartes_membre/config');
            await page.waitForLoadState('networkidle');

            // Submit the layout save form by button text (upload buttons also have btn-primary)
            await page.click('button[type="submit"]:has-text("Enregistrer la mise en page")');
            await page.waitForLoadState('networkidle');

            const bodyText = await page.locator('body').textContent();
            expect(bodyText).not.toContain('PHP Error was encountered');
            expect(bodyText).not.toContain('404 Not Found');
            const alert = page.locator('.alert-success');
            await expect(alert).toBeVisible();
        } finally {
            await remettreLignes(db, 'configuration', 'cle = ?', [cle], reglageAvant);
            await db.end();
            // Le fichier écrit par le serveur web n'est pas modifiable par le
            // test, mais il peut le supprimer puis le recréer
            if (fs.existsSync(fichier)) fs.unlinkSync(fichier);
            if (contenuAvant !== null) fs.writeFileSync(fichier, contenuAvant);
        }
    });

    /**
     * @feature Cartes de membre
     * Scénario: Choisir une année dans la liste affiche sa configuration
     *   Étant donné l'administrateur sur la configuration des cartes de membre
     *   Quand il choisit l'année suivante dans la liste des années
     *   Alors la page affiche la configuration de l'année suivante
     *   Sans qu'il ait à cliquer sur un autre bouton
     */
    test('changing the year reloads the config page for that year', async ({ page }) => {
        const suivante = String(new Date().getFullYear() + 1);
        await page.goto('/index.php/cartes_membre/config');
        await page.waitForLoadState('networkidle');

        await Promise.all([
            page.waitForURL(`**/cartes_membre/config?year=${suivante}`),
            page.selectOption('select#config_year', suivante),
        ]);

        await expect(page.locator('h4 .badge')).toHaveText(suivante);
        await expect(page.locator('select#config_year')).toHaveValue(suivante);
        await expect(page.locator('button[type="submit"]:has-text("Enregistrer la mise en page")'))
            .toContainText(suivante);
    });

    /**
     * @feature Cartes de membre
     * Scénario: Recopier le fond de l'année précédente
     *   Étant donné une année qui a un fond recto configuré
     *   Et l'année suivante qui n'a encore aucune configuration
     *   Quand l'administrateur, sur l'année suivante, demande la copie depuis l'année précédente
     *   Alors un message confirme la copie du fond recto
     *   Et le fond recto apparaît pour l'année suivante
     */
    test('copy from previous year brings the backgrounds', async ({ page }) => {
        const source = 2010;
        const cible = 2011;
        const motif = 'carte_(layout|recto|verso)_(2010|2011)';
        const dossier = clubPath('uploads', 'configuration');
        const fichiersAnnees = () => fs.readdirSync(dossier)
            .filter((f) => /^carte_(layout|recto|verso)_(2010|2011)\./.test(f));
        const db = await mysql.createConnection(DB_CONFIG_EXACT);
        const avant = await releverLignes(db, 'configuration', 'cle REGEXP ?', [motif]);
        if (avant.length > 0 || fichiersAnnees().length > 0) {
            await db.end();
            test.skip(true, 'Configuration des cartes 2010/2011 déjà présente');
            return;
        }
        // PNG de 1 × 1 pixel
        const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJ'
            + 'AAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
        try {
            fs.writeFileSync(`${dossier}/carte_recto_${source}.png`, png);
            await db.query('INSERT INTO configuration (cle, valeur) VALUES (?, ?)',
                [`carte_recto_${source}`, `configuration/carte_recto_${source}.png`]);

            await page.goto(`/index.php/cartes_membre/config?year=${cible}`);
            await page.waitForLoadState('networkidle');
            await page.click('#copy_prev_year');
            await page.waitForLoadState('networkidle');

            await expect(page).toHaveURL(new RegExp(`config\\?year=${cible}`));
            const alert = page.locator('.alert-success');
            await expect(alert).toContainText(String(cible));
            await expect(alert).toContainText('Recto');
            await expect(page.locator(`img[src*="cartes_membre/fond/recto/${cible}"]`))
                .toBeVisible();
        } finally {
            await remettreLignes(db, 'configuration', 'cle REGEXP ?', [motif], avant);
            await db.end();
            for (const f of fichiersAnnees()) fs.unlinkSync(`${dossier}/${f}`);
        }
    });

    // -----------------------------------------------------------------------
    // Lot 3 — Cartes individuelles (admin access)
    // -----------------------------------------------------------------------

    /**
     * Scénario: L'administrateur accède à la carte d'un membre
     *   Étant donné un administrateur connecté
     *   Quand il ouvre la page des cartes individuelles
     *   Alors il peut choisir un membre ou une année
     */
    test('Lot3 admin: should access individual card page and see member selector', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/carte');
        await page.waitForLoadState('networkidle');

        const bodyText = await page.locator('body').textContent();
        expect(bodyText).not.toContain('404 Not Found');
        expect(bodyText).not.toContain('PHP Error was encountered');

        // Admin sees either a member selector dropdown or the year selector form
        const memberSelect = page.locator('select[name="mlogin"]');
        const yearSelect   = page.locator('select[name="year"], select#sel_year');
        const hasMemberSel = await memberSelect.count() > 0;
        const hasYearSel   = await yearSelect.count() > 0;
        expect(hasMemberSel || hasYearSel).toBeTruthy();
    });

    /**
     * Scénario: L'administrateur génère la carte d'un membre
     *   Étant donné un administrateur sur la page des cartes individuelles
     *   Quand il choisit un membre et demande sa carte
     *   Alors la carte est produite sans erreur
     */
    test('Lot3 admin: should generate individual card PDF for a member', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/carte');
        await page.waitForLoadState('networkidle');

        // Try to pick the first member from the dropdown
        const memberSelect = page.locator('select[name="mlogin"]');
        if (await memberSelect.count() === 0) {
            test.skip();
            return;
        }

        // Select first non-empty option
        const options = await memberSelect.locator('option').all();
        let targetLogin = null;
        for (const opt of options) {
            const val = await opt.getAttribute('value');
            if (val) { targetLogin = val; break; }
        }
        if (!targetLogin) { test.skip(); return; }

        await memberSelect.selectOption(targetLogin);

        // Select a year (first option)
        const yearSelect = page.locator('select[name="year"]');
        const firstYear = await yearSelect.locator('option').first().getAttribute('value');

        if (firstYear) {
            await yearSelect.selectOption(firstYear);
        }

        // Submit the form
        const submitBtn = page.locator('button[type="submit"]');
        const [download] = await Promise.all([
            page.waitForEvent('download', { timeout: 15000 }).catch(() => null),
            submitBtn.click()
        ]);

        // PDF delivered inline or downloaded — verify no error page
        if (!download) {
            const bodyText = await page.locator('body').textContent().catch(() => '');
            if (bodyText) {
                expect(bodyText).not.toContain('PHP Error was encountered');
                expect(bodyText).not.toContain('404 Not Found');
            }
        }
    });
});

// -----------------------------------------------------------------------
// Lot 3 — Cartes individuelles (member access)
// -----------------------------------------------------------------------

const MEMBER_USER = { username: 'testuser', password: 'password' };

test.describe('Cartes de membre Lot3 — accès membre', () => {

    test.beforeEach(async ({ page }) => {
        await page.goto(LOGIN_URL);
        await page.waitForLoadState('networkidle');
        await page.waitForSelector('input[name="username"]', { timeout: 5000 });
        await page.fill('input[name="username"]', MEMBER_USER.username);
        await page.fill('input[name="password"]', MEMBER_USER.password);
        await page.click('button[type="submit"], input[type="submit"]');
        await page.waitForLoadState('networkidle');
    });

    /**
     * Scénario: Un membre accède à sa propre carte
     *   Étant donné un membre connecté
     *   Quand il ouvre sa carte de membre
     *   Alors il peut choisir l'année, ou un message lui signale l'absence de cotisation
     */
    test('Lot3 member: should access own card page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/carte');
        await page.waitForLoadState('networkidle');

        const bodyText = await page.locator('body').textContent();
        expect(bodyText).not.toContain('404 Not Found');
        expect(bodyText).not.toContain('PHP Error was encountered');

        // Member sees either a year selector or a "no cotisation" message
        const yearSelect    = page.locator('select#sel_year');
        const noCotisAlert  = page.locator('.alert-warning');
        const hasYear  = await yearSelect.count() > 0;
        const hasAlert = await noCotisAlert.count() > 0;
        expect(hasYear || hasAlert).toBeTruthy();
    });

    /**
     * Scénario: Un membre ne peut pas générer les cartes des autres
     *   Étant donné un membre connecté sans droit d'administration
     *   Quand il ouvre la génération des cartes
     *   Alors elle ne lui est pas proposée
     */
    test('Lot3 member: should not be able to access admin lot page', async ({ page }) => {
        await page.goto('/index.php/cartes_membre/generation');
        await page.waitForLoadState('networkidle');

        // Should be denied or redirected (not show the lot form)
        const url = page.url();
        const bodyText = await page.locator('body').textContent();
        const hasLotForm = await page.locator('button[name="generate"]').count() > 0;
        expect(hasLotForm).toBeFalsy();
    });

    /**
     * Scénario: Le tableau de bord du membre mène à sa carte
     *   Étant donné un membre connecté
     *   Quand il ouvre son espace personnel
     *   Alors un lien vers sa carte de membre est proposé
     */
    test('Lot3 member: dashboard shows my member card link', async ({ page }) => {
        await page.goto('/index.php/welcome/section/user');
        await page.waitForLoadState('networkidle');

        // Use btn class to target the page-body link, not the nav dropdown item
        const cardLink = page.locator('a.btn[href*="cartes_membre/carte"]');
        await expect(cardLink).toBeVisible();
    });
});
