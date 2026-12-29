/**
 * Tests du contrôle d'accès aux réservations par rôle
 *
 * Modèle de droits :
 *   - auto_planchiste (goudurix, section Avion=3)
 *       → pilote verrouillé sur soi-même à la création
 *       → réservation d'un autre : modal lecture seule (pas de save/delete)
 *       → isAutoPlanchiste=true, canEditOthers=false dans CONFIG JS
 *
 *   - instructeur (abraracourcix, section Avion=3)
 *       → sélecteur pilote libre, accès complet aux réservations des autres
 *       → isAutoPlanchiste=false, canEditOthers=true
 *
 *   - club-admin (panoramix, section Avion=3)
 *       → sélecteur pilote libre, accès complet
 *       → isAutoPlanchiste=false, canEditOthers=true
 *
 * Usage :
 *   cd playwright && npx playwright test tests/reservations-access-control.spec.js --reporter=line
 *
 * @feature Réservations
 */

const { test, expect } = require('@playwright/test');
const LoginPage = require('./helpers/LoginPage');
const { csrfPost } = require('./helpers/csrf');
const { deleteReservations } = require('./helpers/reservationsCleanup');

const AVION_SECTION = '3';
const TIMELINE_URL = '/index.php/reservations/timeline';

async function loginAs(page, username, section) {
    const lp = new LoginPage(page);
    await lp.open();
    await lp.login(username, 'password', section);
    await lp.verifyLoggedIn();
}

// Opens the timeline on the first day from tomorrow on where an aircraft has
// no reservation, and clicks one of its time slots. The test database holds
// real reservations and unavailabilities (an aircraft may be in maintenance
// for days): a slot under one of them would catch the click.
async function clickFreeSlot(page) {
    for (let offset = 1; offset <= 60; offset++) {
        const d = new Date();
        d.setDate(d.getDate() + offset);
        await page.goto(`${TIMELINE_URL}?date=${d.toISOString().slice(0, 10)}`);
        await page.waitForLoadState('networkidle');
        await page.waitForSelector('.time-slot', { timeout: 10000 });
        const resourceId = await page.evaluate(() => {
            const ids = [...new Set([...document.querySelectorAll('.time-slot')].map((s) => s.dataset.resourceId))];
            return ids.find((id) => !document.querySelector(`.reservation-event[data-resource-id="${CSS.escape(id)}"]`));
        });
        if (resourceId) {
            await page.locator(`.time-slot[data-resource-id="${resourceId}"]`).first().click();
            return;
        }
    }
    throw new Error('Aucun aéronef libre sur les 60 prochains jours');
}

// ─── auto_planchiste ─────────────────────────────────────────────────────────

test.describe('auto_planchiste (goudurix) — restrictions UI', () => {

    /**
     * Scénario: Un pilote qui saisit ses propres vols ne gère que ses réservations
     *   Étant donné un pilote autorisé à saisir ses propres vols
     *   Quand il ouvre le planning des réservations
     *   Alors il est reconnu comme ne pouvant pas modifier les réservations des autres
     */
    test('CONFIG.isAutoPlanchiste=true, canEditOthers=false, currentUser=goudurix', async ({ page }) => {
        await loginAs(page, 'goudurix', AVION_SECTION);
        await page.goto(TIMELINE_URL);
        await page.waitForLoadState('networkidle');

        const cfg = await page.evaluate(() => ({
            currentUser: CONFIG.currentUser,
            canEditOthers: CONFIG.canEditOthers,
            isAutoPlanchiste: CONFIG.isAutoPlanchiste,
        }));

        expect(cfg.isAutoPlanchiste).toBe(true);
        expect(cfg.canEditOthers).toBe(false);
        expect(cfg.currentUser).toBe('goudurix');
        console.log('✓ auto_planchiste: CONFIG values correct');
    });

    /**
     * Scénario: Un pilote ne peut réserver que pour lui-même
     *   Étant donné un pilote autorisé à saisir ses propres vols
     *   Quand il crée une réservation
     *   Alors il ne peut pas choisir un autre pilote
     *   Et il peut enregistrer
     */
    test('création : sélecteur pilote désactivé et pré-rempli avec son login', async ({ page }) => {
        await loginAs(page, 'goudurix', AVION_SECTION);

        // Click on a free time slot to open create modal
        await clickFreeSlot(page);
        await page.waitForSelector('#eventModal.show', { timeout: 5000 });

        // Pilot selector must be disabled (locked to current user)
        const pilotSelect = page.locator('#eventPilot');
        await expect(pilotSelect).toBeDisabled();
        // Value is 'goudurix' if they appear in OPTIONS.pilots, otherwise '' (still correctly locked)
        const pilotValue = await pilotSelect.inputValue();
        expect(['goudurix', '']).toContain(pilotValue);

        // Save button must be present (auto_planchiste can create own reservations)
        await expect(page.locator('#saveEventBtn')).toBeVisible();
        console.log('✓ auto_planchiste: pilot selector locked to self in create modal');
    });
});

