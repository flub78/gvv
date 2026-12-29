/**
 * @feature Facturation et tarifs
 */

const { test, expect } = require('@playwright/test');
const { sansSections } = require('./helpers/clubDonnees');
const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const LoginPage = require('./helpers/LoginPage');
const { deleteViaApp } = require('./helpers/csrf');

/**
 * ULM Billing Scenarios - End-to-end Playwright test
 *
 * Purpose:
 * - Validate ULM billing behavior on all active ULM machines.
 * - Validate pilot billing impact by checking 411 account balance before and after each flight.
 *
 * Coverage:
 * - Scenarios: standard, instruction, owner, trial, towing, discovery, BIA, open day.
 * - Machines: all active ULM aircraft from table machinesa (club/section ULM).
 *
 * Billing checks:
 * - Standard flights: billed with machine hourly tariff.
 * - Instruction flights: billed with hourly tariff + double-command supplement when defined.
 * - Owner flights: billed with owner tariff (machine-specific maprixproprio or fallback hdv_proprio).
 * - Trial, towing, discovery, BIA, open-day flights: expected to be free for pilot (delta 0 on account 411).
 *
 * Data source for expected amounts:
 * - Tariffs are read from table tarifs using reference + section + flight date.
 * - Account balance is read from table comptes (debit - credit) on pilot 411 account for ULM section.
 */

const TEST_ADMIN = { username: 'testadmin', password: 'password', section: '2' }; // ULM
const PILOT_LOGIN = 'obelix';
const ULM_SECTION_ID = 2;

const FLIGHT_DURATION_HOURS = 1.0;

const SCENARIOS = [
  { key: 'standard', label: 'Vol standard', category: 0, instruction: false, freeForPilot: false, ownerTariff: false },
  { key: 'instruction', label: 'Vol instruction', category: 0, instruction: true, freeForPilot: false, ownerTariff: false },
  { key: 'owner', label: 'Vol proprietaire', category: 4, instruction: false, freeForPilot: false, ownerTariff: true },
  { key: 'trial', label: 'Vol essai', category: 2, instruction: false, freeForPilot: true, ownerTariff: false },
  { key: 'towing', label: 'Remorquage', category: 3, instruction: false, freeForPilot: true, ownerTariff: false },
  { key: 'discovery', label: 'Vol decouverte', category: 1, instruction: false, freeForPilot: true, ownerTariff: false },
  { key: 'bia', label: 'Vol BIA', category: 6, instruction: false, freeForPilot: true, ownerTariff: false },
  { key: 'open_day', label: 'Vol porte ouverte', category: 5, instruction: false, freeForPilot: true, ownerTariff: false }
];

function parsePhpDatabaseConfig() {
  const configPath = path.resolve(__dirname, '../../application/config/database.php');
  const content = fs.readFileSync(configPath, 'utf8');

  const readValue = (key) => {
    const regex = new RegExp(`\\$db\\['default'\\]\\['${key}'\\]\\s*=\\s*'([^']*)'`);
    const match = content.match(regex);
    if (!match) {
      throw new Error(`Unable to read database.${key} from ${configPath}`);
    }
    return match[1];
  };

  return {
    host: readValue('hostname'),
    user: readValue('username'),
    password: readValue('password'),
    database: readValue('database')
  };
}

const DB = parsePhpDatabaseConfig();

