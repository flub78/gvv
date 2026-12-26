/**
 * Contrôles à la réservation : cotisation du pilote et vol récent.
 *
 * Le fichier crée son aéronef, son membre, ses cotisations, ses vols et ses
 * réservations, et les supprime à la fin. Les réservations sont faites deux et
 * trois ans à l'avance, années sans cotisation dans la base.
 *
 * Usage :
 *   cd playwright
 *   npx playwright test tests/reservations-cotisation-vol-recent.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { csrfPost } = require('./helpers/csrf');
const { deleteReservationsBy } = require('./helpers/reservationsCleanup');

const AVION_SECTION = '3';
const ULM_SECTION = '2';
const ADMIN = 'panoramix';          // administrateur du club
const INSTRUCTOR = 'abraracourcix'; // instructeur de la section
const MECANO = 'obelix';            // réserve pour lui-même et mécanicien, en ULM
const MEMBER = 'goudurix';          // réserve pour lui-même, dispensé du vol récent
const AIRCRAFT = 'F-ZZCV';
const OTHER_AIRCRAFT = 'F-ZZCW';    // section ULM
const PILOT = 'zzcotisvol';         // membre créé par le test
const NOTE = 'PW cotisation et vol récent';
const YEAR = new Date().getFullYear() + 2;
const NEXT_YEAR = YEAR + 1;

test.describe.configure({ mode: 'serial' });

let db;

function daysAgo(days) {
  const d = new Date();
  d.setDate(d.getDate() - days);
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

async function deleteReservations() {
  await deleteReservationsBy('aircraft_id', [AIRCRAFT, OTHER_AIRCRAFT]);
}

async function cleanup() {
  await deleteReservations();
  await db.query('DELETE FROM user_roles_per_section WHERE notes = ?', [NOTE]);
  await db.query('DELETE FROM volsa WHERE vamacid = ?', [AIRCRAFT]);
  await db.query('DELETE FROM licences WHERE comment = ?', [NOTE]);
  await db.query('DELETE FROM membres WHERE mlogin = ?', [PILOT]);
  await db.query('DELETE FROM machinesa WHERE macimmat IN (?)',
    [[AIRCRAFT, OTHER_AIRCRAFT]]);
}

async function addCotisation(login, year) {
  await db.query('INSERT INTO licences SET ?', [{
    pilote: login, type: 0, year, date: `${year}-01-01`, comment: NOTE }]);
}

/** Fixe le dernier vol du membre du test (aucun si date est null). */
async function setLastFlight(date, club = AVION_SECTION) {
  await db.query('DELETE FROM volsa WHERE vamacid = ?', [AIRCRAFT]);
  if (!date) return;
  await db.query('INSERT INTO volsa SET ?', [{
    vadate: date, vapilid: PILOT, vamacid: AIRCRAFT, vacdeb: 1, vacfin: 2,
    vaduree: 1, vadc: 0, vacategorie: 0, vahdeb: 10, vahfin: 11, club }]);
}

async function exempt(value) {
  await db.query('UPDATE membres SET exemption_vol_recent = ? WHERE mlogin = ?',
    [value, PILOT]);
}

async function openSession(page, username, section = AVION_SECTION) {
  const lp = new LoginPage(page);
  await lp.open();
  await lp.login(username, 'password', section);
  await lp.verifyLoggedIn();
}

async function send(page, path, form) {
  const resp = await csrfPost(page, `/index.php/reservations/${path}`, { form });
  return JSON.parse(await resp.text());
}

function book(page, fields) {
  return send(page, 'update_reservation', {
    reservation_id: '', aircraft_id: AIRCRAFT, instructor_member_id: '',
    notes: NOTE, status: 'vol_local', ...fields });
}

function slot(year) {
  return { start_datetime: `${year}-06-10 10:00:00`,
    end_datetime: `${year}-06-10 11:00:00` };
}

/** Création puis déplacement d'une année, sans cotisation : avertissements. */
async function expectWarnedOnly(page, login) {
  const created = await book(page, { pilot_member_id: login, ...slot(YEAR) });
  expect(created.success, created.error).toBe(true);
  expect(created.warning).toContain(String(YEAR));
  const moved = await send(page, 'on_event_drop',
    { event_id: String(created.reservation_id), ...slot(NEXT_YEAR) });
  expect(moved.success, moved.error).toBe(true);
  expect(moved.warning).toContain(String(NEXT_YEAR));
}

