/**
 * Régression : blocage réservation ULM quand le solde est insuffisant
 *
 * Utilisateur de test : assurancetourix (solde 76,60 € en section ULM)
 * Créé par create_test_users.sh / admin._create_test_gaulois_users()
 *
 * Bugs corrigés dans _check_pilot_balance() :
 *   1. membres.compte = 0 → empty(0) = true → check ignoré
 *   2. condition (is_auto_planchiste || is_proprio) excluait les membres ordinaires
 *   3. Seules les réservations sur l'appareil en cours étaient comptées →
 *      deux réservations courtes sur deux appareils différents passaient chacune
 *      le check individuellement alors que leur coût cumulé dépasse le solde.
 *
 * Règle de blocage : le solde doit couvrir, par réservation, 2/3 du temps
 * réservé, plafonné à 2 h de vol par jour réservé (assouplissement multi-jours).
 * Sur une réservation d'une seule journée de moins de 3 h, le plafond ne
 * s'applique pas et la règle reste « 2/3 du coût ».
 *
 * Usage :
 *   cd playwright && npx playwright test tests/reservations-balance-block.spec.js --reporter=line
 *
 * @feature Réservations
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');
const { csrfPost } = require('./helpers/csrf');
const { deleteReservations } = require('./helpers/reservationsCleanup');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

// Force tous les tests du fichier à s'exécuter séquentiellement sur le même worker
// (les deux scénarios partagent assurancetourix et les mêmes appareils)
test.describe.configure({ mode: 'serial' });

const ULM_SECTION = '2';
const TIMELINE_URL = '/index.php/reservations/timeline';
const PILOT = 'assurancetourix';   // solde 76,60 €, auto_planchiste section 2

const AIRCRAFT_A = 'F-JTVA';  // heure_nynja 108€/h
const AIRCRAFT_B = 'F-JHRV';  // heure_ctl  126€/h
// Scénario 1 : 1h15m A → 2/3 × 1,25h × 108€ = 90€ > 76,60€ → refusé
// Scénario 2 : 0,5h A (2/3 × 0,5h × 108€ = 36€, accepté) puis
//              0,5h B (2/3 × 0,5h × 126€ = 42€) → cumul 78€ > 76,60€ → refusé

// ─── Jour des réservations et cotisation du pilote ──────────────────────────
// Les réservations du test se font un jour où aucun des deux appareils n'est
// déjà réservé, à partir de 14 jours. Une réservation exige une cotisation
// pour son année : le test fournit celle qui manque et la retire à la fin.
const COTISATION_TEST = 'PW cotisation test solde';
let cotisationsCreees = [];
let TEST_DATE = null;   // AAAA-MM-JJ

/** Date locale AAAA-MM-JJ (toISOString donnerait le jour UTC) */
function jourLocal(d) {
    const p = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
}

async function premierJourLibre(db) {
    for (let decalage = 14; decalage < 120; decalage++) {
        const jour = new Date();
        jour.setDate(jour.getDate() + decalage);
        const debut = jourLocal(jour);
        const [[r]] = await db.query(
            'SELECT COUNT(*) AS n FROM reservations WHERE aircraft_id IN (?, ?)'
            + ' AND start_datetime < DATE_ADD(?, INTERVAL 1 DAY) AND end_datetime > ?',
            [AIRCRAFT_A, AIRCRAFT_B, debut, debut]);
        if (Number(r.n) === 0) return debut;
    }
    throw new Error(`aucun jour libre pour ${AIRCRAFT_A} et ${AIRCRAFT_B} dans les 120 jours`);
}

test.beforeAll(async () => {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        TEST_DATE = await premierJourLibre(db);
        const annee = Number(TEST_DATE.slice(0, 4));
        const [lignes] = await db.query(
            'SELECT id FROM licences WHERE pilote = ? AND year = ? AND type = 0', [PILOT, annee]);
        if (lignes.length === 0) {
            const [r] = await db.query(
                'INSERT INTO licences (pilote, type, year, date, comment) VALUES (?, 0, ?, CURDATE(), ?)',
                [PILOT, annee, COTISATION_TEST]);
            cotisationsCreees.push(r.insertId);
        }
    } finally {
        await db.end();
    }
});

test.afterAll(async () => {
    if (cotisationsCreees.length === 0) return;
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        await db.query('DELETE FROM licences WHERE id IN (?)', [cotisationsCreees]);
        cotisationsCreees = [];
    } finally {
        await db.end();
    }
});

