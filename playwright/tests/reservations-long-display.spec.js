/**
 * @feature Réservations
 *
 * Réservations et indisponibilités longues dans le calendrier : enregistrées
 * telles que saisies, et affichées sur chaque semaine et chaque mois qu'elles
 * couvrent, même quand elles débordent de la période affichée.
 *
 * Les réservations de test sont créées par l'application (comme depuis le
 * formulaire) et supprimées à la fin, y compris en cas d'échec.
 *
 * Utilisateur : panoramix (administrateur du club), section Avion.
 *
 * Usage :
 *   cd playwright && npx playwright test tests/reservations-long-display.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { csrfPost } = require('./helpers/csrf');

const ADMIN = 'panoramix';
const AVION_SECTION = '3';
const MARQUE = `long-${Date.now()}`;

function pad(n) { return String(n).padStart(2, '0'); }
function ymd(d) { return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`; }
function addDays(d, n) { const r = new Date(d); r.setDate(r.getDate() + n); return r; }
function monday(d) { const r = new Date(d); r.setHours(0, 0, 0, 0); r.setDate(r.getDate() - ((r.getDay() + 6) % 7)); return r; }

// Indisponibilité de trois mois, du 15 du mois M+2 au 15 du mois M+5
const now = new Date();
const UNAV_START = new Date(now.getFullYear(), now.getMonth() + 2, 15, 8, 0, 0);
const UNAV_END = addDays(UNAV_START, 92);
// Réservation de dix jours, du jeudi au samedi de la semaine suivante, à M+7
const RES_START = addDays(monday(new Date(now.getFullYear(), now.getMonth() + 7, 10)), 3);
const RES_END = addDays(RES_START, 9);

async function openSession(browser) {
    const page = await browser.newPage();
    const lp = new LoginPage(page);
    await lp.open();
    await lp.login(ADMIN, 'password', AVION_SECTION);
    await lp.verifyLoggedIn();
    // Page du planning : elle expose l'adresse de l'application et la liste des aéronefs
    await page.goto('/index.php/reservations/timeline');
    await page.waitForLoadState('networkidle');
    const ctx = await page.evaluate(() => ({
        baseUrl: CONFIG.baseUrl,
        aircraftIds: Object.keys((typeof OPTIONS !== 'undefined' && OPTIONS.aircraft) || {}),
    }));
    return { page, ...ctx };
}

async function enregistrer(session, form) {
    for (const aircraftId of session.aircraftIds) {
        const resp = await csrfPost(session.page, session.baseUrl + '/reservations/update_reservation', {
            form: Object.assign({ reservation_id: '', aircraft_id: aircraftId, instructor_member_id: '' }, form),
        });
        const data = JSON.parse(await resp.text());
        if (data.success) return data.reservation_id;
    }
    throw new Error('Aucun aéronef libre pour la réservation de test');
}

/** Ouvre le calendrier dans une vue donnée et avance jusqu'à ce que la date cible soit affichée */
async function afficher(page, vue, cible) {
    await page.addInitScript((v) => localStorage.setItem('reservationsCalendarView', v), vue);
    await page.goto('/index.php/reservations');
    await page.waitForLoadState('networkidle');
    const jour = vue === 'dayGridMonth'
        ? `td.fc-daygrid-day[data-date="${ymd(cible)}"]:not(.fc-day-other)`
        : `.fc-timegrid-col[data-date="${ymd(cible)}"]`;
    for (let i = 0; i < 60 && await page.locator(jour).count() === 0; i++) {
        await page.click('.fc-next-button');
    }
    await expect(page.locator(jour)).toHaveCount(1);
    await page.waitForLoadState('networkidle');
}

