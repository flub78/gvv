/**
 * Gestion et affectation des catégories de facturation par le trésorier.
 *
 * Le test crée son membre et ses catégories, et les supprime à la fin, même
 * en cas d'échec. La catégorie de testuser est remise à sa valeur.
 *
 * @feature Facturation et tarifs
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const NOM = 'ZZ catégorie A&B';
const MEMBRE = 'zzcatecran';

let db;
let categorieTestuser;

async function connecter(page, login) {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login(login, 'password', '1');
}

const categorieDe = async (login) => (await db.query(
  `SELECT c.nom FROM membres m LEFT JOIN categories_facturation c
     ON c.id = m.categorie_facturation WHERE m.mlogin = ?`,
  [login]))[0][0].nom;

async function creerCategorie(login) {
  const [r] = await db.query(
    'INSERT INTO categories_facturation (nom) VALUES (?)', [NOM]);
  await db.query(
    'UPDATE membres SET categorie_facturation = ? WHERE mlogin = ?',
    [r.insertId, login]);
}

test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  const [u] = await db.query(
    "SELECT categorie_facturation AS c FROM membres WHERE mlogin = 'testuser'");
  categorieTestuser = u[0].c;
});

test.beforeEach(async () => {
  await db.query(
    `INSERT INTO membres (mlogin, mnom, mprenom, memail, msexe, actif, ext)
     VALUES (?, 'Zzcatecran', 'Essai', 'zzcatecran@example.com', 'M', 1, 0)`,
    [MEMBRE]);
});

test.afterEach(async () => {
  await db.query('DELETE FROM membres WHERE mlogin = ?', [MEMBRE]);
  await db.query(
    "UPDATE membres SET categorie_facturation = ? WHERE mlogin = 'testuser'",
    [categorieTestuser]);
  await db.query(
    "DELETE FROM categories_facturation WHERE nom LIKE 'ZZ catégorie%'");
});

test.afterAll(async () => { await db.end(); });

/**
 * Scénario: Le trésorier crée une catégorie, l'affecte, la retire et la supprime
 *   Étant donné un trésorier et un membre sans catégorie
 *   Quand le trésorier crée une catégorie et l'affecte à ce membre
 *   Alors le membre a cette catégorie
 *   Quand le trésorier demande la suppression de la catégorie
 *   Alors elle est refusée, avec le nom du membre qui la porte
 *   Quand il retire la catégorie au membre puis la supprime
 *   Alors la catégorie n'existe plus
 */
test('the treasurer manages and assigns a category', async ({ page }) => {
  const rendu = page.locator('#cat-compte-rendu');
  const ligne = page.locator('#cat-categories tr', { hasText: NOM });
  await connecter(page, 'testtresorier');
  await page.goto('/welcome/section/treasurer');
  await page.click('.sub-card a[href*="categories_facturation"]');
  await page.click('a[href$="categories_facturation/create"]');
  await page.fill('#cat-nom', NOM);
  await page.click('#cat-enregistrer');
  await expect(rendu).toContainText('enregistrée');

  await page.click('#cat-affecter .select2-selection');
  await page.fill('.select2-search__field', 'zzcatecran');
  await page.click('.select2-results__option:has-text("Zzcatecran Essai")');
  await page.selectOption('#cat-categorie', { label: NOM });
  await page.click('#cat-affecter [type=submit]');
  await expect(rendu).toContainText(`Zzcatecran Essai a maintenant`);
  expect(await categorieDe(MEMBRE)).toBe(NOM);

  await ligne.locator('button').click();
  await page.click('#grilles-confirmer');
  await expect(rendu).toContainText('1 membre(s)');
  await expect(rendu).toContainText('Zzcatecran Essai');

  const membre = page.locator('#cat-membres tr', { hasText: 'Zzcatecran' });
  await membre.locator('select').selectOption('');
  await membre.locator('button').click();
  await expect(rendu).toContainText("n'a plus de catégorie");
  await expect(membre).toHaveCount(0);

  await ligne.locator('button').click();
  await page.click('#grilles-confirmer');
  await expect(rendu).toContainText('supprimée');
  await expect(ligne).toHaveCount(0);
});

/**
 * Scénario: Une catégorie utilisée par une grille tarifaire est conservée
 *   Étant donné une catégorie que personne ne porte
 *   Et une grille tarifaire en préparation qui l'utilise
 *   Quand le trésorier demande la suppression de la catégorie
 *   Alors elle est refusée, en citant la version de la grille
 */
