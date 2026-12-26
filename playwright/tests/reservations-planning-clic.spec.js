/**
 * @feature Réservations
 *
 * Planning de la journée : un clic consulte une réservation, seul un vrai
 * déplacement la modifie.
 *
 * Les réservations de test sont créées par l'application et supprimées à la
 * fin de chaque test, y compris en cas d'échec.
 *
 * Utilisateur : panoramix (administrateur du club), section Avion.
 *
 * Usage :
 *   cd playwright && npx playwright test tests/reservations-planning-clic.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { csrfPost } = require('./helpers/csrf');
const { deleteReservations } = require('./helpers/reservationsCleanup');

const ADMIN = 'panoramix';
const AVION_SECTION = '3';
const TIMELINE_URL = '/index.php/reservations/timeline';
const PIXELS_PAR_HEURE = 60;

function jour(decalage) {
    const d = new Date();
    d.setDate(d.getDate() + 500 + decalage);
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

test.describe('Planning : clic et déplacement', () => {
    test.describe.configure({ mode: 'default' });
    let id;
    let alertes;
    let envois;

    test.beforeEach(async ({ page }) => {
        id = null;
        alertes = [];
        envois = [];
        page.on('dialog', async (d) => {
            alertes.push(d.message());
            await d.dismiss();
        });
        page.on('request', (r) => envois.push(r));
        const lp = new LoginPage(page);
        await lp.open();
        await lp.login(ADMIN, 'password', AVION_SECTION);
        await lp.verifyLoggedIn();
    });

    test.afterEach(async () => {
        await Promise.all(envois.map((r) => r.response()));
        await deleteReservations([id]);
    });

    async function reserver(page, debut, fin) {
        await page.goto(TIMELINE_URL);
        await page.waitForLoadState('networkidle');
        const ctx = await page.evaluate(() => ({
            baseUrl: CONFIG.baseUrl, avions: Object.keys(OPTIONS.aircraft),
        }));
        for (const avion of ctx.avions) {
            const resp = await csrfPost(page, ctx.baseUrl + '/reservations/update_reservation', {
                form: {
                    reservation_id: '', aircraft_id: avion, pilot_member_id: ADMIN,
                    start_datetime: debut, end_datetime: fin,
                    instructor_member_id: '', notes: 'PW clic planning', status: 'reservation',
                },
            });
            const data = JSON.parse(await resp.text());
            if (data.success) {
                id = data.reservation_id;
                return;
            }
        }
        throw new Error('Aucun avion libre pour la réservation de test');
    }

    async function afficher(page, date) {
        await page.goto(`${TIMELINE_URL}?date=${date}`);
        await page.waitForLoadState('networkidle');
        const barre = page.locator(`.reservation-event[data-event-id="${id}"]`);
        await expect(barre).toBeVisible();
        return barre;
    }

    /** Appuie au début de la barre, glisse de dx pixels et relâche */
    async function glisser(page, barre, dx) {
        await barre.scrollIntoViewIfNeeded();
        const boite = await barre.boundingBox();
        const x = boite.x + 15;
        const y = boite.y + boite.height / 2;
        await page.mouse.move(x, y);
        await page.mouse.down();
        await page.mouse.move(x + dx, y, { steps: 5 });
        await page.mouse.up();
    }

    async function dates() {
        const db = await mysql.createConnection({ ...DB_CONFIG, dateStrings: true });
        try {
            const [[r]] = await db.execute(
                'SELECT start_datetime, end_datetime FROM reservations WHERE id = ?', [id]);
            return [r.start_datetime, r.end_datetime];
        } finally {
            await db.end();
        }
    }

    /** Laisse finir les échanges en cours ; le nombre de modifications demandées */
    async function modifications(page) {
        await page.waitForTimeout(500);
        await Promise.all(envois.map((r) => r.response()));
        return envois.filter((r) => r.url().includes('/on_event_drop')).length;
    }

    /**
     * Scénario: Consulter une réservation de plusieurs jours ne change pas ses dates
     *   Étant donné une réservation de dix jours
     *   Quand on affiche le planning de son premier jour, d'un jour du milieu puis de son dernier jour
     *   Et qu'on clique à chaque fois sur la réservation
     *   Alors son détail s'ouvre sans message d'erreur
     *   Et ses dates de début et de fin restent les mêmes
     */
    test('clicking a multi-day reservation keeps its dates', async ({ page }) => {
        const attendu = [`${jour(0)} 09:00:00`, `${jour(9)} 17:00:00`];
        await reserver(page, ...attendu);
        for (const j of [0, 4, 9]) {
            const barre = await afficher(page, jour(j));
            await barre.click();
            await expect(page.locator('#eventNotes')).toHaveValue('PW clic planning');
            expect(await modifications(page), `jour ${j}`).toBe(0);
            expect(alertes, `jour ${j}`).toEqual([]);
            expect(await dates(), `jour ${j}`).toEqual(attendu);
        }
    });

    /**
     * Scénario: Consulter une réservation ne la fait pas passer pour modifiée
     *   Étant donné une réservation d'une heure
     *   Quand on clique dessus dans le planning, même si la souris bouge à peine
     *   Alors son détail s'ouvre
     *   Et aucune modification n'est enregistrée
     */
    test('clicking a reservation is not a change', async ({ page }) => {
        const attendu = [`${jour(0)} 09:00:00`, `${jour(0)} 10:00:00`];
        await reserver(page, ...attendu);
        const barre = await afficher(page, jour(0));
        await glisser(page, barre, 3);
        await expect(page.locator('#eventNotes')).toHaveValue('PW clic planning');
        expect(await modifications(page)).toBe(0);
        expect(await dates()).toEqual(attendu);
    });

    /**
     * Scénario: Une réservation qui dépasse la journée affichée ne se déplace pas à la souris
     *   Étant donné une réservation de dix jours
     *   Quand on la fait glisser dans le planning de son dernier jour
     *   Alors un message invite à changer ses dates dans le formulaire
     *   Et ses dates restent les mêmes
     */
    test('a multi-day reservation cannot be dragged', async ({ page }) => {
        const attendu = [`${jour(0)} 09:00:00`, `${jour(9)} 17:00:00`];
        await reserver(page, ...attendu);
        const barre = await afficher(page, jour(9));
        await glisser(page, barre, 2 * PIXELS_PAR_HEURE);
        await expect(page.locator('#reservationMessages')).toContainText('formulaire');
        expect(await modifications(page)).toBe(0);
        expect(await dates()).toEqual(attendu);
    });

    /**
     * Scénario: Une réservation de la journée se déplace à la souris
     *   Étant donné une réservation de 9 h à 10 h
     *   Quand on la fait glisser de deux heures vers la droite dans le planning
     *   Alors elle est enregistrée de 11 h à 12 h
     */
    test('a same-day reservation can be dragged', async ({ page }) => {
        await reserver(page, `${jour(0)} 09:00:00`, `${jour(0)} 10:00:00`);
        const barre = await afficher(page, jour(0));
        await glisser(page, barre, 2 * PIXELS_PAR_HEURE);
        expect(await modifications(page)).toBe(1);
        expect(alertes).toEqual([]);
        expect(await dates()).toEqual([`${jour(0)} 11:00:00`, `${jour(0)} 12:00:00`]);
    });
});