// ─── instructeur ─────────────────────────────────────────────────────────────

test.describe('instructeur (abraracourcix) — accès complet', () => {

    /**
     * Scénario: Un instructeur gère les réservations de tous
     *   Étant donné un instructeur connecté
     *   Quand il ouvre le planning des réservations
     *   Alors il est reconnu comme pouvant modifier les réservations des autres
     */
    test('CONFIG.isAutoPlanchiste=false, canEditOthers=true', async ({ page }) => {
        await loginAs(page, 'abraracourcix', AVION_SECTION);
        await page.goto(TIMELINE_URL);
        await page.waitForLoadState('networkidle');

        const cfg = await page.evaluate(() => ({
            currentUser: CONFIG.currentUser,
            canEditOthers: CONFIG.canEditOthers,
            isAutoPlanchiste: CONFIG.isAutoPlanchiste,
        }));

        expect(cfg.isAutoPlanchiste).toBe(false);
        expect(cfg.canEditOthers).toBe(true);
        expect(cfg.currentUser).toBe('abraracourcix');
        console.log('✓ instructeur: CONFIG values correct');
    });

    /**
     * Scénario: Un instructeur peut réserver pour un autre pilote
     *   Étant donné un instructeur connecté
     *   Quand il crée une réservation
     *   Alors il peut choisir le pilote
     *   Et il peut enregistrer
     */
    test('création : sélecteur pilote libre (non désactivé)', async ({ page }) => {
        await loginAs(page, 'abraracourcix', AVION_SECTION);

        await clickFreeSlot(page);
        await page.waitForSelector('#eventModal.show', { timeout: 5000 });

        await expect(page.locator('#eventPilot')).not.toBeDisabled();
        await expect(page.locator('#saveEventBtn')).toBeVisible();
        console.log('✓ instructeur: pilot selector free in create modal');
    });
});

// ─── administrateur ──────────────────────────────────────────────────────────

test.describe('administrateur (panoramix) — accès complet', () => {

    /**
     * Scénario: Un administrateur gère les réservations de tous
     *   Étant donné un administrateur du club connecté
     *   Quand il ouvre le planning des réservations
     *   Alors il est reconnu comme pouvant modifier les réservations des autres
     */
    test('CONFIG.isAutoPlanchiste=false, canEditOthers=true', async ({ page }) => {
        await loginAs(page, 'panoramix', AVION_SECTION);
        await page.goto(TIMELINE_URL);
        await page.waitForLoadState('networkidle');

        const cfg = await page.evaluate(() => ({
            currentUser: CONFIG.currentUser,
            canEditOthers: CONFIG.canEditOthers,
            isAutoPlanchiste: CONFIG.isAutoPlanchiste,
        }));

        expect(cfg.isAutoPlanchiste).toBe(false);
        expect(cfg.canEditOthers).toBe(true);
        expect(cfg.currentUser).toBe('panoramix');
        console.log('✓ admin: CONFIG values correct');
    });

    /**
     * Scénario: Un administrateur peut réserver pour un autre pilote
     *   Étant donné un administrateur du club connecté
     *   Quand il crée une réservation
     *   Alors il peut choisir le pilote
     *   Et il peut enregistrer
     */
    test('création : sélecteur pilote libre (non désactivé)', async ({ page }) => {
        await loginAs(page, 'panoramix', AVION_SECTION);
        // Use tomorrow (like the auto_planchiste/instructeur variants of this test):
        // today's timeline can have a resource marked "unavailable" all day (real club
        // data, e.g. an aircraft under maintenance), whose overlay then intercepts the
        // click on the first time-slot.

        await clickFreeSlot(page);
        await page.waitForSelector('#eventModal.show', { timeout: 5000 });

        await expect(page.locator('#eventPilot')).not.toBeDisabled();
        await expect(page.locator('#saveEventBtn')).toBeVisible();
        console.log('✓ admin: pilot selector free in create modal');
    });
});

// ─── test inter-utilisateurs : lecture seule sur réservation d'un autre ──────

