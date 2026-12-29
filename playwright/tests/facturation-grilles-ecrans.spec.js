/**
 * Écrans des grilles tarifaires de la facturation configurable.
 *
 * Les versions créées ont une date d'effet lointaine et sont supprimées à la
 * fin : aucun vol n'est concerné.
 *
 * @feature Facturation et tarifs
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const MARQUE = 'Test écrans grilles';
const DATE = '2099-01-01';

let db;
let dernierId;

async function supprimerVersions() {
  await db.execute(
    `DELETE FROM facturation_configs WHERE id > ?
       AND created_by IN ('testtresorier', 'testadmin')`, [dernierId]);
}

async function connecter(page, login) {
  const loginPage = new LoginPage(page);
  await loginPage.open();
  await loginPage.login(login, 'password', '1');
}

/** Crée un brouillon pour la section du trésorier et lui donne sa date */
async function creerBrouillon(page) {
  await page.goto('/grilles_tarifaires/page');
  await page.selectOption('#grilles-club', { label: 'Planeur' });
  await page.selectOption('#grilles-source', 'generique');
  await page.click('#grilles-creer button[type=submit]');
  await expect(page.locator('#grilles-statut')).toHaveText('Brouillon');
  await page.fill('#grilles-date', DATE);
  await page.fill('#grilles-commentaire', MARQUE);
}

test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  const [r] = await db.query(
    'SELECT COALESCE(MAX(id), 0) AS id FROM facturation_configs');
  dernierId = r[0].id;
});

test.afterEach(supprimerVersions);
test.afterAll(async () => { await db.end(); });

/**
 * Scénario: Un cas oublié empêche l'activation jusqu'à sa correction
 *   Étant donné un trésorier qui prépare des grilles pour sa section
 *   Quand il supprime toutes les lignes des heures de vol
 *   Alors les cas oubliés sont signalés
 *   Et l'activation est impossible
 *   Quand il ajoute une ligne qui convient à tous les vols
 *   Alors plus aucune erreur n'est signalée
 *   Et il peut activer les grilles, qui ne sont plus modifiables
 */
test('forgotten case blocks activation until fixed', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await creerBrouillon(page);
  await expect(page.locator('#grilles-valide')).toBeVisible();

  const lignes = page.locator('table[data-table=heures] tbody tr');
  while (await lignes.count() > 0) {
    await lignes.first().locator('button:has(.fa-trash)').click();
  }
  await expect(page.locator('.grilles-cas')).toBeVisible();
  await expect(page.locator('#grilles-activer')).toBeDisabled();

  // Un brouillon incomplet s'enregistre
  await page.click('#grilles-enregistrer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
  await expect(page.locator('.grilles-cas')).toBeVisible();

  await page.click('.grilles-cas');
  await expect(lignes).toHaveCount(1);
  await expect(page.locator('#grilles-activer')).toBeDisabled();
  await page.click('#grilles-ajouter');
  await expect(lignes).toHaveCount(2);
  // Tarif de repli : toutes les machines n'ont pas de tarif horaire
  for (const i of [0, 1]) {
    await lignes.nth(i).locator('[data-champ=produit_defaut]')
      .selectOption({ index: 1 });
  }
  await expect(page.locator('#grilles-valide')).toBeVisible();

  await page.click('#grilles-activer');
  await page.click('#grilles-confirmer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('active');
  const version = page.locator('#grilles-versions tr', { hasText: MARQUE });
  await expect(version.locator('.badge')).toHaveText('Active');

  await version.locator('a').first().click();
  await expect(page.locator('#grilles-statut')).toHaveText('Active');
  await expect(page.locator('#grilles-enregistrer')).toHaveCount(0);
});

/**
 * Scénario: Le trésorier accède aux grilles sans connaître leur adresse
 *   Étant donné un trésorier qui n'est pas membre du conseil d'administration
 *   Quand il ouvre le tableau de bord de la trésorerie
 *   Alors une carte le mène aux grilles tarifaires
 *   Et le menu de la comptabilité les propose aussi
 */
test('the treasurer reaches the grids from dashboard and menu', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await page.goto('/welcome/section/treasurer');
  await page.click('.sub-card a[href*="grilles_tarifaires"]');
  await expect(page.locator('#grilles-en-vigueur')).toBeVisible();
  await page.locator('.nav-link.dropdown-toggle', { hasText: 'Compta' }).click();
  await page.click('.dropdown-menu a[href*="grilles_tarifaires"]');
  await expect(page.locator('#grilles-en-vigueur')).toBeVisible();
});

/**
 * Scénario: Une saisie contenant du code n'est jamais exécutée
 *   Étant donné un trésorier qui prépare des grilles
 *   Quand il écrit des balises et des guillemets dans un libellé
 *   Alors ils sont affichés tels quels après l'enregistrement
 *   Quand il écrit du code dans un libellé et dans le commentaire
 *   Alors ce code n'est exécuté sur aucune page
 */