// ─── Helpers ────────────────────────────────────────────────────────────────

async function getBaseUrl(browser) {
    const page = await browser.newPage();
    const lp = new LoginPage(page);
    await lp.open();
    await lp.login(PILOT, 'password', ULM_SECTION);
    await lp.verifyLoggedIn();
    await page.goto(TIMELINE_URL);
    await page.waitForLoadState('networkidle');
    const url = await page.evaluate(() => CONFIG.baseUrl);
    await page.close();
    return url;
}

// Supprime toutes les réservations futures du pilote sur les appareils listés
async function cleanupPilotReservations(browser, baseUrl, pilotId, aircraftIds) {
    if (!TEST_DATE) throw new Error('jour des réservations du test non choisi');
    const page = await browser.newPage();
    const lp = new LoginPage(page);
    await lp.open();
    await lp.login(pilotId, 'password', ULM_SECTION);
    await lp.verifyLoggedIn();
    await page.goto(TIMELINE_URL);
    await page.waitForLoadState('networkidle');

    const now = new Date();
    const [an, mois, jourDuMois] = TEST_DATE.split('-').map(Number);
    const futureDate = new Date(an, mois - 1, jourDuMois);
    futureDate.setDate(futureDate.getDate() + 1);
    const startStr = jourLocal(now);
    const endStr = jourLocal(futureDate);

    const resp = await page.request.get(baseUrl + '/reservations/get_events?start=' + startStr + '&end=' + endStr);
    let events = [];
    try { events = JSON.parse(await resp.text()); } catch (e) {}

    if (Array.isArray(events)) {
        for (const event of events) {
            const props = event.extendedProps || {};
            if (props.pilot_member_id === pilotId && aircraftIds.includes(props.aircraft_id)) {
                const delResp = await csrfPost(page, baseUrl + '/reservations/delete', {
                    form: { reservation_id: String(event.id) }
                });
                const delBody = await delResp.text().catch(() => '');
                const delData = (() => { try { return JSON.parse(delBody); } catch(e) { return null; } })();
                if (delData && delData.success) {
                    await deleteReservations([event.id]);
                    console.log('cleanup: deleted reservation', event.id, 'on', props.aircraft_id, 'for', pilotId);
                } else {
                    console.log('cleanup: FAILED to delete reservation', event.id, 'status:', delResp.status(), 'body:', delBody.substring(0, 100));
                }
            }
        }
    }
    await page.close();
}

// ─── Scénario 1 : réservation 1h15m sur un seul appareil ───────────────────
// 1h15m × 108€/h = 135€ → 135×2/3 = 90€ > solde 76,60€ → doit être refusée

test.describe.serial('Blocage solde insuffisant — réservation 1h15m', () => {

    let baseUrl;
    let createdId = null;

    test.beforeAll(async ({ browser }) => { baseUrl = await getBaseUrl(browser); });
    test.afterAll(async () => {
        await deleteReservations([createdId]);
    });

    /**
     * Scénario: Un pilote accède au planning de la section ULM
     *   Étant donné un pilote de la section ULM connecté
     *   Quand il ouvre le planning des réservations
     *   Alors le planning s'affiche
     */
    test('la timeline ULM est accessible', async ({ page }) => {
        const lp = new LoginPage(page);
        await lp.open();
        await lp.login(PILOT, 'password', ULM_SECTION);
        await lp.verifyLoggedIn();
        await page.goto(TIMELINE_URL);
        await page.waitForLoadState('networkidle');
        await expect(page.locator('.timeline-container')).toBeVisible();
        console.log('✓ assurancetourix peut accéder à la timeline ULM');
    });

    /**
     * Scénario: Une réservation plus chère que le solde est refusée
     *   Étant donné un pilote dont le solde ne couvre pas 1 h 15 de vol
     *   Quand il réserve cette durée
     *   Alors la réservation est refusée
     *   Et le message parle de son solde
     */
    test('1h15m sur F-JTVA (135€) doit être refusée — solde 76,60€', async ({ page }) => {
        const lp = new LoginPage(page);
        await lp.open();
        await lp.login(PILOT, 'password', ULM_SECTION);
        await lp.verifyLoggedIn();

        const dateStr = TEST_DATE;

        const resp = await csrfPost(page, baseUrl + '/reservations/update_reservation', {
            form: {
                reservation_id: '',
                aircraft_id: AIRCRAFT_A,
                pilot_member_id: PILOT,
                start_datetime: dateStr + ' 10:00:00',
                end_datetime: dateStr + ' 11:15:00',
                instructor_member_id: '',
                notes: 'PW test solde 1h15',
                status: 'vol_local',
            }
        });

        const data = JSON.parse(await resp.text());
        if (data.success && data.reservation_id) createdId = data.reservation_id;
        expect(data.success).toBe(false);
        expect(data.error).toMatch(/[Ss]olde|[Ii]nsuffisant|[Bb]alance/);
        console.log('✓ 1h15m refusée. Message :', data.error);
    });
});

