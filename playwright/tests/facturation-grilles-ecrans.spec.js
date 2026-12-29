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
 * Scénario: Le trésorier essaie un brouillon sur un vol fictif
 *   Étant donné un brouillon de grilles
 *   Quand le trésorier décrit un vol au tarif de la machine
 *   Alors il voit chaque ligne de facturation et la ligne de grille en cause
 *   Quand il choisit un vol de découverte
 *   Alors il est averti que ce vol n'est pas facturé, et pourquoi
 *   Et aucun achat n'est créé
 */
test('a draft can be simulated', async ({ page }) => {
  // Une machine de la section dont le tarif horaire s'applique aujourd'hui
  const [machines] = await db.query(
    `SELECT m.macimmat FROM machinesa m
       JOIN produits p ON p.reference = m.maprix AND p.club = 1
       JOIN tarifs t ON t.produit_id = p.id
      WHERE m.club = 1 AND m.actif = 1 AND t.date <= CURDATE()
        AND t.prix > 0 LIMIT 1`);
  test.skip(!machines.length, 'aucune machine avec un tarif horaire');
  const [avant] = await db.query('SELECT COALESCE(MAX(id), 0) AS n FROM achats');

  await connecter(page, 'testtresorier');
  await creerBrouillon(page);
  await page.click('#grilles-enregistrer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
  await page.click('#grilles-simuler');
  await page.selectOption('#sim-vamacid', machines[0].macimmat);
  await page.selectOption('#sim-vapilid', 'testtresorier');
  await page.fill('#sim-vaduree', '1,50');
  await page.click('#sim-calculer');
  const ligne = page.locator('#sim-resultat tbody tr').first();
  await expect(ligne).toContainText('1,50');
  await expect(ligne).toContainText('Heures de vol, ligne 6');

  await page.selectOption('#sim-vacategorie', { label: 'Vol de découverte' });
  await page.click('#sim-calculer');
  await expect(page.locator('#sim-rien')).toBeVisible();
  await expect(page.locator('#sim-appliquees')).toContainText('Exceptions, ligne 1');

  await page.fill('#sim-vaduree', 'deux');
  await page.click('#sim-calculer');
  await expect(page.locator('#sim-refus')).toContainText('nombres positifs');

  const [apres] = await db.query(
    "SELECT COUNT(*) AS n FROM achats WHERE id > ? AND saisie_par = 'testtresorier'",
    [avant[0].n]);
  expect(apres[0].n).toBe(0);
});

/**
 * Scénario: L'administrateur charge une version préparée dans un tableur
 *   Étant donné une version exportée puis modifiée dans un tableur
 *   Quand l'administrateur charge le fichier
 *   Alors les différences avec les grilles en place lui sont montrées
 *   Et un produit inconnu est signalé
 *   Quand il confirme
 *   Alors un brouillon est créé, qui ne peut pas être activé en l'état
 */
test('a spreadsheet can be loaded as a draft', async ({ page }) => {
  await connecter(page, 'testadmin');
  await creerBrouillon(page);
  await page.click('#grilles-activer');
  await page.click('#grilles-confirmer');
  const version = page.locator('#grilles-versions tr', { hasText: MARQUE });
  await expect(version.locator('.badge')).toHaveText('Active');

  const [telechargement] = await Promise.all([
    page.waitForEvent('download'),
    version.locator('a[href*="/exporter/"]').click(),
  ]);
  const morceaux = [];
  for await (const m of await telechargement.createReadStream()) {
    morceaux.push(m);
  }
  const contenu = Buffer.concat(morceaux).toString('utf8');
  const charger = async (texte) => {
    await page.goto('/grilles_tarifaires/page');
    await page.selectOption('#grilles-import-club', { label: 'Planeur' });
    await page.setInputFiles('#grilles-fichier',
      { name: 'grilles.csv', mimeType: 'text/csv', buffer: Buffer.from(texte) });
    await page.click('#grilles-importer button[type=submit]');
  };

  await charger(contenu);
  await expect(page.locator('#import-identique')).toBeVisible();

  await charger('un texte quelconque');
  await expect(page.locator('#import-danger')).toContainText('CSV');
  await expect(page.locator('#import-form')).toHaveCount(0);

  const lignes = contenu.trimEnd().split('\n');
  const derniere = 'supplements;;;;produit;Produit zz inconnu;;fixe;1;Essai;payeur;non';
  await charger([...lignes, derniere].join('\n'));
  await expect(page.locator('#import-warning')).toContainText('Produit zz inconnu');
  await expect(page.locator('#import-differences tbody tr')).toHaveCount(1);
  await page.click('#import-confirmer');
  await expect(page.locator('#grilles-statut')).toHaveText('Brouillon');
  await expect(page.locator('#grilles-erreurs')).toContainText('Produit zz inconnu');
  await expect(page.locator('#grilles-activer')).toBeDisabled();
});

/**
 * Scénario: Un trésorier ne charge pas de version depuis un fichier
 *   Étant donné un trésorier qui n'est pas administrateur
 *   Quand il consulte les grilles tarifaires
 *   Alors le chargement d'un fichier ne lui est pas proposé
 *   Et une tentative est refusée avec une explication
 */
test('a treasurer cannot load a file', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await page.goto('/grilles_tarifaires/page');
  await expect(page.locator('#grilles-creer')).toBeVisible();
  await expect(page.locator('#grilles-importer')).toHaveCount(0);
  await page.evaluate(() => {
    const f = document.createElement('form');
    f.method = 'post';
    f.action = '/grilles_tarifaires/importer_confirmer';
    f.innerHTML = '<input name="club" value="1">';
    document.body.appendChild(f);
    f.requestSubmit();
  });
  await expect(page.locator('#grilles-compte-rendu')).toContainText('administrateur');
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
