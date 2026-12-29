/**
 * Smoke test for the Maintenance module — Equipements (Phase 5, Etape 5.1)
 *
 * Prerequisites:
 *   - obelix user exists with mecano role in section Planeur (id=1)
 *     See bin/create_test_users.sh
 *
 * @feature Maintenance des aéronefs
 */

const { test, expect } = require('@playwright/test');
const { csrfPost } = require('./helpers/csrf');
const { removeEquipements } = require('./helpers/maintenanceCleanup');

const LOGIN_URL = '/index.php/auth/login';
const MECANO_USER = { username: 'obelix', password: 'password' };
const PLANEUR_SECTION = '1';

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

test.describe('Maintenance - Equipements (mecano)', () => {

    // Données créées par les tests, supprimées même en cas d'échec
    const createdEquipements = [];

    test.afterAll(async () => {
        await removeEquipements(createdEquipements);
    });

    /**
     * @feature Maintenance des aéronefs
     * Scénario: Un mécanicien gère un équipement d'aéronef
     *   Étant donné un mécanicien de la section
     *   Quand il crée un équipement, le modifie, tente de le transférer vers un autre aéronef puis le désactive
     *   Alors chaque action donne un résultat visible
     *   Et un transfert impossible est expliqué plutôt qu'ignoré
     */
    test('mecano can create, edit, transfer and deactivate an equipement', async ({ page }) => {
        await login(page, MECANO_USER);
        await switchToPlaneurSection(page);

        // Liste (vide ou non)
        await page.goto('/index.php/maintenance_equipements');
        await page.waitForLoadState('networkidle');
        await expect(page.locator('h3')).toContainText('quipements');

        // Creation
        await page.goto('/index.php/maintenance_equipements/create');
        await page.waitForLoadState('networkidle');
        const nom = 'Parachute smoke ' + Date.now();
        createdEquipements.push(nom);
        await page.fill('#nom', nom);
        const aeronefOptions = await page.locator('#aeronef_id option').all();
        expect(aeronefOptions.length).toBeGreaterThan(1);
        const firstAeronefValue = await aeronefOptions[1].getAttribute('value');
        await page.selectOption('#aeronef_id', firstAeronefValue);
        await page.fill('#description', 'Equipement cree par le smoke test');
        await page.click('button[type="submit"]');
        await page.waitForLoadState('networkidle');

        // Doit apparaitre dans la liste
        await expect(page.locator('body')).toContainText(nom);
        await expect(page.locator('.alert-success')).toBeVisible();

        // Edition
        const row = page.locator('tr', { hasText: nom });
        await row.locator('a[title="Modifier"]').click();
        await page.waitForLoadState('networkidle');
        await page.fill('#description', 'Description modifiee par le smoke test');
        await page.click('button[type="submit"]');
        await page.waitForLoadState('networkidle');
        await expect(page.locator('.alert-success')).toBeVisible();

        // Transfert
        const rowAfterEdit = page.locator('tr', { hasText: nom });
        await rowAfterEdit.locator('a[title="Transférer"]').click();
        await page.waitForLoadState('networkidle');
        await expect(page.locator('h3')).toContainText('Transf');

        // Le selecteur ne propose que les aeronefs actifs de la section active,
        // hors aeronef d'origine (cf doc/bugs/tests_errors_2026-09-14_plan.md) :
        // selon le nombre d'aeronefs actifs dans la section de test, une cible
        // peut ou non etre disponible. Dans les deux cas le resultat doit etre
        // explicite pour l'utilisateur (jamais un echec silencieux).
        const hasTarget = await page.locator('#nouvel_aeronef_id').count() > 0;
        if (hasTarget) {
            const targetOptions = await page.locator('#nouvel_aeronef_id option').all();
            let targetValue = null;
            for (const opt of targetOptions) {
                const v = await opt.getAttribute('value');
                if (v) {
                    targetValue = v;
                    break;
                }
            }
            expect(targetValue).not.toBeNull();
            await page.selectOption('#nouvel_aeronef_id', targetValue);
            await page.check('#confirmation');
            await page.click('button[type="submit"]');
            await page.waitForLoadState('networkidle');
            await expect(page.locator('.alert-success')).toBeVisible();
            await expect(page.locator('body')).toContainText(targetValue);
        } else {
            await expect(page.locator('.alert-warning')).toBeVisible();
            await page.goto('/index.php/maintenance_equipements');
            await page.waitForLoadState('networkidle');
        }

        // Desactivation
        const rowAfterTransfer = page.locator('tr', { hasText: nom });
        page.once('dialog', dialog => dialog.accept());
        await rowAfterTransfer.locator('a[title="Désactiver"]').click();
        await page.waitForLoadState('networkidle');
        await expect(page.locator('.alert-success')).toBeVisible();

        const rowAfterDeactivate = page.locator('tr', { hasText: nom });
        await expect(rowAfterDeactivate).toContainText('Inactif');
    });

    /**
     * Scénario: Un membre qui n'est pas mécanicien n'accède pas aux équipements
     *   Étant donné un membre qui n'est mécanicien d'aucune section
     *   Quand il veut ouvrir les équipements
     *   Alors l'accès lui est refusé
     */
    test('non-mecano user is denied access', async ({ page }) => {
        // asterix has no mecano role in any section
        await login(page, { username: 'asterix', password: 'password' });
        await page.goto('/index.php/maintenance_equipements');
        await page.waitForLoadState('networkidle');
        await expect(page.locator('body')).toContainText(/r.serv.|interdit|403/i);
    });
});