// ─── Scénario 2 : deux réservations 0h30 sur deux appareils différents ───────
//
// Bug corrigé : l'ancienne logique mono-appareil ne comptait que les
// réservations sur l'appareil en cours. Résultat : deux réservations
// courtes sur deux appareils différents passaient chacune le check
// (54€ < 76,60€ et 63€ < 76,60€) alors que le coût cumulé (117€) dépasse
// largement le solde. La nouvelle logique somme les coûts sur tous les
// appareils.

test.describe.serial('Blocage multi-appareils — deux réservations 0h30', () => {

    let baseUrl;
    let firstId = null;

    test.beforeAll(async ({ browser }) => {
        baseUrl = await getBaseUrl(browser);
        await cleanupPilotReservations(browser, baseUrl, PILOT, [AIRCRAFT_A, AIRCRAFT_B]);
    });
    test.afterAll(async () => {
        await deleteReservations([firstId]);
    });

    /**
     * Scénario: Une réservation couverte par le solde est acceptée
     *   Étant donné un pilote dont le solde couvre une demi-heure de vol
     *   Quand il réserve cette durée
     *   Alors la réservation est acceptée
     */
    test('0h30 sur F-JTVA (54€) doit être acceptée — solde 76,60€', async ({ page }) => {
        const lp = new LoginPage(page);
        await lp.open();
        await lp.login(PILOT, 'password', ULM_SECTION);
        await lp.verifyLoggedIn();

        const dateStr = TEST_DATE;

        const resp = await csrfPost(page, baseUrl + '/reservations/update_reservation', {
            form: {
                reservation_id: '',
                aircraft_id: AIRCRAFT_A,
                pilot_member_id: PILOT,
                start_datetime: dateStr + ' 10:00:00',
                end_datetime: dateStr + ' 10:30:00',
                instructor_member_id: '',
                notes: 'PW test multi-appareil 1re',
                status: 'vol_local',
            }
        });

        const data = JSON.parse(await resp.text());
        if (data.success && data.reservation_id) firstId = data.reservation_id;
        expect(data.success, data.error).toBe(true);
        console.log('✓ 1re réservation (0h30 F-JTVA) acceptée. id =', firstId);
    });

    /**
     * Scénario: Le coût des réservations déjà faites est pris en compte
     *   Étant donné un pilote ayant déjà réservé un premier appareil
     *   Quand il en réserve un second et le coût cumulé dépasse son solde
     *   Alors la réservation est refusée
     *   Et le message parle de son solde
     */
    test('0h30 sur F-JHRV doit être refusée — coût cumulé 117€ > 76,60€', async ({ page }) => {
        const lp = new LoginPage(page);
        await lp.open();
        await lp.login(PILOT, 'password', ULM_SECTION);
        await lp.verifyLoggedIn();

        const dateStr = TEST_DATE;

        const resp = await csrfPost(page, baseUrl + '/reservations/update_reservation', {
            form: {
                reservation_id: '',
                aircraft_id: AIRCRAFT_B,
                pilot_member_id: PILOT,
                start_datetime: dateStr + ' 11:00:00',
                end_datetime: dateStr + ' 11:30:00',
                instructor_member_id: '',
                notes: 'PW test multi-appareil 2e',
                status: 'vol_local',
            }
        });

        const data = JSON.parse(await resp.text());
        if (data.success && data.reservation_id) {
            // Nettoyage si le test échoue (le check n'a pas bloqué)
            await deleteReservations([data.reservation_id]);
        }
        expect(data.success).toBe(false);
        expect(data.error).toMatch(/[Ss]olde|[Ii]nsuffisant|[Bb]alance/);
        console.log('✓ 2e réservation (0h30 F-JHRV) refusée. Message :', data.error);
    });
});
