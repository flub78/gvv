/**
 * Gestion des types de vol par le trésorier.
 *
 * Seuls des types créés par le test sont modifiés ; ils sont supprimés à la
 * fin, même en cas d'échec.
 *
 * @feature Facturation et tarifs
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const NOM = 'ZZ type écran';

let db;

const nettoyer = () => db.query(
  "DELETE FROM types_vol WHERE nom LIKE 'ZZ type écran%'");

async function connecter(page, login) {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login(login, 'password', '1');
}

test.describe.configure({ mode: 'serial' });
test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  await nettoyer();
});
test.afterEach(nettoyer);
test.afterAll(async () => { await db.end(); });

/**
 * Scénario: Le trésorier crée un type, le retire de la saisie et le supprime
 *   Étant donné un trésorier
 *   Quand il crée un type de vol avion
 *   Alors ce type est proposé à la saisie d'un vol
 *   Quand il ne le propose plus
 *   Alors il disparaît de la saisie, mais reste dans le filtre des vols
 *   Quand il le supprime
 *   Alors le type n'existe plus
 */
test('the treasurer manages a flight type', async ({ page, browser }) => {
  const contexte = await browser.newContext();
  const saisie = await contexte.newPage();
  await connecter(saisie, 'testadmin');
  const option = saisie.locator('#vacategorie option', { hasText: NOM });

  await connecter(page, 'testtresorier');
  await page.goto('/welcome/section/treasurer');
  await page.click('.sub-card a[href*="types_vol"]');
  await page.click('a[href$="types_vol/create/avion"]');
  await page.fill('#types-nom', NOM);
  await page.fill('#types-abrege', 'ZZ');
  await page.click('#types-enregistrer');
  await expect(page.locator('#types-compte-rendu')).toContainText('enregistré');
  await saisie.goto('/vols_avion/create');
  await expect(option).toHaveCount(1);

  const ligne = page.locator('#types-avion tr', { hasText: NOM });
  await ligne.locator('a').click();
  await page.uncheck('#types-actif');
  await page.click('#types-enregistrer');
  await expect(ligne).toContainText('non');
  await saisie.goto('/vols_avion/create');
  await expect(saisie.locator('#vacategorie')).toBeAttached();
  await expect(option).toHaveCount(0);
  await saisie.goto('/vols_avion/page');
  expect(await saisie.content()).toContain(NOM);
  await contexte.close();

  await ligne.locator('button').click();
  await page.click('#grilles-confirmer');
  await expect(page.locator('#types-compte-rendu')).toContainText('supprimé');
  await expect(ligne).toHaveCount(0);
});

/**
 * Scénario: Un type utilisé ne peut pas être supprimé
 *   Étant donné un type dont GVV se sert, et un type cité dans des grilles
 *   Quand le trésorier demande leur suppression
 *   Alors elle est refusée, avec la raison
 */
test('a type in use cannot be deleted', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await page.goto('/types_vol/page');
  const supprimer = async (id) => {
    await page.evaluate((n) => {
      const f = document.createElement('form');
      f.method = 'post';
      f.action = `/types_vol/supprimer/${n}`;
      document.body.appendChild(f);
      f.requestSubmit();
    }, id);
  };
  const [essai] = await db.query(
    "SELECT id FROM types_vol WHERE domaine = 'avion' AND numero = 2");
  await supprimer(essai[0].id);
  await expect(page.locator('#types-compte-rendu')).toContainText("GVV s'en sert");

  await db.query(
    `INSERT INTO types_vol (domaine, numero, nom, abrege)
     SELECT 'avion', MAX(numero) + 1, ?, 'ZZ' FROM types_vol
      WHERE domaine = 'avion'`, [NOM]);
  const [cree] = await db.query(
    'SELECT id, numero FROM types_vol WHERE nom = ?', [NOM]);
  const [version] = await db.query(
    'SELECT COALESCE(MAX(version), 0) + 1 AS v FROM facturation_configs');
  const [config] = await db.query(
    `INSERT INTO facturation_configs (domaine, version, date_effet)
     VALUES ('avion', ?, '2099-01-01')`, [version[0].v]);
  try {
    const [ligne] = await db.query(
      `INSERT INTO facturation_lignes (config_id, composante, rang, produit_source)
       VALUES (?, 'exceptions', 1, 'aucun')`, [config.insertId]);
    await db.query(
      `INSERT INTO facturation_criteres (ligne_id, critere, valeur)
       VALUES (?, 'type_vol', ?)`, [ligne.insertId, cree[0].numero]);
    await supprimer(cree[0].id);
    await expect(page.locator('#types-compte-rendu'))
      .toContainText(`version(s) ${version[0].v}`);
    await expect(page.locator('#types-avion')).toContainText(NOM);
  } finally {
    await db.query('DELETE FROM facturation_configs WHERE id = ?',
      [config.insertId]);
  }
});

/**
 * Scénario: Une saisie incorrecte est refusée sans être perdue
 *   Étant donné un trésorier qui ajoute un type de vol planeur
 *   Quand il lui donne le nom d'un type existant
 *   Alors il est averti et sa saisie reste affichée
 */
test('a duplicate name is refused', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await page.goto('/types_vol/page');
  const existant = await page.locator('#types-planeur tbody td').first().innerText();
  await page.click('a[href$="types_vol/create/planeur"]');
  await page.fill('#types-nom', existant);
  await page.fill('#types-abrege', 'ZZ');
  await page.click('#types-enregistrer');
  await expect(page.locator('#types-erreur')).toContainText('déjà ce nom');
  await expect(page.locator('#types-nom')).toHaveValue(existant);
});

/**
 * Scénario: Un vol planeur se saisit avec un type ajouté par le club
 *   Étant donné un type de vol planeur ajouté par le trésorier
 *   Quand on le choisit en saisissant un vol
 *   Alors le formulaire se comporte comme pour un vol ordinaire
 *   Et aucun message ne vient interrompre la saisie
 */
test('a club type can be chosen for a glider flight', async ({ page }) => {
  await db.query(
    `INSERT INTO types_vol (domaine, numero, nom, abrege)
     SELECT 'planeur', MAX(numero) + 1, ?, 'ZZ' FROM types_vol
      WHERE domaine = 'planeur'`, [NOM]);
  const messages = [];
  page.on('dialog', async (d) => {
    messages.push(d.message());
    await d.accept();
  });
  await connecter(page, 'testadmin');
  await page.goto('/vols_planeur/create');
  const type = page.locator('select[name=vpcategorie]');
  await type.selectOption({ label: NOM }, { force: true });
  await expect(type.locator('option:checked')).toHaveText(NOM);
  await expect(page.locator('.payeur').first()).toBeVisible();
  await expect(page.locator('.VI').first()).toBeHidden();
  expect(messages).toEqual([]);
});

/**
 * Scénario: Un membre sans rôle de trésorier n'a pas accès aux types de vol
 *   Étant donné un membre sans rôle de trésorier
 *   Quand il demande les types de vol
 *   Alors l'accès lui est refusé
 */
test('a plain member is denied', async ({ page }) => {
  await connecter(page, 'testuser');
  await page.goto('/types_vol/page');
  await expect(page.locator('#types-avion')).toHaveCount(0);
});
