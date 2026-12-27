/**
 * Smoke test for the Maintenance module — Bulletins de service (Phase 5, Etape 5.5)
 *
 * Prerequisites:
 *   - obelix user exists with mecano role in section Planeur (id=1)
 *   - asterix user exists WITHOUT mecano role (any section)
 *     See bin/create_test_users.sh
 */

const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { csrfPost } = require('./helpers/csrf');
const { removeBulletins } = require('./helpers/maintenanceCleanup');

const LOGIN_URL = '/index.php/auth/login';
const MECANO_USER = { username: 'obelix', password: 'password' };
const PLANEUR_SECTION = '1';
const BULLETIN_DESCRIPTION = 'Bulletin smoke test';

async function login(page, user) {
    await page.goto(LOGIN_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', user.username);
    await page.fill('input[name="password"]', user.password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function switchToPlaneurSection(page) {
    await csrfPost(page, '/index.php/user_roles_per_section/set_section', {
        form: { section: PLANEUR_SECTION, current_url: '/index.php/welcome' }
    });
}

test.describe('Maintenance - Bulletins de service (mecano)', () => {
    // Un seul processus pour tout le fichier : sinon chacun exécute le
    // nettoyage ci-dessous et supprime le bulletin que l'autre utilise
    test.describe.configure({ mode: 'default' });

    // Bulletin déposé, son statut et son fichier : supprimés même en cas
    // d'échec, et restes d'une exécution interrompue purgés avant.
    test.beforeAll(async () => { await removeBulletins([BULLETIN_DESCRIPTION]); });
    test.afterAll(async () => { await removeBulletins([BULLETIN_DESCRIPTION]); });

    /**
     * @feature Maintenance des aéronefs
     * Scénario: Un mécanicien dépose un bulletin de service et le marque traité
     *   Étant donné un mécanicien de la section planeur
     *   Quand il dépose un bulletin de service pour un aéronef de la section
     *   Alors le bulletin apparaît dans la liste avec l'état « À traiter »
     *   Quand il le passe à l'état « Traité »
     *   Alors le nouvel état est affiché
     */
    test('mecano can upload a bulletin and change its status', async ({ page }) => {
        await login(page, MECANO_USER);
        await switchToPlaneurSection(page);

        await page.goto('/index.php/maintenance_bulletins');
        await page.waitForLoadState('networkidle');
        const aeronefOptions = await page.locator('#machine_immat_select option').all();
        expect(aeronefOptions.length).toBeGreaterThan(1);
        const aeronefValue = await aeronefOptions[1].getAttribute('value');

        await page.goto('/index.php/maintenance_bulletins/upload_form/' + aeronefValue);
        await page.waitForLoadState('networkidle');

        const fixturePath = path.join(__dirname, 'fixtures-tmp-bulletin.pdf');
        fs.writeFileSync(fixturePath, '%PDF-1.4 smoke test bulletin');
        await page.setInputFiles('#bulletin_file', fixturePath);
        await page.fill('#description', BULLETIN_DESCRIPTION);
        await page.click('button[type="submit"]');
        await page.waitForLoadState('networkidle');
        fs.unlinkSync(fixturePath);

        await expect(page.locator('.alert-success')).toBeVisible();
        await expect(page.locator('body')).toContainText(BULLETIN_DESCRIPTION);
        await expect(page.locator('body')).toContainText('À traiter');

        // Change status to "Traité"
        await page.selectOption('select[name="statut"]', 'traite');
        await page.click('button:has-text("Enregistrer")');
        await page.waitForLoadState('networkidle');
        await expect(page.locator('.alert-success')).toBeVisible();
        await expect(page.locator('body')).toContainText('Traité');
    });

    /**
     * @feature Maintenance des aéronefs
     * Scénario: Un membre qui n'est pas mécanicien ne voit pas les bulletins
     *   Étant donné un membre sans rôle de mécanicien
     *   Quand il ouvre la page des bulletins de service
     *   Alors l'accès lui est refusé
     */
    test('non-mecano user is denied access', async ({ page }) => {
        await login(page, { username: 'asterix', password: 'password' });
        await page.goto('/index.php/maintenance_bulletins');
        await page.waitForLoadState('networkidle');
        await expect(page.locator('body')).toContainText(/r.serv.|interdit|403/i);
    });
});