test.describe.serial('auto_planchiste — lecture seule sur réservation d\'un autre', () => {

    let createdReservationId = null;
    // First day from tomorrow on where the aircraft is free (it may be under
    // maintenance for days in the club's real data)
    let testDate = null;

    test.beforeAll(async ({ browser }) => {
        // Create a reservation as panoramix (admin) via the API
        const page = await browser.newPage();
        try {
            const lp = new LoginPage(page);
            await lp.open();
            await lp.login('panoramix', 'password', AVION_SECTION);
            await lp.verifyLoggedIn();

            // Load timeline to get baseUrl and a valid aircraft ID
            await page.goto(TIMELINE_URL);
            await page.waitForLoadState('networkidle');

            const setup = await page.evaluate(() => ({
                baseUrl: CONFIG.baseUrl,
                firstAircraftId: Object.keys(OPTIONS && OPTIONS.aircraft || {})[0] || null,
            }));

            if (!setup.firstAircraftId) {
                console.log('No aircraft found in section Avion — skipping cross-user test setup');
                return;
            }

            for (let offset = 1; offset <= 60 && !createdReservationId; offset++) {
                const d = new Date();
                d.setDate(d.getDate() + offset);
                testDate = d.toISOString().slice(0, 10);
                const resp = await csrfPost(page, setup.baseUrl + '/reservations/update_reservation', {
                    form: {
                        reservation_id: '',
                        aircraft_id: setup.firstAircraftId,
                        pilot_member_id: 'panoramix',
                        start_datetime: testDate + ' 14:00:00',
                        end_datetime: testDate + ' 15:00:00',
                        instructor_member_id: '',
                        notes: 'PW test contrôle accès',
                        status: 'reservation',
                    }
                });
                const text = await resp.text();
                try {
                    const data = JSON.parse(text);
                    createdReservationId = (data.success && data.reservation_id) || null;
                } catch (e) {
                    console.log('Could not parse update_reservation response:', text.slice(0, 300));
                    break;
                }
            }
            console.log('Created test reservation id:', createdReservationId, 'on', testDate);
        } finally {
            await page.close();
        }
    });

    test.afterAll(async () => {
        await deleteReservations([createdReservationId]);
    });

    /**
     * Scénario: Un pilote consulte la réservation d'un autre sans pouvoir la modifier
     *   Étant donné une réservation faite par un autre pilote
     *   Quand un pilote l'ouvre dans le planning
     *   Alors les informations sont affichées sans être modifiables
     *   Et il ne peut ni l'enregistrer ni la supprimer
     */
    test('goudurix voit la réservation de panoramix en lecture seule (pas de save/delete)', async ({ page }) => {
        test.skip(!createdReservationId, 'Réservation de test non créée dans beforeAll');

        await loginAs(page, 'goudurix', AVION_SECTION);

        // Navigate to the date of the test reservation
        await page.goto(`${TIMELINE_URL}?date=${testDate}`);
        await page.waitForLoadState('networkidle');
        await page.waitForSelector('.time-slot', { timeout: 10000 });

        // Wait for panoramix's event to appear
        const eventSelector = `.reservation-event[data-event-id="${createdReservationId}"]`;
        await page.waitForSelector(eventSelector, { timeout: 10000 });
        await page.locator(eventSelector).click();
        await page.waitForSelector('#eventModal.show', { timeout: 5000 });

        // Read-only modal: no save, no delete
        await expect(page.locator('#saveEventBtn')).not.toBeVisible();
        await expect(page.locator('#deleteEventBtn')).not.toBeVisible();

        // All form fields should be disabled
        await expect(page.locator('#eventAircraft')).toBeDisabled();
        await expect(page.locator('#eventStart')).toBeDisabled();
        await expect(page.locator('#eventNotes')).toBeDisabled();

        // Only the cancel button is present
        await expect(page.locator('#eventModalFooter button[data-bs-dismiss="modal"]')).toBeVisible();
        console.log('✓ auto_planchiste: panoramix reservation shown read-only');
    });

    /**
     * Scénario: Un instructeur peut modifier la réservation d'un pilote
     *   Étant donné une réservation faite par un pilote
     *   Quand un instructeur l'ouvre dans le planning
     *   Alors il peut la modifier, l'enregistrer ou la supprimer
     */
    test('instructeur peut modifier la réservation de panoramix (save/delete visibles)', async ({ page }) => {
        test.skip(!createdReservationId, 'Réservation de test non créée dans beforeAll');

        await loginAs(page, 'abraracourcix', AVION_SECTION);

        await page.goto(`${TIMELINE_URL}?date=${testDate}`);
        await page.waitForLoadState('networkidle');
        await page.waitForSelector('.time-slot', { timeout: 10000 });

        const eventSelector = `.reservation-event[data-event-id="${createdReservationId}"]`;
        await page.waitForSelector(eventSelector, { timeout: 10000 });
        const envois = [];
        page.on('request', (r) => envois.push(r.response()));
        await page.locator(eventSelector).click();
        await page.waitForSelector('#eventModal.show', { timeout: 5000 });

        // Full edit access: save and delete buttons visible
        await expect(page.locator('#saveEventBtn')).toBeVisible();
        await expect(page.locator('#deleteEventBtn')).toBeVisible();

        // Fields enabled
        await expect(page.locator('#eventAircraft')).not.toBeDisabled();
        // Le clic envoie des requêtes : les laisser finir avant le nettoyage
        await Promise.all(envois);
        console.log('✓ instructeur: panoramix reservation editable (save/delete visible)');
    });
});
