/**
 * @feature Configuration
 *
 * Bannière propre au club : images, place de chacune, style du titre.
 *
 * program.php, l'historique et les vignettes créées sont remis en l'état.
 *
 * Usage :
 *   cd playwright
 *   npx playwright test tests/banniere-club-smoke.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { snapshotConfigFile, clubPath } = require('./helpers/gvvPaths');

const ADMIN_USER = { username: 'testadmin', password: 'password' };
const HEIGHT = 88;
const DIR = clubPath('uploads', 'configuration', 'banniere');

// Image PNG rouge de 8 x 8 points
const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAEklEQVR4nGP4z8CAFWEXHbQSACj/P8Fu7N9hAAAAAElFTkSuQmCC',
  'base64');
const image = name => ({ name, mimeType: 'image/png', buffer: PNG });
const files = () => (fs.existsSync(DIR) ? fs.readdirSync(DIR) : []);

async function login(page) {
  await page.goto('/auth/logout');
  await page.goto('/auth/login');
  await page.fill('input[name="username"]', ADMIN_USER.username);
  await page.fill('input[name="password"]', ADMIN_USER.password);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
}

async function openTab(page) {
  await page.goto('/parametres/index/apparence');
  await expect(page.locator('body')).not.toContainText('A PHP Error was encountered');
}

async function expectHeight(page) {
  const box = await page.locator('header.banniere').boundingBox();
  expect(box.height).toBe(HEIGHT);
}

/** Les images affichées sont réellement chargées. */
async function expectLoaded(locator) {
  for (const img of await locator.all()) {
    await expect.poll(() => img.evaluate(i => i.complete && i.naturalWidth)).toBe(160);
  }
}

test.describe('Bannière du club', () => {
  test.describe.configure({ mode: 'serial' });
  let restoreProgramFile = null;
  let historyMaxId = 0;
  let filesBefore = [];

  test.beforeAll(async () => {
    restoreProgramFile = snapshotConfigFile('program');
    filesBefore = files();
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      const [[h]] = await db.execute('SELECT COALESCE(MAX(id), 0) AS max_id FROM parametres_history');
      historyMaxId = h.max_id;
    } finally {
      await db.end();
    }
  });

  test.afterAll(async () => {
    if (restoreProgramFile !== null) {
      restoreProgramFile();
    }
    for (const f of files().filter(f => !filesBefore.includes(f))) {
      fs.unlinkSync(path.join(DIR, f));
    }
    const db = await mysql.createConnection(DB_CONFIG);
    try {
      await db.execute('DELETE FROM parametres_history WHERE id > ?', [historyMaxId]);
    } finally {
      await db.end();
    }
  });

  /**
   * Scénario: L'administrateur du club compose sa bannière
   *   Étant donné un administrateur du club
   *   Quand il choisit un style et dépose deux images, l'une à gauche du nom et l'autre à droite
   *   Alors un message confirme l'enregistrement
   *   Et la bannière montre chaque image à la place demandée
   *   Et la hauteur de la bannière n'a pas changé
   *   Et une personne non connectée voit la même bannière
   */
  test('club admin sets banner images and style', async ({ page, browser }) => {
    await login(page);
    await openTab(page);
    await page.selectOption('#f-banner_style', 'plaque');
    await page.fill('#f-banner_color', '#1f6f8b');
    await page.setInputFiles('#f-banner_image_1', image('un.png'));
    await page.selectOption('#f-banner_image_1_side', 'right');
    await page.setInputFiles('#f-banner_image_2', image('deux.png'));
    await page.selectOption('#f-banner_image_2_side', 'left');
    await page.click('#parametres-save');
    await expect(page.locator('#parametres-saved')).toBeVisible();

    // OPcache peut garder quelques secondes l'ancien fichier de configuration
    await expect(async () => {
      await openTab(page);
      await expect(page.locator('header.banniere-plaque')).toBeVisible();
      await expect(page.locator('.banniere-gauche img')).toHaveAttribute('src', /image\/2\?/);
      await expect(page.locator('.banniere-droite img[src*="image/1?"]')).toHaveCount(1);
    }).toPass({ timeout: 15000 });
    await expectLoaded(page.locator('.banniere-vignettes img'));
    await expectHeight(page);

    const visitor = await browser.newContext();
    try {
      const visit = await visitor.newPage();
      await visit.goto(new URL('/auth/forgot_password', page.url()).href);
      await expect(visit.locator('.banniere-gauche img')).toHaveCount(1);
      await expectLoaded(visit.locator('.banniere-vignettes img'));
      await expectHeight(visit);
    } finally {
      await visitor.close();
    }
  });

  /**
   * Scénario: L'administrateur du club retire une image
   *   Étant donné une bannière qui montre une image
   *   Quand l'administrateur retire cette image
   *   Alors elle ne figure plus dans la bannière
   *   Et elle ne peut plus être consultée
   *   Et la hauteur de la bannière n'a pas changé
   */
  test('club admin removes a banner image', async ({ page }) => {
    await login(page);
    await openTab(page);
    await page.check('#clear-banner_image_1');
    await page.click('#parametres-save');
    await expect(page.locator('#parametres-saved')).toBeVisible();

    await expect(async () => {
      await openTab(page);
      await expect(page.locator('.banniere-vignettes img[src*="image/1?"]')).toHaveCount(0);
    }).toPass({ timeout: 15000 });
    await expect(page.locator('#clear-banner_image_1')).toHaveCount(0);
    expect((await page.request.get('/banniere/image/1')).status()).toBe(404);
    await expectHeight(page);
  });

  /**
   * Scénario: Un fichier qui n'est pas une image est refusé
   *   Étant donné un administrateur du club
   *   Quand il dépose pour la bannière un fichier qui n'est pas une image
   *   Alors le motif du refus est affiché à côté de l'image concernée
   *   Et la bannière garde ses images
   */
  test('an invalid file is refused with a reason', async ({ page }) => {
    await login(page);
    await openTab(page);
    const before = files();
    await page.setInputFiles('#f-banner_image_2',
      { name: 'faux.png', mimeType: 'image/png', buffer: Buffer.from('ceci est un texte') });
    await page.click('#parametres-save');
    await expect(page.locator('#parametres-errors')).toBeVisible();
    await expect(page.locator('[data-param="banner_image_2"] .invalid-feedback')).not.toBeEmpty();
    expect(files()).toEqual(before);
    await expect(page.locator('.banniere-vignettes img[src*="image/2?"]')).toHaveCount(1);
  });
});