/** Ouvre le formulaire d'une nouvelle réservation. */
async function openForm(page, view) {
  if (view.endsWith('timeline')) {
    await page.locator('.time-slot').first().click();
  } else {
    await page.evaluate(() => {
      const start = new Date(Date.now() + 86400000);
      displayEventModal(null, start, new Date(start.getTime() + 3600000));
    });
  }
  await page.waitForSelector('#eventModal.show');
}

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  await cleanup();
  const [[{ n }]] = await db.query(
    'SELECT COUNT(*) AS n FROM licences WHERE type = 0 AND year >= ? AND pilote IN (?)',
    [YEAR, [MEMBER, MECANO]]);
  expect(Number(n), 'le membre de test a déjà une cotisation future').toBe(0);

  // Appareil sans prix : le contrôle de solde ne s'applique pas
  for (const [macimmat, club] of [[AIRCRAFT, AVION_SECTION], [OTHER_AIRCRAFT, ULM_SECTION]]) {
    await db.query('INSERT INTO machinesa SET ?', [{
      macimmat, macconstruc: 'TestCo', macmodele: 'Test', macnbhdv: 0,
      maprix: '', maprixdc: '', maprixproprio: '', maprive: 0,
      club, actif: 1 }]);
  }
  const [[template]] = await db.query(
    'SELECT * FROM membres WHERE mlogin = ?', [MEMBER]);
  const member = { ...template, mlogin: PILOT, mnom: 'Zztest', mprenom: 'Pilote',
    memail: null, username: null, exemption_vol_recent: 0 };
  delete member.mnumero;
  await db.query('INSERT INTO membres SET ?', [member]);
});

test.afterAll(async () => {
  if (!db) return;
  try {
    await cleanup();
  } finally {
    await db.end();
  }
});

test.beforeEach(async () => {
  await deleteReservations();
  await db.query('DELETE FROM licences WHERE comment = ?', [NOTE]);
  await setLastFlight(null);
  await exempt(0);
});