test('a category used by a price grid is kept', async ({ page }) => {
  await creerCategorie('');
  const version = 987654;
  const [c] = await db.query(`INSERT INTO facturation_configs
    (domaine, version, date_effet) VALUES ('planeur', ?, '2099-01-01')`,
  [version]);
  try {
    const [l] = await db.query(`INSERT INTO facturation_lignes
      (config_id, composante, rang, produit_source)
      VALUES (?, 'heures', 1, 'aucun')`, [c.insertId]);
    await db.query(`INSERT INTO facturation_criteres
      (ligne_id, critere, valeur) SELECT ?, 'categorie', id
      FROM categories_facturation WHERE nom = ?`, [l.insertId, NOM]);

    const ligne = page.locator('#cat-categories tr', { hasText: NOM });
    await connecter(page, 'testtresorier');
    await page.goto('/categories_facturation');
    await ligne.locator('button').click();
    await page.click('#grilles-confirmer');
    await expect(page.locator('#cat-compte-rendu'))
      .toContainText(`Version ${version}`);
    await expect(ligne).toHaveCount(1);
  } finally {
    await db.query('DELETE FROM facturation_configs WHERE id = ?',
      [c.insertId]);
  }
});

/**
 * Scénario: Une catégorie dont GVV se sert ne peut pas être supprimée
 *   Étant donné la catégorie « moins de 25 ans » reprise de l'ancienne case
 *   Quand le trésorier demande sa suppression
 *   Alors elle est refusée, avec la raison
 */
test('the GVV category cannot be deleted', async ({ page }) => {
  const [c] = await db.query(
    "SELECT id FROM categories_facturation WHERE role = 'moins_25_ans'");
  await connecter(page, 'testtresorier');
  await page.goto('/categories_facturation/page');
  await page.evaluate((id) => {
    const f = document.createElement('form');
    f.method = 'post';
    f.action = `/categories_facturation/supprimer/${id}`;
    document.body.appendChild(f);
    f.requestSubmit();
  }, c[0].id);
  await expect(page.locator('#cat-compte-rendu')).toContainText("s'en sert");
});

/**
 * Scénario: La fiche du membre montre la catégorie sans permettre de la changer
 *   Étant donné un membre qui a une catégorie de facturation
 *   Quand un membre du conseil d'administration ouvre et enregistre sa fiche
 *   Alors il voit la catégorie, sans pouvoir la modifier
 *   Et la fiche est enregistrée
 *   Et la catégorie n'a pas changé, même si l'envoi a été forcé
 */
test('the member form shows but never changes it', async ({ page }) => {
  await creerCategorie(MEMBRE);
  await connecter(page, 'testca');
  await page.goto(`/membre/edit/${MEMBRE}`);
  const zone = page.locator('#categorie-facturation');
  await expect(zone).toContainText(NOM);
  await expect(zone.locator('input, select, a')).toHaveCount(0);
  await page.fill('[name=ville]', 'Zzville');
  await page.evaluate(() => {
    const champ = document.createElement('input');
    champ.type = 'hidden';
    champ.name = 'categorie_facturation';
    champ.value = '1';
    document.forms.saisie.appendChild(champ);
  });
  await Promise.all([
    page.waitForNavigation(),
    page.locator('form[name=saisie] [type=submit]').last().click(),
  ]);
  const [m] = await db.query(
    'SELECT ville FROM membres WHERE mlogin = ?', [MEMBRE]);
  expect(m[0].ville).toBe('Zzville');
  expect(await categorieDe(MEMBRE)).toBe(NOM);
});

/**
 * Scénario: Un membre voit sa catégorie, pas celle des autres
 *   Étant donné un membre ordinaire et un autre membre qui a une catégorie
 *   Quand le membre ordinaire consulte la liste des membres
 *   Alors la catégorie de l'autre membre n'y apparaît pas
 *   Et il n'a pas accès à la gestion des catégories
 *   Quand il a lui-même une catégorie et consulte sa fiche
 *   Alors il la voit
 */
test('a plain member only sees their own', async ({ page, browser }) => {
  await creerCategorie(MEMBRE);
  await connecter(page, 'testuser');
  // Page envoyée par le serveur : le navigateur n'en garde que 25 lignes
  const vue = await (await page.request.get('/membre/page')).text();
  expect(vue).toContain('Zzcatecran');
  expect(vue).not.toContain('ZZ catégorie');
  await page.goto(`/membre/edit/${MEMBRE}`);
  await expect(page.locator('#categorie-facturation')).toHaveCount(0);
  await page.goto('/categories_facturation/page');
  await expect(page.locator('#cat-categories')).toHaveCount(0);
  await db.query(
    `UPDATE membres SET categorie_facturation =
       (SELECT id FROM categories_facturation WHERE nom = ?)
     WHERE mlogin = 'testuser'`, [NOM]);
  await page.goto('/membre/ma_fiche');
  await expect(page.locator('#categorie-facturation')).toContainText(NOM);

  const contexte = await browser.newContext();
  const ca = await contexte.newPage();
  await connecter(ca, 'testca');
  const complete = await (await ca.request.get('/membre/page')).text();
  expect(complete).toContain('ZZ catégorie A&amp;B');
  expect(complete).not.toContain('A&amp;amp;B');
  await contexte.close();
});