test('code typed in a grid is never executed', async ({ page }) => {
  const texte = '<b>"Vol" & l\'école</b>';
  const code = '</script><img src=x onerror="window.pirate=1">';
  const libelle = page.locator('[data-champ=libelle]').first();
  const enregistrer = async () => {
    await page.click('#grilles-enregistrer');
    await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
  };
  await connecter(page, 'testtresorier');
  await creerBrouillon(page);
  await page.fill('#grilles-commentaire', texte);
  await libelle.fill(texte);
  await enregistrer();
  await expect(libelle).toHaveValue(texte);
  await expect(page.locator('#grilles-commentaire')).toHaveValue(texte);

  await page.fill('#grilles-commentaire', code);
  await libelle.fill(code);
  await enregistrer();
  await expect(page.locator('#grilles-form img')).toHaveCount(0);
  expect(await page.evaluate(() => window.pirate)).toBeUndefined();
  await page.goto('/grilles_tarifaires/page');
  await expect(page.locator('#grilles-versions')).toBeVisible();
  await expect(page.locator('#grilles-versions img')).toHaveCount(0);
  expect(await page.evaluate(() => window.pirate)).toBeUndefined();
});

/**
 * Scénario: Une ancienne version est reprise comme brouillon
 *   Étant donné une version existante
 *   Quand le trésorier la copie
 *   Alors un nouveau brouillon contient les mêmes lignes
 *   Et la version d'origine reste en place
 */
test('a version can be copied as a draft', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await creerBrouillon(page);
  await page.locator('[data-champ=libelle]').first().fill('Libellé repris');
  await page.click('#grilles-enregistrer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');

  await page.goto('/grilles_tarifaires/page');
  await page.locator('#grilles-versions tr', { hasText: MARQUE })
    .locator('button:has(.fa-copy)').click();
  await expect(page.locator('#grilles-commentaire')).toHaveValue(/^Copie de la version/);
  await expect(page.locator('[data-champ=libelle]').first())
    .toHaveValue('Libellé repris');
  await page.goto('/grilles_tarifaires/page');
  await expect(page.locator('#grilles-versions tr', { hasText: MARQUE }))
    .toHaveCount(1);
});

/**
 * Scénario: Deux modifications simultanées ne s'écrasent pas
 *   Étant donné un brouillon ouvert sur deux pages
 *   Quand la première page est enregistrée, puis la seconde
 *   Alors la seconde est refusée avec une explication
 *   Et sa saisie reste affichée
 */
test('concurrent edits are not overwritten', async ({ page, context }) => {
  await connecter(page, 'testtresorier');
  await creerBrouillon(page);
  await page.click('#grilles-enregistrer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');

  const autre = await context.newPage();
  await autre.goto(page.url());
  await autre.fill('#grilles-commentaire', MARQUE + ' A');
  await autre.click('#grilles-enregistrer');
  await expect(autre.locator('#grilles-compte-rendu')).toContainText('enregistré');

  await page.fill('#grilles-commentaire', MARQUE + ' B');
  await page.click('#grilles-enregistrer');
  await expect(page.locator('.grilles-refus')).toContainText('entre-temps');
  await expect(page.locator('#grilles-commentaire')).toHaveValue(MARQUE + ' B');
});

/**
 * Scénario: Le trésorier d'une section ne touche pas aux grilles communes
 *   Étant donné des grilles communes préparées par l'administrateur
 *   Quand le trésorier d'une seule section les consulte
 *   Alors il peut les lire, mais pas les modifier ni les supprimer
 *   Et une tentative de suppression est refusée avec une explication
 */
test('a section treasurer cannot change the common grids', async ({ page }) => {
  await connecter(page, 'testadmin');
  await page.goto('/grilles_tarifaires/page');
  await page.selectOption('#grilles-club', '');
  await page.click('#grilles-creer button[type=submit]');
  await expect(page.locator('#grilles-statut')).toHaveText('Brouillon');
  const id = page.url().split('/').pop();
  await page.goto('/auth/logout');

  await connecter(page, 'testtresorier');
  await page.goto(`/grilles_tarifaires/edit/${id}`);
  await expect(page.locator('#grilles-onglets')).toBeVisible();
  await expect(page.locator('#grilles-enregistrer')).toHaveCount(0);
  await page.evaluate((n) => {
    const f = document.createElement('form');
    f.method = 'post';
    f.action = `/grilles_tarifaires/supprimer/${n}`;
    document.body.appendChild(f);
    f.requestSubmit();
  }, id);
  await expect(page.locator('#grilles-compte-rendu')).toContainText('pas le droit');
  await page.goto(`/grilles_tarifaires/edit/${id}`);
  await expect(page.locator('#grilles-statut')).toHaveText('Brouillon');
});

/**
 * Scénario: Un membre sans rôle de trésorier n'a pas accès aux grilles
 *   Étant donné un membre sans rôle de trésorier
 *   Quand il demande les grilles tarifaires
 *   Alors l'accès lui est refusé
 */
test('a plain member is denied', async ({ page }) => {
  await connecter(page, 'testuser');
  await page.goto('/grilles_tarifaires/page');
  await expect(page.locator('#grilles-creer')).toHaveCount(0);
  await expect(page.locator('#grilles-en-vigueur')).toHaveCount(0);
});