test.describe('Cotisation du pilote', () => {
  /**
   * @feature Réservations
   * Scénario: Un membre sans cotisation ne peut pas réserver pour lui-même
   *   Étant donné un membre sans cotisation pour l'année de la réservation
   *   Quand il réserve un aéronef pour lui-même
   *   Alors la réservation est refusée et la raison lui est donnée
   */
  test('member without cotisation is refused', async ({ page }) => {
    await openSession(page, MEMBER);
    const data = await book(page, { pilot_member_id: MEMBER, ...slot(YEAR) });
    expect(data.success).toBe(false);
    expect(data.error).toContain('cotisation');
  });

  /**
   * @feature Réservations
   * Scénario: Un membre ne peut pas déplacer sa réservation vers une année sans cotisation
   *   Étant donné un membre à jour de cotisation pour l'année de sa réservation
   *   Mais sans cotisation pour l'année suivante
   *   Quand il déplace sa réservation à l'année suivante
   *   Alors le déplacement est refusé et la réservation garde sa date
   *   Et il peut toujours la déplacer dans la même année
   */
  test('member cannot move a reservation to a year without cotisation', async ({ page }) => {
    await addCotisation(MEMBER, YEAR);
    await openSession(page, MEMBER);
    const created = await book(page, { pilot_member_id: MEMBER, ...slot(YEAR) });
    expect(created.success, created.error).toBe(true);
    expect(created.warning).toBeNull();
    const id = String(created.reservation_id);

    const edited = await book(page, {
      reservation_id: id, pilot_member_id: MEMBER, ...slot(NEXT_YEAR) });
    expect(edited.success).toBe(false);
    expect(edited.error).toContain('cotisation');
    const dropped = await send(page, 'on_event_drop',
      { event_id: id, ...slot(NEXT_YEAR) });
    expect(dropped.success).toBe(false);
    expect(dropped.error).toContain('cotisation');
    const [[row]] = await db.query(
      'SELECT YEAR(start_datetime) AS y FROM reservations WHERE id = ?', [id]);
    expect(row.y).toBe(YEAR);

    const sameYear = await send(page, 'on_event_drop', { event_id: id,
      start_datetime: `${YEAR}-07-10 10:00:00`, end_datetime: `${YEAR}-07-10 11:00:00` });
    expect(sameYear.success, sameYear.error).toBe(true);
  });

  /**
   * @feature Réservations
   * Scénario: Un responsable qui réserve pour un pilote sans cotisation est averti
   *   Étant donné un pilote sans cotisation pour l'année de la réservation
   *   Quand un instructeur réserve un aéronef pour ce pilote
   *   Alors la réservation est enregistrée
   *   Et un avertissement nomme le pilote et l'année sans cotisation
   *   Et l'avertissement n'est pas répété si seules les notes changent
   */
  test('staff is warned but not blocked', async ({ page }) => {
    await openSession(page, INSTRUCTOR);
    const created = await book(page, { pilot_member_id: MEMBER, ...slot(YEAR) });
    expect(created.success, created.error).toBe(true);
    expect(created.warning).toContain('Goudurix');
    expect(created.warning).toContain(String(YEAR));

    const edited = await book(page, { reservation_id: String(created.reservation_id),
      pilot_member_id: MEMBER, ...slot(YEAR), notes: `${NOTE} bis` });
    expect(edited.success, edited.error).toBe(true);
    expect(edited.warning).toBeNull();
  });

  /**
   * @feature Réservations
   * Scénario: Un mécanicien sans cotisation est averti mais pas bloqué
   *   Étant donné un membre qui réserve pour lui-même et qui est mécanicien
   *   Et qui n'a pas de cotisation pour l'année de la réservation
   *   Quand il réserve un aéronef puis le déplace à l'année suivante
   *   Alors les deux opérations sont enregistrées avec un avertissement
   */
  test('mechanic is warned but not blocked', async ({ page }) => {
    await openSession(page, MECANO, ULM_SECTION);
    await expectWarnedOnly(page, MECANO);
  });

  /**
   * @feature Réservations
   * Scénario: Un pilote de vols de découverte sans cotisation est averti mais pas bloqué
   *   Étant donné un membre qui réserve pour lui-même et qui est pilote de vols de découverte
   *   Et qui n'a pas de cotisation pour l'année de la réservation
   *   Quand il réserve un aéronef puis le déplace à l'année suivante
   *   Alors les deux opérations sont enregistrées avec un avertissement
   */
  test('discovery flight pilot is warned but not blocked', async ({ page }) => {
    const [added] = await db.query(
      'INSERT INTO user_roles_per_section (user_id, types_roles_id, section_id, notes)'
      + ' SELECT u.id, t.id, ?, ? FROM users u JOIN types_roles t ON t.nom = ?'
      + ' WHERE u.username = ?', [AVION_SECTION, NOTE, 'pilote_vd', MEMBER]);
    expect(added.affectedRows).toBe(1);
    try {
      await openSession(page, MEMBER);
      await expectWarnedOnly(page, MEMBER);
    } finally {
      await db.query('DELETE FROM user_roles_per_section WHERE id = ?', [added.insertId]);
    }
  });

  for (const view of ['reservations/timeline', 'reservations']) {
    /**
     * @feature Réservations
     * Scénario: L'avertissement de cotisation reste affiché jusqu'à sa fermeture
     *   Étant donné un pilote sans cotisation pour l'année de la réservation
     *   Quand un administrateur réserve pour lui depuis une vue des réservations
     *   Alors la fenêtre de saisie se ferme et l'avertissement s'affiche
     *   Et l'administrateur peut le fermer
     */
    test(`warning is displayed in ${view}`, async ({ page }) => {
      await openSession(page, ADMIN);
      await page.goto(`/index.php/${view}`);
      await page.waitForLoadState('networkidle');
      await openForm(page, view);
      await page.evaluate(({ aircraft, pilot }) => {
        $('#eventAircraft').val(aircraft).trigger('change');
        $('#eventPilot').val(pilot).trigger('change');
      }, { aircraft: AIRCRAFT, pilot: MEMBER });
      await page.fill('#eventStart', `${YEAR}-06-10T10:00`);
      await page.fill('#eventEnd', `${YEAR}-06-10T11:00`);
      await page.click('#saveEventBtn');

      const warning = page.locator('#reservationMessages .alert-warning');
      await expect(warning).toContainText(String(YEAR));
      await expect(page.locator('#eventModal')).toBeHidden();
      await warning.locator('.btn-close').click();
      await expect(warning).toHaveCount(0);
    });
  }
});

