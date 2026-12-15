const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { deleteTestVds } = require('./helpers/vdCleanup');
const { creerProduitVd } = require('./helpers/vdProduit');
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');
const { releverComptes } = require('./helpers/comptaCleanup');
const LoginPage = require('./helpers/LoginPage');

const VD_CREATE_URL = '/index.php/vols_decouverte/create';

// Produit de vol de découverte créé par le test, dans la section du compte
// client (411) d'idefix
let produit;
// Comptes relevés avant le test, remis tels quels après le débit
let releve;

async function loginAs(page, username, password) {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login(username, password, String(produit.section));
}

async function checkNoPhpErrors(page) {
  const bodyText = await page.textContent('body');
  expect(bodyText).not.toContain('Fatal error');
  expect(bodyText).not.toContain('Parse error');
  expect(bodyText).not.toContain('A PHP Error was encountered');
  expect(bodyText).not.toContain('An uncaught Exception was encountered');
}

test.describe('Vols decouverte - Creer et debiter', () => {
  // Un seul worker pour le fichier : un relevé pris par un worker pendant
  // qu'un autre modifie les mêmes données remettrait ses modifications
  test.describe.configure({ mode: 'serial' });
  // Bons créés (et débits associés), supprimés en fin de suite
  const benefPrefixes = [];

  test.beforeAll(async () => {
    const db = await mysql.createConnection(DB_CONFIG_EXACT);
    try {
      const [[compte]] = await db.query(
        "SELECT club FROM comptes WHERE pilote = 'idefix' AND codec = '411' ORDER BY club LIMIT 1");
      expect(compte, "compte 411 d'idefix (bin/create_test_users.sh)").toBeTruthy();
      produit = await creerProduitVd(compte.club);
      releve = await releverComptes(db);
    } finally {
      await db.end();
    }
  });

  test.afterAll(async () => {
    await deleteTestVds(benefPrefixes, releve);
    if (produit) await produit.retirer();
  });

  /**
   * @feature Vols de découverte
   * Scénario: Un gestionnaire vend un bon et se le débite en une fois
   *   Étant donné un gestionnaire des vols de découverte qui a un compte client
   *   Quand il enregistre la vente d'un bon en choisissant de se la débiter
   *   Alors le bouton porte son nom
   *   Et la vente est confirmée
   */
  test('gestion_vd voit le bouton "Creer et debiter" et il cree le vol + debite le compte 411', async ({ page }) => {
    await loginAs(page, 'idefix', 'password');

    await page.goto(VD_CREATE_URL);
    await page.waitForLoadState('domcontentloaded');
    await checkNoPhpErrors(page);

    const debitButton = page.locator('button[name="button"][value="create_and_debit"]');
    await expect(debitButton).toBeVisible();
    // Label includes the connected member's display name
    await expect(debitButton).toContainText('Idefix');

    const timestamp = Date.now();
    const beneficiaire = `PW VD DEBIT ${timestamp}`;
    benefPrefixes.push(beneficiaire);

    await page.selectOption('select[name="product"]', produit.reference);
    await page.fill('input[name="beneficiaire"]', beneficiaire);
    await page.fill('input[name="de_la_part"]', 'Playwright');
    await page.fill('input[name="beneficiaire_email"]', `pw-vd-debit-${timestamp}@example.test`);
    await page.fill('input[name="urgence"]', '0600000000');

    await debitButton.click();
    await page.waitForLoadState('domcontentloaded');
    await checkNoPhpErrors(page);

    // Success message shown on the redisplayed form
    await expect(page.locator('body')).toContainText('succès');
  });

  /**
   * @feature Vols de découverte
   * Scénario: Sans compte client, la vente débitée est refusée clairement
   *   Étant donné un utilisateur qui n'a pas de compte client dans la section
   *   Quand il enregistre la vente d'un bon en choisissant de se la débiter
   *   Alors un message lui indique qu'il lui faut un compte client
   */
  test('utilisateur sans compte 411 est bloqué avec un message clair', async ({ page }) => {
    await loginAs(page, 'testadmin', 'password');

    await page.goto(VD_CREATE_URL);
    await page.waitForLoadState('domcontentloaded');

    const debitButton = page.locator('button[name="button"][value="create_and_debit"]');
    await expect(debitButton).toBeVisible();

    const timestamp = Date.now();
    benefPrefixes.push(`PW VD NOACCOUNT ${timestamp}`);
    await page.selectOption('select[name="product"]', produit.reference);
    await page.fill('input[name="beneficiaire"]', `PW VD NOACCOUNT ${timestamp}`);
    await page.fill('input[name="de_la_part"]', 'Playwright');
    await page.fill('input[name="beneficiaire_email"]', `pw-vd-noaccount-${timestamp}@example.test`);
    await page.fill('input[name="urgence"]', '0600000000');

    await debitButton.click();
    await page.waitForLoadState('domcontentloaded');
    await checkNoPhpErrors(page);

    await expect(page.locator('body')).toContainText('compte client (411)');
  });
});
