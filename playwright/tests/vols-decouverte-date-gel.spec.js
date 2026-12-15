/**
 * Vols de découverte et date de gel : la date de vente (date comptable du bon et
 * du débit éventuel) ne peut ni être dans une période clôturée à la création, ni
 * y entrer, ni en sortir. Les autres modifications d'un bon vendu avant la date
 * de gel restent permises (le vol d'un bon vendu l'an dernier doit pouvoir être saisi).
 *
 * Nettoyage : les bons créés sont supprimés avec leur débit éventuel (helpers/vdCleanup) ;
 * le bon clôturé existant utilisé pour le cas accepté est restauré à l'identique.
 *
 * Usage:
 *   cd playwright
 *   npx playwright test tests/vols-decouverte-date-gel.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { deleteTestVds } = require('./helpers/vdCleanup');
const { creerProduitVd } = require('./helpers/vdProduit');
const { sectionOuPremiere } = require('./helpers/clubDonnees');

const { DB_CONFIG } = require('./helpers/gvv-config');

// Section Planeur (1) quand le club l'a, sinon sa première section, et le
// produit de vol de découverte créé par le test dans cette section
let SECTION_ID;
let produit;
const CLOSED_TEXT = 'antérieure ou égale à la date de gel';
const FROM_CLOSED_TEXT = 'vendu dans une période clôturée';

function dbToFr(db) {
    const [y, m, d] = db.split('-');
    return `${d}/${m}/${y}`;
}

function today() {
    const d = new Date();
    return [d.getFullYear(), d.getMonth() + 1, d.getDate()]
        .map((n, i) => String(n).padStart(i ? 2 : 4, '0')).join('-');
}

async function login(page, username) {
    await page.goto('/index.php/auth/logout');
    await page.goto('/index.php/auth/login');
    await page.fill('input[name="username"]', username);
    await page.fill('input[name="password"]', 'password');
    const sectionSelect = page.locator('select[name="section"]');
    if (await sectionSelect.count() > 0
        && await sectionSelect.locator(`option[value="${SECTION_ID}"]`).count() > 0) {
        await sectionSelect.selectOption(String(SECTION_ID));
    }
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
    if (page.url().includes('auth/login')) {
        throw new Error(`Login failed for ${username}`);
    }
}

async function fillCreateForm(page, beneficiaire, dateVente) {
    await page.goto('/index.php/vols_decouverte/create');
    await page.waitForLoadState('networkidle');
    await page.selectOption('select[name="product"]', produit.reference);
    await page.fill('input[name="date_vente"]', dbToFr(dateVente));
    await page.fill('input[name="beneficiaire"]', beneficiaire);
    await page.fill('input[name="de_la_part"]', 'Playwright');
    await page.fill('input[name="beneficiaire_email"]', `pw-vd-gel-${Date.now()}@example.test`);
    await page.fill('input[name="urgence"]', '0600000000');
}

async function submitEdit(page, id, fields) {
    await page.goto(`/index.php/vols_decouverte/edit/${id}`);
    await page.waitForLoadState('networkidle');
    for (const [name, value] of Object.entries(fields)) {
        await page.fill(`input[name="${name}"]`, value);
    }
    await page.click('#validate');
    await page.waitForLoadState('networkidle');
}

test.describe('Vols de découverte et date de gel', () => {
    test.describe.configure({ mode: 'serial' });

    let connection;
    let freezeDate;
    const createdBeneficiaires = [];

    async function vdRows(beneficiaire) {
        const [rows] = await connection.query(
            "SELECT id, DATE_FORMAT(date_vente, '%Y-%m-%d') AS date_vente FROM vols_decouverte WHERE beneficiaire = ?",
            [beneficiaire]);
        return rows;
    }

    test.beforeAll(async () => {
        connection = await mysql.createConnection(DB_CONFIG);
        SECTION_ID = await sectionOuPremiere(1);
        const [rows] = await connection.query(
            "SELECT DATE_FORMAT(date, '%Y-%m-%d') AS d FROM clotures WHERE section = ? ORDER BY date DESC, id DESC LIMIT 1",
            [SECTION_ID]);
        freezeDate = rows.length ? rows[0].d : null;
        if (freezeDate) {
            produit = await creerProduitVd(SECTION_ID);
        }
    });

    test.afterAll(async () => {
        await deleteTestVds(createdBeneficiaires);
        if (produit) await produit.retirer();
        if (connection) await connection.end();
    });

    /**
     * @feature Vols de découverte
     * Scénario: Une vente ne peut pas être datée dans une période close
     *   Étant donné une section dont la comptabilité est close jusqu'à une date
     *   Quand un gestionnaire enregistre la vente d'un bon datée de ce jour-là
     *   Alors la vente est refusée avec un message qui l'explique
     *   Et aucun bon n'est créé
     */
    test('création refusée avec une date de vente dans la période clôturée', async ({ page }) => {
        test.skip(!freezeDate, `Pas de date de gel pour la section ${SECTION_ID}`);
        const beneficiaire = `PW VD GEL CREER ${Date.now()}`;
        createdBeneficiaires.push(beneficiaire);

        await login(page, 'testadmin');
        await fillCreateForm(page, beneficiaire, freezeDate);
        await page.click('#validate');
        await page.waitForLoadState('networkidle');

        await expect(page.locator('body')).toContainText(CLOSED_TEXT);
        expect(await vdRows(beneficiaire)).toHaveLength(0);
    });

    /**
     * @feature Vols de découverte
     * Scénario: Une vente débitée ne peut pas être datée dans une période close
     *   Étant donné une section dont la comptabilité est close jusqu'à une date
     *   Quand un pilote enregistre et se débite la vente d'un bon datée de ce jour-là
     *   Alors la vente est refusée avec un message qui l'explique
     *   Et aucun bon n'est créé
     */
    test('création et débit refusés avec une date de vente dans la période clôturée', async ({ page }) => {
        test.skip(!freezeDate, `Pas de date de gel pour la section ${SECTION_ID}`);
        const beneficiaire = `PW VD GEL DEBIT ${Date.now()}`;
        createdBeneficiaires.push(beneficiaire);

        await login(page, 'agecanonix');
        await fillCreateForm(page, beneficiaire, freezeDate);
        await page.click('button[name="button"][value="create_and_debit"]');
        await page.waitForLoadState('networkidle');

        await expect(page.locator('body')).toContainText(CLOSED_TEXT);
        expect(await vdRows(beneficiaire)).toHaveLength(0);
    });

    /**
     * @feature Vols de découverte
     * Scénario: Un bon vendu après la clôture ne peut pas être antidaté dans la période close
     *   Étant donné un bon vendu aujourd'hui, après la date de clôture
     *   Quand le gestionnaire déplace sa date de vente dans la période close
     *   Alors la modification est refusée et la date reste inchangée
     *   Mais il peut modifier le bénéficiaire sans toucher à la date
     */
    test('bon de la période ouverte : modifiable, mais sa date ne peut pas entrer dans la période clôturée', async ({ page }) => {
        test.skip(!freezeDate, `Pas de date de gel pour la section ${SECTION_ID}`);
        test.skip(today() <= freezeDate, 'La date du jour doit être postérieure à la date de gel');
        const beneficiaire = `PW VD GEL OUVERT ${Date.now()}`;
        createdBeneficiaires.push(beneficiaire);

        await login(page, 'testadmin');
        await fillCreateForm(page, beneficiaire, today());
        await page.click('#validate');
        await page.waitForLoadState('networkidle');
        const created = await vdRows(beneficiaire);
        expect(created).toHaveLength(1);
        const id = created[0].id;

        // Rejeté : date de vente déplacée dans la période clôturée
        await submitEdit(page, id, { date_vente: dbToFr(freezeDate) });
        await expect(page.locator('body')).toContainText(CLOSED_TEXT);
        expect((await vdRows(beneficiaire))[0].date_vente).toBe(today());

        // Accepté : autre champ modifié, date inchangée
        const renamed = `${beneficiaire} MAJ`;
        createdBeneficiaires.push(renamed);
        await submitEdit(page, id, { beneficiaire: renamed });
        await expect(page.locator('body')).not.toContainText(CLOSED_TEXT);
        expect(await vdRows(renamed)).toHaveLength(1);
    });

    /**
     * @feature Vols de découverte
     * Scénario: Un bon vendu dans une période close ne peut pas en sortir
     *   Étant donné un bon vendu le jour de la clôture
     *   Quand le gestionnaire reporte sa date de vente à aujourd'hui
     *   Alors la modification est refusée et la date reste inchangée
     *   Mais il peut enregistrer le bon sans changer sa date
     */
    test('bon vendu dans la période clôturée : sa date ne peut pas en sortir, le reste reste modifiable', async ({ page }) => {
        test.skip(!freezeDate, `Pas de date de gel pour la section ${SECTION_ID}`);
        test.skip(today() <= freezeDate, 'La date du jour doit être postérieure à la date de gel');
        // Bon du test, vendu le jour de la date de gel
        const beneficiaire = `PW VD GEL CLOS ${Date.now()}`;
        createdBeneficiaires.push(beneficiaire);
        const [insert] = await connection.query(
            `INSERT INTO vols_decouverte (date_vente, club, product, saisie_par, beneficiaire,
                                          de_la_part, beneficiaire_email, cancelled)
             VALUES (?, ?, ?, 'playwright', ?, 'Playwright', 'pw-vd-gel@example.test', 0)`,
            [freezeDate, SECTION_ID, produit.reference, beneficiaire]);
        const id = insert.insertId;
        const [[original]] = await connection.query(
            "SELECT DATE_FORMAT(date_vente, '%Y-%m-%d') AS date_vente FROM vols_decouverte WHERE id = ?", [id]);

        await login(page, 'testadmin');

        // Rejeté : date de vente sortie de la période clôturée
        await submitEdit(page, id, { date_vente: dbToFr(today()) });
        await expect(page.locator('body')).toContainText(FROM_CLOSED_TEXT);
        const [[after]] = await connection.query(
            "SELECT DATE_FORMAT(date_vente, '%Y-%m-%d') AS date_vente FROM vols_decouverte WHERE id = ?", [id]);
        expect(after.date_vente).toEqual(original.date_vente);

        // Accepté : enregistrement sans changer la date de vente
        await submitEdit(page, id, {});
        await expect(page.locator('body')).not.toContainText(FROM_CLOSED_TEXT);
        await expect(page.locator('body')).not.toContainText(CLOSED_TEXT);
    });
});