function escapeSqlString(value) {
  return String(value)
    .replace(/\\/g, '\\\\')
    .replace(/'/g, "\\'")
    .replace(/\0/g, '\\0')
    .replace(/\n/g, '\\n')
    .replace(/\r/g, '\\r')
    .replace(/\x1a/g, '\\Z');
}

function mysqlRows(sql) {
  const escapedSql = sql.replace(/"/g, '\\"');
  const command = `mysql -N -B -h${DB.host} -u${DB.user} -p${DB.password} ${DB.database} -e "${escapedSql}"`;
  const output = execSync(command, { encoding: 'utf8' }).trim();
  if (!output) {
    return [];
  }

  return output.split('\n').map((line) => line.split('\t'));
}

function toNumber(value) {
  return Number.parseFloat(value || '0') || 0;
}

function round2(value) {
  return Math.round(value * 100) / 100;
}

function getPilot411AccountId(pilotLogin, sectionId) {
  const rows = mysqlRows(
    `SELECT id FROM comptes WHERE pilote = '${escapeSqlString(pilotLogin)}' AND codec = '411' AND club = ${sectionId} LIMIT 1`
  );
  if (rows.length === 0) {
    throw new Error(`No 411 account found for pilot=${pilotLogin} in section=${sectionId}`);
  }
  return Number.parseInt(rows[0][0], 10);
}

function getAccountBalance(accountId) {
  const rows = mysqlRows(`SELECT ROUND(debit - credit, 2) FROM comptes WHERE id = ${accountId}`);
  if (rows.length === 0) {
    throw new Error(`Account not found: ${accountId}`);
  }
  return toNumber(rows[0][0]);
}

function getUlmMachines(sectionId) {
  const rows = mysqlRows(
    `SELECT macimmat, maprix, IFNULL(maprixdc, ''), IFNULL(maprixproprio, ''), maprive,
            IFNULL(horametre_mode, 0)
     FROM machinesa
     WHERE actif = 1 AND club = ${sectionId}
     ORDER BY macimmat`
  );

  return rows.map((r) => ({
    immat: r[0],
    hourlyRef: r[1],
    dcRef: r[2],
    ownerRef: r[3],
    privateFlag: Number.parseInt(r[4], 10) || 0,
    horametreMode: Number.parseInt(r[5], 10) || 0
  }));
}

/**
 * Compute the vacdeb value to submit in the flight form for a given machine.
 *
 * The DB always stores horametres in centièmes (hundredths of hours).
 * The form JS widget corrupts the hidden input when horametre_mode=1 (minutes)
 * because it clamps the decimal part to 59 max, resetting values like .80 to .00.
 * To avoid this, we bypass the form's pre-filled value and compute the correct
 * form-format vacdeb from the DB directly.
 *
 * mode 0 (centième, default): submitted as-is, stored as-is.
 * mode 1 (minutes): the form submits hours.MM (MM = 00–59);
 *   the server converts to centièmes via to_hundredth(): hours + MM/60.
 *   To recover MM from a centièmes value: MM = round(centièmes × 60 / 100).
 * mode 2 (dixième): submitted as-is, stored as-is.
 */
function getFormVacdeb(machine, sectionId) {
  const rows = mysqlRows(
    `SELECT IFNULL(MAX(vacfin), 0) FROM volsa WHERE vamacid = '${escapeSqlString(machine.immat)}' AND club = ${sectionId}`
  );
  const lastVacfinCentiemes = toNumber(rows.length > 0 ? rows[0][0] : '0');

  if (machine.horametreMode === 1) {
    // Convert centièmes → minutes for the form's hours.MM format
    const hours = Math.floor(lastVacfinCentiemes);
    const centiemes = Math.round((lastVacfinCentiemes - hours) * 100);
    const minutes = Math.round(centiemes * 60 / 100);
    return round2(hours + minutes / 100);
  }

  return lastVacfinCentiemes;
}

function getTariffPrice(reference, date, sectionId) {
  if (!reference) {
    return 0;
  }

  const rows = mysqlRows(
    `SELECT tarifs.prix
     FROM tarifs
     JOIN produits ON produits.id = tarifs.produit_id
     WHERE produits.reference = '${escapeSqlString(reference)}'
       AND produits.club = ${sectionId}
       AND tarifs.date <= '${escapeSqlString(date)}'
     ORDER BY tarifs.date DESC
     LIMIT 1`
  );

  if (rows.length === 0) {
    return 0;
  }

  return toNumber(rows[0][0]);
}

function expectedDeltaForScenario(machine, scenario, date) {
  if (scenario.freeForPilot) {
    return {
      expected: 0,
      baseRef: null,
      basePrice: 0,
      dcRef: null,
      dcPrice: 0
    };
  }

  const baseRef = scenario.ownerTariff
    ? (machine.ownerRef || 'hdv_proprio')
    : machine.hourlyRef;
  const basePrice = getTariffPrice(baseRef, date, ULM_SECTION_ID);

  let dcRef = null;
  let dcPrice = 0;

  if (scenario.instruction && machine.dcRef) {
    dcRef = machine.dcRef;
    dcPrice = getTariffPrice(dcRef, date, ULM_SECTION_ID);
  }

  const expected = round2(FLIGHT_DURATION_HOURS * (basePrice + dcPrice));

  return {
    expected,
    baseRef,
    basePrice,
    dcRef,
    dcPrice
  };
}

function findFlightIdByObservation(observation, sectionId) {
  const rows = mysqlRows(
    `SELECT vaid FROM volsa WHERE vaobs = '${escapeSqlString(observation)}' AND club = ${sectionId} ORDER BY vaid DESC LIMIT 1`
  );
  if (rows.length === 0) {
    return null;
  }
  return Number.parseInt(rows[0][0], 10);
}

async function selectOptionIfExists(page, selector, value) {
  const option = page.locator(`${selector} option[value="${value}"]`);
  await expect(option, `Missing option ${value} for selector ${selector}`).toHaveCount(1);
  await page.selectOption(selector, String(value));
}

async function setCheckbox(page, selector, checked) {
  const checkbox = page.locator(selector);
  if ((await checkbox.count()) === 0) {
    return;
  }
  if (checked) {
    await checkbox.check();
  } else {
    await checkbox.uncheck();
  }
}

async function createUlmFlight(page, machine, scenario, flightDate, uniqueTag) {
  await page.goto('/index.php/vols_avion/create');
  await page.locator('input[name="vadate"]').waitFor();

  const flightDateFr = flightDate.split('-').reverse().join('/');
  await page.fill('input[name="vadate"]', flightDateFr);
  await selectOptionIfExists(page, 'select[name="vamacid"]', machine.immat);
  await selectOptionIfExists(page, 'select[name="vapilid"]', PILOT_LOGIN);

  // Some categories (e.g. towing) only exist for specific machine types.
  // Return false so the caller can skip rather than fail.
  const catOption = page.locator(`select[name="vacategorie"] option[value="${scenario.category}"]`);
  if (await catOption.count() === 0) {
    return false;
  }
  await page.selectOption('select[name="vacategorie"]', String(scenario.category));

  // Keep explicit wall-clock values for UI readability.
  await page.fill('input[name="vahdeb"]', '22:00');
  await page.fill('input[name="vahfin"]', '23:00');
  await page.fill('input[name="vaatt"]', '1');

  // Read the starting horametre from the DB rather than from the hidden input.
  // The JS widget for horametre_mode=1 (minutes) clamps decimal parts > 59 to 0,
  // corrupting the hidden input when the DB value has centièmes > 59 (e.g., 1774.80).
  // getFormVacdeb() queries the DB directly and converts to the form's expected format.
  const vacdeb = getFormVacdeb(machine, ULM_SECTION_ID);
  const vacfin = round2(vacdeb + 1);

  await page.evaluate((args) => {
    const debut = document.querySelector('input[name="vacdeb"]');
    const fin = document.querySelector('input[name="vacfin"]');
    const duree = document.querySelector('input[name="vaduree"]');
    if (debut) debut.value = args.vacdeb;
    if (fin) fin.value = args.vacfin;
    if (duree) duree.value = '1';
  }, {
    vacdeb: String(vacdeb),
    vacfin: String(vacfin)
  });

  await setCheckbox(page, 'input[type="checkbox"][name="vadc"], #vadc', !!scenario.instruction);

  // vanumvi (discovery flight number) is required for category 1 (Vol de découverte).
  // It is a free-text field — fill with a unique test identifier so JS/server validation pass.
  if (scenario.category === 1) {
    const vanumviInput = page.locator('input[name="vanumvi"]');
    if (await vanumviInput.count() > 0) {
      await vanumviInput.fill(`VD-${machine.immat}`);
    }
  }

  const observation = `PW_ULM_BILLING_${uniqueTag}_${machine.immat}_${scenario.key}`;
  await page.fill('textarea[name="vaobs"], input[name="vaobs"]', observation);

  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('domcontentloaded');

  const bodyText = await page.textContent('body');
  expect(bodyText).not.toContain('Fatal error');
  expect(bodyText).not.toContain('A PHP Error was encountered');
  expect(bodyText).not.toContain('An uncaught Exception was encountered');

  // Persistency check: the flight must exist in table volsa.
  await expect.poll(
    () => findFlightIdByObservation(observation, ULM_SECTION_ID),
    { message: `Flight not found in volsa for observation=${observation}`, timeout: 3000 }
  ).not.toBeNull();

  return true;
}

// Computed once at module load (synchronous DB calls via execSync).
const TODAY = new Date().toISOString().slice(0, 10);
const UNIQUE_TAG = String(Date.now());
const MACHINES = getUlmMachines(ULM_SECTION_ID);
const PILOT_ACCOUNT_ID = getPilot411AccountId(PILOT_LOGIN, ULM_SECTION_ID);

// One entry per (machine × scenario) combination, used as test.each input.
const COMBINATIONS = MACHINES.flatMap((machine) =>
  SCENARIOS.map((scenario) => ({ machine, scenario }))
);

test.describe('ULM billing scenarios on all machines', () => {
  test.beforeAll(async () => {
    test.skip(...await sansSections('ULM'));
  });

  // Serial mode is required: tests share the pilot 411 account balance.
  // Parallel execution would corrupt before/after delta measurements.
  test.describe.configure({ mode: 'serial' });

  test.beforeEach(async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(TEST_ADMIN.username, TEST_ADMIN.password, TEST_ADMIN.section);
    const sectionValue = await page.locator('select[name="section"]').inputValue();
    expect(sectionValue).toBe(TEST_ADMIN.section);
  });

  // Delete all test flights through the application endpoint so that the full
  // accounting cascade (ecritures + comptes balances) is properly reversed.
  test.afterAll(async ({ browser }) => {
    const flightIds = mysqlRows(
      `SELECT vaid FROM volsa WHERE vaobs LIKE 'PW_ULM_BILLING_${escapeSqlString(UNIQUE_TAG)}_%' AND club = ${ULM_SECTION_ID}`
    ).map((r) => Number.parseInt(r[0], 10));

    if (flightIds.length === 0) return;

    const context = await browser.newContext();
    const page = await context.newPage();
    const loginPage = new LoginPage(page);
    await loginPage.open();
    await loginPage.login(TEST_ADMIN.username, TEST_ADMIN.password, TEST_ADMIN.section);

    for (const id of flightIds) {
      await deleteViaApp(page, 'vols_avion', id);
      await page.waitForLoadState('domcontentloaded');
    }

    await context.close();
  });

  // Each combination uses a distinct date (TODAY + index) so that the pilot
  // is never double-booked on the same day, which would be rejected by the
  // pilote_au_sol / machine_au_sol server-side validation added in 2026-05.
  COMBINATIONS.forEach(({ machine, scenario }, combinationIndex) => {
    const testDate = (() => {
      const d = new Date(TODAY);
      d.setUTCDate(d.getUTCDate() + combinationIndex);
      return d.toISOString().slice(0, 10);
    })();

    /**
     * Scénario: Un vol ULM débite le pilote du montant prévu
     *   Étant donné un ULM et un type de vol donnés, avec leurs tarifs
     *   Quand on enregistre un vol de ce type
     *   Alors le solde du pilote varie exactement du montant attendu
     */
    test(`machine=${machine.immat} scenario=${scenario.key}`, async ({ page }) => {
      const before = getAccountBalance(PILOT_ACCOUNT_ID);
      const expectedInfo = expectedDeltaForScenario(machine, scenario, testDate);

      const created = await createUlmFlight(page, machine, scenario, testDate, UNIQUE_TAG);
      if (!created) {
        test.skip(true, `Category ${scenario.category} (${scenario.key}) not available for machine ${machine.immat}`);
        return;
      }

      const after = getAccountBalance(PILOT_ACCOUNT_ID);
      const delta = round2(after - before);

      expect(
        delta,
        [
          `machine=${machine.immat}`,
          `scenario=${scenario.key}`,
          `before=${before}`,
          `after=${after}`,
          `delta=${delta}`,
          `expected=${expectedInfo.expected}`,
          `baseRef=${expectedInfo.baseRef}`,
          `basePrice=${expectedInfo.basePrice}`,
          `dcRef=${expectedInfo.dcRef}`,
          `dcPrice=${expectedInfo.dcPrice}`
        ].join(' | ')
      ).toBe(expectedInfo.expected);
    });
  });
});
