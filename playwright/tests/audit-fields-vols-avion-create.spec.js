/**
 * Lot 5 (doc/plans/journalisation_crud_plan.md §2.3) — regression test.
 *
 * Bug: Common_Model::inject_audit_fields() used a plain isset() guard. A field
 * absent from the submitted HTML form comes back from CodeIgniter's
 * $this->input->post($field) as boolean FALSE (not NULL). Gvv_Controller::
 * form2database() puts that FALSE straight into the data array for every raw
 * DB column of the table — including created_at/created_by, which are never
 * rendered as inputs. isset(FALSE) is TRUE, so the auto-population was
 * silently skipped: every flight entered through the real web form got
 * created_at = '0000-00-00 00:00:00' and created_by = '0'.
 *
 * A model-level test cannot catch this (calling create() directly never
 * reproduces the FALSE values that only form2database() injects) — this must
 * go through the real HTML form.
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/audit-fields-vols-avion-create.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { sectionOuPremiere } = require('./helpers/clubDonnees');
const LoginPage = require('./helpers/LoginPage');
const { deleteViaApp } = require('./helpers/csrf');
const { creerAvionTest } = require('./helpers/avionTest');

const CREATE_URL = '/index.php/vols_avion/create';

const ADMIN = { username: 'testadmin', password: 'password' };
const PILOT_LOGIN = 'obelix';
// Avion facturable créé par le test, dans la section Planeur (1) quand le
// club l'a, sinon dans sa première section
let MACHINE;
let SECTION;
let avion;

async function mysqlRows(sql, params = []) {
    const db = await mysql.createConnection({ ...DB_CONFIG, rowsAsArray: true });
    try {
        const [rows] = await db.query(sql, params);
        if (!Array.isArray(rows)) return [];
        return rows.map((r) => r.map((v) => (v === null ? null : String(v))));
    } finally {
        await db.end();
    }
}

async function login(page, user) {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(user.username, user.password, String(SECTION));
}

async function selectOptionIfExists(page, selector, value) {
    const option = page.locator(`${selector} option[value="${value}"]`);
    await expect(option, `Missing option ${value} for selector ${selector}`).toHaveCount(1);
    await page.selectOption(selector, String(value));
}

async function createFlightViaForm(page, uniqueTag) {
    await page.goto(CREATE_URL);
    await page.locator('input[name="vadate"]').waitFor();

    const today = new Date().toISOString().slice(0, 10);
    const dateFr = today.split('-').reverse().join('/');
    await page.fill('input[name="vadate"]', dateFr);

    await selectOptionIfExists(page, 'select[name="vamacid"]', MACHINE);
    await selectOptionIfExists(page, 'select[name="vapilid"]', PILOT_LOGIN);
    await page.selectOption('select[name="vacategorie"]', '0');

    await page.fill('input[name="vahdeb"]', '10:00');
    await page.fill('input[name="vahfin"]', '11:00');
    await page.fill('input[name="vaatt"]', '1');

    // Base the horamètre on the machine's last recorded value, like the ULM billing spec does,
    // to satisfy any consistency validation on vacdeb/vacfin.
    const lastVacfin = await mysqlRows(
        'SELECT IFNULL(MAX(vacfin), 0) FROM volsa WHERE vamacid = ?', [MACHINE]);
    const vacdeb = Number.parseFloat(lastVacfin[0][0]) || 0;
    const vacfin = Math.round((vacdeb + 1) * 100) / 100;

    await page.evaluate((args) => {
        const debut = document.querySelector('input[name="vacdeb"]');
        const fin = document.querySelector('input[name="vacfin"]');
        const duree = document.querySelector('input[name="vaduree"]');
        if (debut) debut.value = args.vacdeb;
        if (fin) fin.value = args.vacfin;
        if (duree) duree.value = '1';
    }, { vacdeb: String(vacdeb), vacfin: String(vacfin) });

    await page.fill('textarea[name="vaobs"], input[name="vaobs"]', uniqueTag);

    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('domcontentloaded');

    const bodyText = await page.textContent('body');
    expect(bodyText).not.toContain('Fatal error');
    expect(bodyText).not.toContain('A PHP Error was encountered');
    expect(bodyText).not.toContain('An uncaught Exception was encountered');

    let row = [];
    await expect.poll(
        async () => {
            row = await mysqlRows(
                'SELECT vaid, created_by, CAST(created_at AS CHAR) FROM volsa WHERE vaobs = ?',
                [uniqueTag]);
            return row.length;
        },
        { message: `Flight not found in volsa for vaobs=${uniqueTag}`, timeout: 5000 }
    ).toBeGreaterThan(0);

    return { vaid: row[0][0], createdBy: row[0][1], createdAt: row[0][2] };
}

test.describe('Lot 5 - created_at/created_by on real vols_avion form submission', () => {
    // Both tests submit a flight for the same pilot/machine/time slot; running them
    // in parallel workers trips the is_person_in_flight()/is_machine_in_flight()
    // overlap check and one submission gets silently rejected.
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(async () => {
        SECTION = await sectionOuPremiere(1);
        avion = await creerAvionTest(SECTION, { tarif: true, modele: 'Audit' });
        MACHINE = avion.immat;
    });

    test.afterAll(async () => {
        if (avion) await avion.retirer();
    });

    /**
     * @feature Saisie des vols
     * Scénario: Un vol saisi garde la trace de qui l'a saisi et quand
     *   Étant donné un administrateur connecté
     *   Quand il saisit un vol avion par le formulaire
     *   Alors le vol enregistré porte la date de saisie et le nom de son auteur
     */
    test('a flight entered through the real create form gets real audit fields, not zero-date/0', async ({ page }) => {
        await login(page, ADMIN);

        const uniqueTag = `PW_AUDIT_LOT5_${Date.now()}`;
        const { vaid, createdBy, createdAt } = await createFlightViaForm(page, uniqueTag);

        try {
            expect(createdAt, 'created_at must not be the zero-date sentinel').not.toBe('0000-00-00 00:00:00');
            expect(createdAt, 'created_at must not be empty/NULL').toBeTruthy();
            expect(createdBy, 'created_by must not be the placeholder "0"').not.toBe('0');
            expect(createdBy, 'created_by must not be empty/NULL').toBeTruthy();
        } finally {
            // Clean up through the application endpoint (not a raw DELETE) so any
            // billing cascade this flight triggered is properly reversed.
            await deleteViaApp(page, 'vols_avion', vaid);
            await page.waitForLoadState('domcontentloaded');
        }
    });

    /**
     * Regression test: found in production after the Lot 5 fix shipped. Editing
     * vols_avion vaid=16631 as its own auto_planchiste owner reset created_by
     * from 'fpeignot' back to '0' and created_at back to the zero-date. The fix
     * only guarded the create() branch of inject_audit_fields(); on update(),
     * form2database() supplies the same poisoned FALSE for created_at/created_by
     * (no HTML input for them either), and it sailed straight into the UPDATE.
     */
    /**
     * @feature Saisie des vols
     * Scénario: Modifier un vol ne change pas qui l'a saisi ni quand
     *   Étant donné un vol avion saisi par un administrateur
     *   Quand il en modifie les observations
     *   Alors la modification est enregistrée
     *   Et la date de saisie et l'auteur d'origine restent inchangés
     */
    test('editing an existing flight through the real form preserves its original created_at/created_by', async ({ page }) => {
        await login(page, ADMIN);

        const uniqueTag = `PW_AUDIT_LOT5_EDIT_${Date.now()}`;
        const created = await createFlightViaForm(page, uniqueTag);

        try {
            await page.goto(`/index.php/vols_avion/edit/${created.vaid}`);
            await page.locator('input[name="vadate"]').waitFor();

            const editedObs = `${uniqueTag}_edited`;
            await page.fill('textarea[name="vaobs"], input[name="vaobs"]', editedObs);
            await page.click('button[type="submit"], input[type="submit"]');
            await page.waitForLoadState('domcontentloaded');

            const bodyText = await page.textContent('body');
            expect(bodyText).not.toContain('Fatal error');
            expect(bodyText).not.toContain('A PHP Error was encountered');

            const row = await mysqlRows(
                'SELECT created_by, CAST(created_at AS CHAR), vaobs FROM volsa WHERE vaid = ?',
                [Number(created.vaid)]);
            expect(row.length, 'Flight should still exist after edit').toBeGreaterThan(0);
            const [createdByAfter, createdAtAfter, vaobsAfter] = row[0];

            expect(vaobsAfter, 'the edit itself must have been applied').toBe(editedObs);
            expect(createdAtAfter, 'created_at must survive an edit unchanged').toBe(created.createdAt);
            expect(createdByAfter, 'created_by must survive an edit unchanged').toBe(created.createdBy);
        } finally {
            await deleteViaApp(page, 'vols_avion', created.vaid);
            await page.waitForLoadState('domcontentloaded');
        }
    });
});