test.describe('Réservations longues', () => {
    test.describe.configure({ mode: 'serial' });
    let session;
    const ids = {};

    test.beforeAll(async ({ browser }) => {
        session = await openSession(browser);
        ids.indisponibilite = await enregistrer(session, {
            pilot_member_id: '',
            start_datetime: `${ymd(UNAV_START)} 08:00:00`,
            end_datetime: `${ymd(UNAV_END)} 18:00:00`,
            notes: MARQUE,
            status: 'unavailable',
        });
        ids.reservation = await enregistrer(session, {
            pilot_member_id: ADMIN,
            start_datetime: `${ymd(RES_START)} 09:00:00`,
            end_datetime: `${ymd(RES_END)} 17:00:00`,
            notes: MARQUE,
            status: 'reservation',
        });
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            // Traces laissées par l'enregistrement : agenda Google et rappels
            for (const table of ['agenda_google_file', 'reservation_reminder_log']) {
                await db.execute(
                    `DELETE FROM ${table} WHERE reservation_id IN (SELECT id FROM reservations WHERE notes = ?)`,
                    [MARQUE]);
            }
            await db.execute('DELETE FROM reservations WHERE notes = ?', [MARQUE]);
        } finally {
            await db.end();
        }
        if (session) await session.page.close();
    });

    /**
     * Scénario: Les réservations longues sont enregistrées telles que saisies
     *   Étant donné un administrateur du club
     *   Quand il bloque un avion pendant trois mois et réserve un avion pendant dix jours
     *   Alors les deux sont enregistrées avec leurs dates et heures de début et de fin
     */
    test('long reservations are stored as entered', async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            const [rows] = await db.execute(
                'SELECT id, start_datetime, end_datetime, status FROM reservations WHERE notes = ? ORDER BY start_datetime',
                [MARQUE]);
            const parId = Object.fromEntries(rows.map((r) => [String(r.id), r]));
            const indispo = parId[String(ids.indisponibilite)];
            const resa = parId[String(ids.reservation)];
            expect(indispo.status).toBe('unavailable');
            expect(ymd(indispo.start_datetime)).toBe(ymd(UNAV_START));
            expect(ymd(indispo.end_datetime)).toBe(ymd(UNAV_END));
            expect(resa.status).toBe('reservation');
            expect(ymd(resa.start_datetime)).toBe(ymd(RES_START));
            expect(ymd(resa.end_datetime)).toBe(ymd(RES_END));
        } finally {
            await db.end();
        }
    });

    /**
     * Scénario: Une indisponibilité de trois mois apparaît sur chaque mois qu'elle couvre
     *   Étant donné un avion bloqué pendant trois mois, à partir du milieu d'un mois
     *   Quand on affiche le calendrier mensuel du mois où elle commence, du mois suivant, entièrement couvert, et du mois où elle finit
     *   Alors l'indisponibilité apparaît sur chacun de ces mois
     */
    test('a three-month unavailability shows on every month', async () => {
        for (const mois of [UNAV_START, addDays(UNAV_START, 31), UNAV_END]) {
            await afficher(session.page, 'dayGridMonth', mois);
            await expect(session.page.locator('.fc-event', { hasText: MARQUE }).first(),
                `mois de ${ymd(mois)}`).toBeVisible();
        }
    });

    /**
     * Scénario: Une réservation de dix jours apparaît sur chaque semaine qu'elle couvre
     *   Étant donné une réservation du jeudi au samedi de la semaine suivante
     *   Quand on affiche le calendrier de la semaine où elle commence, puis de celle où elle finit
     *   Alors la réservation apparaît sur les deux semaines
     *   Et elle apparaît aussi sur le calendrier du mois
     */
    test('a ten-day reservation shows on each week and on the month', async () => {
        for (const semaine of [RES_START, RES_END]) {
            await afficher(session.page, 'timeGridWeek', semaine);
            await expect(session.page.locator('.fc-event', { hasText: MARQUE }).first(),
                `semaine du ${ymd(semaine)}`).toBeVisible();
        }
        await afficher(session.page, 'dayGridMonth', RES_START);
        await expect(session.page.locator('.fc-event', { hasText: MARQUE }).first()).toBeVisible();
    });
    /**
     * Scénario: Une réservation de plusieurs jours apparaît sur le planning de chaque journée
     *   Étant donné une réservation de dix jours
     *   Quand on affiche le planning d'une journée au milieu de la réservation
     *   Alors la réservation y apparaît
     *   Mais le planning du lendemain de sa fin ne la montre pas
     */
    test('a ten-day reservation shows on the daily timeline', async () => {
        const page = session.page;
        await page.goto(`/index.php/reservations/timeline?date=${ymd(addDays(RES_START, 4))}`);
        await page.waitForLoadState('networkidle');
        await expect(page.locator(`.reservation-event[data-event-id="${ids.reservation}"]`)).toBeVisible();

        await page.goto(`/index.php/reservations/timeline?date=${ymd(addDays(RES_END, 1))}`);
        await page.waitForLoadState('networkidle');
        await expect(page.locator(`.reservation-event[data-event-id="${ids.reservation}"]`)).toHaveCount(0);
    });

    /**
     * Scénario: Un clic sur une réservation du planning montre son détail
     *   Étant donné une réservation affichée sur le planning d'une journée
     *   Quand on clique dessus
     *   Alors son détail s'ouvre, avec les observations saisies
     */
    test('clicking a reservation on the timeline opens its details', async () => {
        const page = session.page;
        await page.goto(`/index.php/reservations/timeline?date=${ymd(addDays(RES_START, 4))}`);
        await page.waitForLoadState('networkidle');
        await page.locator(`.reservation-event[data-event-id="${ids.reservation}"]`).click();
        await expect(page.locator('#eventNotes')).toBeVisible();
        await expect(page.locator('#eventNotes')).toHaveValue(MARQUE);
    });
});
