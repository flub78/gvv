/**
 * Écrans des grilles tarifaires de la facturation configurable.
 *
 * Les versions créées ont une date d'effet lointaine et sont supprimées à la
 * fin : aucun vol n'est concerné.
 *
 * @feature Facturation et tarifs
 */
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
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
async function creerBrouillon(page, domaine = 'avion', depart = 'generique') {
  await page.goto(`/grilles_tarifaires/page/${domaine}`);
  await page.selectOption('#grilles-club', { label: 'Planeur' });
  await page.selectOption('#grilles-source', depart);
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
 *   Et la page le renvoie à un chapitre du guide qui existe
 */
test('the treasurer reaches the grids from dashboard and menu', async ({ page }) => {
  await connecter(page, 'testtresorier');
  await page.goto('/welcome/section/treasurer');
  await page.click('.sub-card a[href*="grilles_tarifaires"]');
  await expect(page.locator('#grilles-en-vigueur')).toBeVisible();
  await page.locator('.nav-link.dropdown-toggle', { hasText: 'Compta' }).click();
  await page.click('.dropdown-menu a[href*="grilles_tarifaires"]');
  await expect(page.locator('#grilles-en-vigueur')).toBeVisible();

  const guide = await page.locator('#grilles-guide').getAttribute('href');
  const [fichier, ancre] = guide.split('/blob/main/')[1].split('#');
  const titres = fs.readFileSync(path.join(__dirname, '../..', fichier), 'utf8')
    .split('\n').filter((l) => /^#+ /.test(l))
    .map((l) => l.replace(/^#+ /, '').toLowerCase().replace(/ /g, '-'));
  expect(titres).toContain(ancre);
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
 * Scénario: Le trésorier prépare et essaie des grilles pour les planeurs
 *   Étant donné un brouillon équivalent à la facturation planeur actuelle
 *   Quand le trésorier ajoute un tarif de remorqué selon la hauteur
 *   Alors la hauteur, les tranches et le libellé sont enregistrés tels
 *     quels, espaces compris
 *   Quand il décrit un vol remorqué plus haut
 *   Alors il voit le prix du remorqué, et la ligne de grille en cause
 *   Et une heure mal écrite est refusée avec une explication
 *   Et aucun achat n'est créé
 */
test('glider grids can be edited and simulated', async ({ page }) => {
  const [[machine]] = await db.query(
    `SELECT m.mpimmat FROM machinesp m
       JOIN produits p ON p.reference = m.mprix AND p.club = m.club
       JOIN tarifs t ON t.produit_id = p.id
      WHERE m.club = 1 AND m.actif = 1 AND m.mpprive = 0
        AND t.date <= CURDATE() AND t.prix > 0 LIMIT 1`);
  const [[produit]] = await db.query(
    `SELECT p.reference FROM produits p JOIN tarifs t ON t.produit_id = p.id
      WHERE p.club = 1 AND t.date <= CURDATE() AND t.prix > 0 LIMIT 1`);
  test.skip(!machine || !produit, 'aucun planeur ou produit avec un tarif');
  const [[avant]] = await db.query('SELECT COALESCE(MAX(id), 0) AS n FROM achats');

  await connecter(page, 'testtresorier');
  await creerBrouillon(page, 'planeur', 'ulm');
  await page.click('[data-grille=lancement]');
  const lignes = page.locator('table[data-table=lancement] tbody tr');
  const nombre = await lignes.count();
  await page.click('#grilles-ajouter');
  await expect(lignes).toHaveCount(nombre + 1);
  for (let i = nombre; i > 0; i--) {
    await lignes.nth(i).locator('button:has(.fa-arrow-up)').click();
  }
  const ligne = lignes.first();
  await ligne.locator('details[data-champ=lancement] summary').click();
  await ligne.locator('details[data-champ=lancement] input[value="3"]').check();
  await ligne.locator('[data-champ=hauteur_min]').fill('700');
  await ligne.locator('[data-champ=produit]').selectOption(produit.reference);
  await ligne.locator('[data-champ=quantite_fonction]').selectOption('tranches');
  await ligne.locator('[data-champ=quantite_seuil]').fill('500');
  await ligne.locator('[data-champ=quantite_pas]').fill('100');
  await ligne.locator('[data-champ=libelle]').fill('  Haut {heure} ');

  // Un critère peu courant s'affiche à la demande
  await expect(ligne.locator('[data-champ=categorie]')).toHaveCount(0);
  await page.selectOption('#grilles-critere', 'categorie');
  await expect(ligne.locator('[data-champ=categorie]')).toBeVisible();

  await page.click('#grilles-enregistrer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
  await page.click('[data-grille=lancement]');
  await expect(ligne.locator('[data-champ=hauteur_min]')).toHaveValue('700');
  await expect(ligne.locator('[data-champ=hauteur_max]')).toHaveValue('');
  await expect(ligne.locator('[data-champ=quantite_pas]')).toHaveValue('100');
  await expect(ligne.locator('[data-champ=libelle]')).toHaveValue('  Haut {heure} ');

  await page.click('#grilles-simuler');
  await page.selectOption('#sim-vpmacid', machine.mpimmat);
  await page.selectOption('#sim-vppilid', 'testtresorier');
  await page.fill('#sim-vpaltrem', '850');
  await page.fill('#sim-vpduree', '1:30');
  await page.click('#sim-calculer');
  const remorque = page.locator('#sim-resultat tbody tr', { hasText: 'Haut 14h00' });
  await expect(remorque).toContainText('3,00');
  await expect(remorque).toContainText('Lancement, ligne 1');
  await expect(page.locator('#sim-resultat tbody tr', { hasText: 'Heures de vol' }))
    .toContainText('1,50');

  await page.fill('#sim-vpduree', '90');
  await page.click('#sim-calculer');
  await expect(page.locator('#sim-refus')).toContainText('par exemple 1:30');

  const [[apres]] = await db.query(
    "SELECT COUNT(*) AS n FROM achats WHERE id > ? AND saisie_par = 'testtresorier'",
    [avant.n]);
  expect(apres.n).toBe(0);
});

for (const [domaine, depart] of [['avion', 'generique'], ['planeur', 'cpta']]) {
  /**
   * Scénario: L'éditeur est utilisable avec un lecteur d'écran
   *   Étant donné un brouillon pour les vols avion ou planeur
   *   Quand le trésorier parcourt chaque grille
   *   Alors chaque champ d'une ligne porte un nom qui dit à quoi il sert
   *   Et deux champs d'une même ligne n'ont pas le même nom
   */
  test(`every field of the ${domaine} editor has its own name`, async ({ page }) => {
    await connecter(page, 'testtresorier');
    await creerBrouillon(page, domaine, depart);
    const onglets = page.locator('[data-grille]');
    let champs = 0;
    for (let i = 0; i < await onglets.count(); i++) {
      await onglets.nth(i).click();
      await page.click('#grilles-ajouter');
      const lignes = await page.locator('table[data-table] tbody tr')
        .evaluateAll((trs) => trs.map((tr) => [...tr.querySelectorAll(
          'select, summary, input:not(details input)')].map((e) => {
          const label = e.closest('label');
          const texte = label ? [...label.childNodes]
            .filter((n) => n.nodeType === 3).map((n) => n.textContent)
            .join('') : '';
          return (e.getAttribute('aria-label') || texte).trim();
        })));
      for (const noms of lignes) {
        expect(noms).not.toContain('');
        expect(new Set(noms).size, noms.join(' | ')).toBe(noms.length);
        champs += noms.length;
      }
    }
    expect(champs).toBeGreaterThan(0);
  });
}

/**
 * Scénario: Le simulateur annonce les tickets sans les décompter
 *   Étant donné un pilote qui a un ticket de remorqué
 *   Et un brouillon où le remorqué se paie avec un ticket
 *   Quand le trésorier essaie un vol remorqué de ce pilote
 *   Alors il voit qu'un ticket serait décompté
 *   Et le pilote a toujours son ticket
 */
test('the simulator shows tickets without using them', async ({ page }) => {
  const [[machine]] = await db.query(
    'SELECT mpimmat FROM machinesp WHERE club = 1 AND actif = 1 LIMIT 1');
  test.skip(!machine, 'aucun planeur');
  const [[max]] = await db.query(
    'SELECT COALESCE(MAX(id), 0) + 1 AS id FROM type_ticket');
  try {
    await db.execute('INSERT INTO type_ticket (id, nom) VALUES (?, ?)',
      [max.id, 'zz remorqué']);
    await db.execute(
      `INSERT INTO tickets (date, pilote, quantite, description, saisie_par,
         club, type) VALUES (CURDATE(), 'testtresorier', 1, 'test',
         'testtresorier', 1, ?)`, [max.id]);

    await connecter(page, 'testtresorier');
    await creerBrouillon(page, 'planeur', 'ulm');
    await page.click('[data-grille=lancement]');
    const lignes = page.locator('table[data-table=lancement] tbody tr');
    while (await lignes.count() > 0) {
      await lignes.first().locator('button:has(.fa-trash)').click();
    }
    await page.click('#grilles-ajouter');
    await lignes.first().locator('[data-champ=produit]').selectOption({ index: 1 });
    await lignes.first().locator('[data-champ=paiement]')
      .selectOption(String(max.id));
    await page.click('#grilles-enregistrer');
    await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
    await page.click('[data-grille=lancement]');
    await expect(lignes.first().locator('[data-champ=paiement]'))
      .toHaveValue(String(max.id));

    await page.click('#grilles-simuler');
    await page.selectOption('#sim-vpmacid', machine.mpimmat);
    await page.selectOption('#sim-vppilid', 'testtresorier');
    await page.click('#sim-calculer');
    await expect(page.locator('#sim-tickets')).toContainText('1 ticket « zz remorqué »');
    const [[solde]] = await db.query(
      'SELECT SUM(quantite) AS n, COUNT(*) AS lignes FROM tickets WHERE type = ?',
      [max.id]);
    expect(Number(solde.n)).toBe(1);
    expect(solde.lignes).toBe(1);
  } finally {
    await db.execute('DELETE FROM tickets WHERE type = ?', [max.id]);
    await db.execute('DELETE FROM type_ticket WHERE id = ?', [max.id]);
  }
});

/**
 * Scénario: Le trésorier limite un forfait et récompense le treuillard
 *   Étant donné un brouillon pour les vols planeur
 *   Quand le trésorier limite des heures à 15 par an, sans compter les 30
 *     premières minutes de chaque vol
 *   Et qu'il donne un dixième de ticket au treuillard
 *   Alors ces réglages sont encore là après l'enregistrement
 *   Quand il essaie un vol d'une heure et demie avec un treuillard
 *   Alors une heure est facturée et le crédit du treuillard est annoncé
 */
test('yearly quota, free minutes and ticket credits', async ({ page }) => {
  const [[machine]] = await db.query(
    `SELECT m.mpimmat FROM machinesp m
       JOIN produits p ON p.reference = m.mprix AND p.club = m.club
       JOIN tarifs t ON t.produit_id = p.id
      WHERE m.club = 1 AND m.actif = 1 AND m.mpprive = 0
        AND t.date <= CURDATE() AND t.prix > 0 LIMIT 1`);
  test.skip(!machine, 'aucun planeur avec un tarif');
  const [[max]] = await db.query(
    'SELECT COALESCE(MAX(id), 0) + 1 AS id FROM type_ticket');
  try {
    await db.execute('INSERT INTO type_ticket (id, nom) VALUES (?, ?)',
      [max.id, 'zz treuil']);
    await connecter(page, 'testtresorier');
    await creerBrouillon(page, 'planeur', 'ulm');
    const heures = page.locator('table[data-table=heures] tbody tr');
    while (await heures.count() > 0) {
      await heures.first().locator('button:has(.fa-trash)').click();
    }
    await page.click('#grilles-ajouter');
    await heures.first().locator('[data-champ=quantite_seuil]').fill('30');
    await heures.first().locator('[data-champ=quantite_quota]').fill('15');
    await expect(page.locator('#grilles-erreurs')).toContainText('Heures de vol');
    await page.click('#grilles-ajouter');

    await page.click('[data-grille=credits]');
    const credits = page.locator('table[data-table=credits] tbody tr');
    await page.click('#grilles-ajouter');
    await credits.first().locator('[data-champ=ticket_type]')
      .selectOption(String(max.id));
    await credits.first().locator('[data-champ=quantite_parametre]').fill('0,1');
    await page.click('#grilles-enregistrer');
    await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
    await expect(heures.first().locator('[data-champ=quantite_seuil]')).toHaveValue('30');
    await expect(heures.first().locator('[data-champ=quantite_quota]')).toHaveValue('15');
    await page.click('[data-grille=credits]');
    await expect(credits.first().locator('[data-champ=ticket_type]'))
      .toHaveValue(String(max.id));

    await page.click('#grilles-simuler');
    await page.selectOption('#sim-vpmacid', machine.mpimmat);
    await page.selectOption('#sim-vppilid', 'testtresorier');
    await page.selectOption('#sim-vpautonome', '2');
    await page.selectOption('#sim-pilote_remorqueur', 'testtresorier');
    await page.fill('#sim-vpduree', '1:30');
    await page.click('#sim-calculer');
    await expect(page.locator('#sim-resultat tbody tr', { hasText: 'Heures de vol, ligne 1' }))
      .toContainText('1,00');
    await expect(page.locator('#sim-credits')).toContainText('0,1 ticket « zz treuil »');
    const [[tickets]] = await db.query(
      'SELECT COUNT(*) AS n FROM tickets WHERE type = ?', [max.id]);
    expect(tickets.n).toBe(0);
  } finally {
    await db.execute('DELETE FROM tickets WHERE type = ?', [max.id]);
    await db.execute('DELETE FROM type_ticket WHERE id = ?', [max.id]);
  }
});

/**
 * Scénario: Les grilles planeur s'échangent par fichier
 *   Étant donné des grilles planeur exportées
 *   Quand l'administrateur charge ce fichier dans l'onglet des planeurs
 *   Alors le contenu lui est montré et il peut en faire un brouillon
 *   Et les produits de remplacement des moins de 25 ans sont gardés
 *   Quand il le charge dans l'onglet des avions
 *   Alors il est refusé, avec l'onglet à utiliser
 */
test('glider grids can be exchanged by file', async ({ page }) => {
  await connecter(page, 'testadmin');
  await creerBrouillon(page, 'planeur', 'accabs');
  const remplacants = () => page.locator(
    'table[data-table=lancement] [data-champ=produit_defaut]')
    .evaluateAll((l) => l.map((s) => s.value).filter((v) => v));
  await page.click('[data-grille=lancement]');
  const attendus = await remplacants();
  expect(attendus).toContain('Remorqué 500m');
  await page.click('#grilles-enregistrer');
  await expect(page.locator('#grilles-compte-rendu')).toContainText('enregistré');
  await page.goto('/grilles_tarifaires/page/planeur');
  const [telechargement] = await Promise.all([
    page.waitForEvent('download'),
    page.locator('#grilles-versions tr', { hasText: MARQUE })
      .locator('a[href*="/exporter/"]').click(),
  ]);
  const morceaux = [];
  for await (const m of await telechargement.createReadStream()) {
    morceaux.push(m);
  }
  const charger = async (domaine) => {
    await page.goto(`/grilles_tarifaires/page/${domaine}`);
    await page.selectOption('#grilles-import-club', { label: 'Planeur' });
    await page.setInputFiles('#grilles-fichier', { name: 'grilles.csv',
      mimeType: 'text/csv', buffer: Buffer.concat(morceaux) });
    await page.click('#grilles-importer button[type=submit]');
  };

  await charger('avion');
  await expect(page.locator('#import-danger')).toContainText('Planeur');
  await charger('planeur');
  await expect(page.locator('#import-differences')).toContainText('Treuillé');
  await page.click('#import-confirmer');
  await expect(page.locator('#grilles-statut')).toHaveText('Brouillon');
  await page.click('[data-grille=lancement]');
  expect(await remplacants()).toEqual(attendus);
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

/**
 * Scénario: Un produit absent d'une section est signalé dans les grilles communes
 *   Étant donné un produit qui n'existe que dans une section du club
 *   Quand un super-trésorier facture ce produit dans des grilles communes
 *   Alors il est averti que les vols des autres sections seraient refusés
 *   Mais il peut quand même activer les grilles
 */
test('a product missing in a section is reported', async ({ page }) => {
  const produit = 'zz test absent';
  const [sections] = await db.query(
    'SELECT id FROM sections WHERE gestion_avions = 1 ORDER BY id');
  test.skip(sections.length < 2, 'il faut deux sections avec des vols avion');
  const [comptes] = await db.query('SELECT MIN(id) AS id FROM comptes');
  await db.execute(
    `INSERT INTO produits (reference, description, compte, club)
       VALUES (?, 'test', ?, ?)`, [produit, comptes[0].id, sections[0].id]);
  try {
    await connecter(page, 'testadmin');
    await page.goto('/grilles_tarifaires/page/avion');
    await page.selectOption('#grilles-club', '');
    await page.selectOption('#grilles-source', 'generique');
    await page.click('#grilles-creer button[type=submit]');
    await expect(page.locator('#grilles-valide')).toBeVisible();

    const derniere = page.locator('table[data-table=heures] tbody tr').last();
    await derniere.locator('[data-champ=produit_source]')
      .selectOption('produit');
    await derniere.locator('[data-champ=produit]').selectOption(produit);
    await expect(page.locator('#grilles-avertissements'))
      .toContainText(produit);
    await expect(page.locator('#grilles-activer')).toBeEnabled();
  } finally {
    await db.execute('DELETE FROM produits WHERE reference = ?', [produit]);
  }
});
