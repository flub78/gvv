/**
 * @feature Saisie des vols
 *
 * Listes des vols planeur et avion : le lien vers la fiche de l'aéronef
 * n'est proposé qu'à ceux qui peuvent l'ouvrir.
 *
 * Les aéronefs et les vols sont créés par le test et supprimés à la fin.
 *
 * Usage :
 *   npx playwright test tests/vols-lien-fiche-aeronef.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { creerAvionTest } = require('./helpers/avionTest');

const SECTION = 1;
const PILOTE = 'testplanchiste';

test.describe('Listes des vols : lien vers la fiche de l\'aéronef', () => {
    test.describe.configure({ mode: 'serial' });

    let db;
    let avion;
    let planeur;

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
        avion = await creerAvionTest(SECTION);
        planeur = avion.immat.replace('F-PW', 'F-PG');
        await db.query(
            'INSERT INTO machinesp (mpconstruc, mpmodele, mpimmat, club) ' +
            "VALUES ('Playwright', 'Test', ?, ?)", [planeur, SECTION]);
        await db.query('INSERT INTO volsp SET ?', [{
            vpdate: new Date(), vppilid: PILOTE, vpmacid: planeur,
            vpcdeb: 10, vpcfin: 11, vpduree: 60, vpdc: 0, vpcategorie: 0, vpticcolle: 0,
            club: SECTION }]);
        await db.query('INSERT INTO volsa SET ?', [{
            vadate: new Date(), vapilid: PILOTE, vamacid: avion.immat,
            vacdeb: 1, vacfin: 2, vaduree: 1, vadc: 0, vacategorie: 0, vahdeb: 10, vahfin: 11,
            club: SECTION }]);
    });

    test.afterAll(async () => {
        if (planeur) {
            await db.query('DELETE FROM volsp WHERE vpmacid = ?', [planeur]);
            await db.query('DELETE FROM machinesp WHERE mpimmat = ?',
                [planeur]);
        }
        if (avion) await avion.retirer();   // supprime aussi ses vols
        await db.end();
    });

    /**
     * Ouvre une liste de vols et rend la ligne du vol de l'aéronef. Seuls
     * ceux qui saisissent des vols ont un champ de recherche ; les autres
     * trient la liste par date pour amener le vol du jour en tête.
     */
    async function ligneDuVol(page, liste, immat) {
        await page.goto(`/index.php/${liste}/page`);
        const ligne = page.locator('tr', { hasText: immat });
        const recherche = page.locator('.dataTables_filter input');
        await expect(async () => {
            if (await recherche.count()) {
                await recherche.first().fill('');
                await recherche.first().pressSequentially(immat);
            } else if (!await ligne.count()) {
                await page.locator('th', { hasText: /^\s*Date/ }).first()
                    .click();
            }
            await expect(ligne).toHaveCount(1, { timeout: 2000 });
        }, `${liste} : vol affiché`).toPass({ timeout: 15000 });
        return ligne;
    }

    async function login(page, username) {
        const loginPage = new LoginPage(page);
        await loginPage.open();
        await loginPage.login(username, 'password', String(SECTION));
    }

    /**
     * Scénario: Le planchiste voit l'aéronef d'un vol sans lien vers sa fiche
     *   Étant donné un vol en planeur et un vol en avion
     *   Et un planchiste, qui ne peut pas ouvrir la fiche d'un aéronef
     *   Quand il consulte la liste des vols planeur puis celle des vols avion
     *   Alors l'immatriculation de l'aéronef est affichée sans lien
     */
    test('flight logger sees the aircraft without a link', async ({ page }) => {
        await login(page, 'testplanchiste');
        for (const [liste, fiche, immat] of [
            ['vols_planeur', 'planeur', planeur],
            ['vols_avion', 'avion', avion.immat]]) {
            const ligne = await ligneDuVol(page, liste, immat);
            await expect(ligne.locator(`a[href*="/${fiche}/edit/"]`), liste)
                .toHaveCount(0);
        }
    });

    /**
     * Scénario: Un membre du CA ouvre la fiche d'un aéronef depuis un vol
     *   Étant donné un vol en planeur et un vol en avion
     *   Et un membre du conseil d'administration
     *   Quand il suit le lien de l'aéronef dans chaque liste de vols
     *   Alors la fiche de l'aéronef s'ouvre
     */
    test('board member opens the aircraft from a flight', async ({ page }) => {
        await login(page, 'testca');
        for (const [liste, fiche, immat] of [
            ['vols_planeur', 'planeur', planeur],
            ['vols_avion', 'avion', avion.immat]]) {
            const ligne = await ligneDuVol(page, liste, immat);
            await ligne.locator(`a[href$="/${fiche}/edit/${immat}"]`).click();
            await expect(page).toHaveURL(new RegExp(`/${fiche}/edit/${immat}`));
            await expect(page.locator('body')).not
                .toContainText('Accès non autorisé');
        }
    });
});