test.describe('Vol récent', () => {
  /**
   * @feature Réservations
   * Scénario: Un pilote sans vol récent doit indiquer un instructeur
   *   Étant donné un pilote dont le dernier vol dans la section date de plus de 120 jours
   *   Quand une réservation est faite pour lui sans instructeur
   *   Alors elle est refusée, avec la date de son dernier vol
   *   Et la même réservation est acceptée si un instructeur est indiqué
   */
  test('instructor is required after 120 days', async ({ page }) => {
    const last = daysAgo(121);
    await setLastFlight(last);
    await openSession(page, INSTRUCTOR);
    const fields = { pilot_member_id: PILOT, ...slot(YEAR) };

    const refused = await book(page, fields);
    expect(refused.success).toBe(false);
    expect(refused.error).toContain('instructeur');
    expect(refused.error).toContain(last.split('-').reverse().join('/'));

    const accepted = await book(page, { ...fields, instructor_member_id: INSTRUCTOR });
    expect(accepted.success, accepted.error).toBe(true);

    const removed = await book(page, {
      ...fields, reservation_id: String(accepted.reservation_id) });
    expect(removed.success, 'retrait de l\'instructeur').toBe(false);
  });

  /**
   * @feature Réservations
   * Scénario: Un vol récent dans la section permet de réserver seul
   *   Étant donné un pilote qui a volé il y a 119 jours dans la section
   *   Quand une réservation est faite pour lui sans instructeur
   *   Alors elle est acceptée
   *   Mais elle est refusée si ce vol a eu lieu dans une autre section
   *   Et la réservation ne peut pas être déplacée sur l'aéronef d'une autre section
   */
  test('recent flight in the section is enough', async ({ page }) => {
    await openSession(page, INSTRUCTOR);
    const fields = { pilot_member_id: PILOT, ...slot(YEAR) };

    await setLastFlight(daysAgo(119), '2');
    expect((await book(page, fields)).success).toBe(false);

    await setLastFlight(daysAgo(119));
    const accepted = await book(page, fields);
    expect(accepted.success, accepted.error).toBe(true);

    const moved = await send(page, 'on_event_drop', { resource_id: OTHER_AIRCRAFT,
      event_id: String(accepted.reservation_id), ...slot(YEAR) });
    expect(moved.success).toBe(false);
    expect(moved.error).toContain('instructeur');
  });

  /**
   * @feature Réservations
   * Scénario: Un membre dispensé réserve sans instructeur malgré l'absence de vol
   *   Étant donné un pilote sans aucun vol enregistré dans la section
   *   Et dont l'administrateur coche la dispense sur sa fiche
   *   Quand une réservation est faite pour lui sans instructeur
   *   Alors elle est acceptée
   *   Et une nouvelle réservation est refusée une fois la dispense retirée
   */
  test('exempted member can book alone', async ({ page, browser }) => {
    await openSession(page, ADMIN);
    const booker = await browser.newPage();
    await openSession(booker, INSTRUCTOR);
    const fields = { pilot_member_id: PILOT, ...slot(YEAR) };
    const setOnForm = async (checked) => {
      await page.goto(`/index.php/membre/edit/${PILOT}`);
      await page.fill('input[name="memail"]', `${PILOT}@example.com`);
      await page.locator('#exemption_vol_recent').setChecked(checked);
      await page.click('input[name="button"]');
      await page.waitForLoadState('networkidle');
      await page.goto(`/index.php/membre/edit/${PILOT}`);
      expect(await page.locator('#exemption_vol_recent').isChecked()).toBe(checked);
    };

    expect((await book(booker, fields)).success).toBe(false);
    await setOnForm(true);
    const accepted = await book(booker, fields);
    expect(accepted.success, accepted.error).toBe(true);
    await setOnForm(false);
    const again = await book(booker, { pilot_member_id: PILOT, ...slot(NEXT_YEAR) });
    expect(again.success).toBe(false);
    await booker.close();
  });

  /**
   * @feature Réservations
   * Scénario: L'administrateur du club peut passer outre
   *   Étant donné un pilote sans vol récent dans la section
   *   Quand l'administrateur du club réserve pour lui sans instructeur
   *   Alors la réservation est enregistrée avec un avertissement
   *   Et un instructeur peut ensuite en changer les notes
   *   Mais il ne peut pas la déplacer sans indiquer d'instructeur
   */
  test('club admin can override', async ({ page, browser }) => {
    await openSession(page, ADMIN);
    const fields = { pilot_member_id: PILOT, ...slot(YEAR) };
    const created = await book(page, fields);
    expect(created.success, created.error).toBe(true);
    expect(created.warning).toContain('sans instructeur');
    const id = String(created.reservation_id);

    const other = await browser.newPage();
    await openSession(other, INSTRUCTOR);
    const edited = await book(other, { ...fields, reservation_id: id, notes: `${NOTE} bis` });
    expect(edited.success, edited.error).toBe(true);
    const later = { start_datetime: `${YEAR}-07-10 10:00:00`,
      end_datetime: `${YEAR}-07-10 11:00:00` };
    const refused = await send(other, 'on_event_drop', { event_id: id, ...later });
    expect(refused.success).toBe(false);
    expect(refused.error).toContain('instructeur');
    await other.close();

    const moved = await send(page, 'on_event_drop', { event_id: id, ...later });
    expect(moved.success, moved.error).toBe(true);
    expect(moved.warning).toContain('sans instructeur');
  });

  for (const [view, user, text] of [
    ['reservations/timeline', INSTRUCTOR, 'Indiquez un instructeur'],
    ['reservations', INSTRUCTOR, 'Indiquez un instructeur'],
    ['reservations/timeline', ADMIN, 'vous pouvez enregistrer sans'],
  ]) {
    /**
     * @feature Réservations
     * Scénario: Le formulaire prévient dès le choix du pilote
     *   Étant donné un pilote sans vol récent dans la section
     *   Quand il est choisi dans le formulaire de réservation
     *   Alors un message indique aussitôt qu'un instructeur est exigé
     *   Et l'administrateur du club y lit qu'il peut passer outre
     *   Et le message disparaît quand un instructeur est choisi
     */
    test(`notice in ${view} for ${user}`, async ({ page }) => {
      await openSession(page, user);
      await page.goto(`/index.php/${view}`);
      await page.waitForLoadState('networkidle');
      // Le membre du test n'a pas de compte pilote : il est ajouté à la liste
      await page.evaluate((p) => { OPTIONS.pilots[p] = 'Zztest Pilote'; }, PILOT);
      await openForm(page, view);
      const choose = (field, value) => page.evaluate(
        ([f, v]) => { $(f).val(v).trigger('change'); }, [field, value]);
      await page.fill('#eventStart', `${YEAR}-06-10T10:00`);
      await choose('#eventAircraft', AIRCRAFT);
      const notice = page.locator('#instructorNotice');
      await choose('#eventPilot', PILOT);
      await expect(notice).toBeVisible();
      await expect(notice).toContainText(text);
      await choose('#eventInstructor', INSTRUCTOR);
      await expect(notice).toBeHidden();
      await choose('#eventInstructor', '');
      await expect(notice).toBeVisible();
      await choose('#eventPilot', MEMBER); // dispensé
      await expect(notice).toBeHidden();
    });
  }

  /**
   * @feature Réservations
   * Scénario: Un membre ne peut pas consulter l'activité d'un autre
   *   Étant donné un membre qui ne réserve que pour lui-même
   *   Quand il demande si un autre pilote doit voler avec un instructeur
   *   Alors aucune information ne lui est donnée
   */
  test('member gets no information about others', async ({ page }) => {
    await openSession(page, MEMBER);
    const resp = await page.request.get('/index.php/reservations/instructor_requirement', {
      params: { pilot_member_id: PILOT, aircraft_id: AIRCRAFT,
        start_datetime: `${YEAR}-06-10 10:00` } });
    expect((await resp.json()).message).toBeNull();
  });

  /**
   * @feature Réservations
   * Scénario: Un membre ne peut pas se dispenser lui-même
   *   Étant donné un membre qui n'administre pas les fiches
   *   Quand il ouvre sa propre fiche
   *   Alors la dispense ne lui est pas proposée
   *   Et l'ajouter à son envoi ne la lui accorde pas
   */
  test('member cannot exempt themselves', async ({ page }) => {
    const [[before]] = await db.query(
      'SELECT * FROM membres WHERE mlogin = ?', [MEMBER]);
    try {
      await db.query('UPDATE membres SET exemption_vol_recent = 0 WHERE mlogin = ?', [MEMBER]);
      await openSession(page, MEMBER);
      await page.goto(`/index.php/membre/edit/${MEMBER}`);
      await expect(page.locator('input[name="mlogin"]').first()).toBeAttached();
      await expect(page.locator('#exemption_vol_recent')).toHaveCount(0);
      // Envoi forgé, champs désactivés compris : la ville prouve que la
      // fiche est bien enregistrée
      await Promise.all([page.waitForNavigation(), page.evaluate(() => {
        const form = document.forms.saisie;
        form.action = form.action.replace(/\d+$/, '2'); // modification
        Array.from(form.elements).forEach((e) => { e.disabled = false; });
        form.elements.ville.value = 'Ville PW';
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'exemption_vol_recent';
        input.value = '1';
        form.appendChild(input);
        form.submit();
      })]);
      await page.waitForLoadState('networkidle');
      const [[after]] = await db.query(
        'SELECT exemption_vol_recent AS e, ville FROM membres WHERE mlogin = ?', [MEMBER]);
      expect(after.ville).toBe('Ville PW');
      expect(after.e).toBe(0);
    } finally {
      delete before.mlogin;
      await db.query('UPDATE membres SET ? WHERE mlogin = ?', [before, MEMBER]);
    }
  });
});
