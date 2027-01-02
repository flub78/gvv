/**
 * Parcours complet d'un exercice clos, sur une section créée par le test :
 * clôture, saisie refusée, correction par écriture inverse, contrôle avec un
 * écart, réouverture motivée. Aucune section du club n'est touchée.
 *
 * @feature Comptabilité
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');
const LoginPage = require('./helpers/LoginPage');

const NOM = `zpwclos${Date.now()}`;
const ANNEE = new Date().getFullYear() - 1;
const comptes = {};
let db;
let section;
let recette;

const ecrire = async (date, debit, credit, montant) => {
  const [r] = await db.query(
    `INSERT INTO ecritures (annee_exercise, date_creation, date_op, compte1,
       compte2, montant, description, saisie_par, gel, club)
     VALUES (?, ?, ?, ?, ?, ?, ?, 'playwright', 0, ?)`,
    [date.slice(0, 4), date, date, comptes[debit], comptes[credit], montant,
      NOM, section]);
  return r.insertId;
};

test.beforeAll(async () => {
  db = await mysql.createConnection(DB_CONFIG);
  const [s] = await db.query('INSERT INTO sections (nom) VALUES (?)', [NOM]);
  section = s.insertId;
  for (const code of ['102', '120', '129', '411', '512', '606', '706']) {
    const [c] = await db.query(
      `INSERT INTO comptes (nom, codec, actif, saisie_par, club)
       VALUES (?, ?, 1, 'playwright', ?)`, [`${NOM} ${code}`, code, section]);
    comptes[code] = c.insertId;
  }
  recette = await ecrire(`${ANNEE}-05-01`, '411', '706', 500);
  await ecrire(`${ANNEE}-06-01`, '606', '512', 120);
});

test.afterAll(async () => {
  if (!db) return;
  if (section) {
    for (const table of ['ecritures', 'comptes']) {
      await db.query(`DELETE FROM ${table} WHERE club = ?`, [section]);
    }
    for (const table of ['clotures_historique', 'clotures']) {
      await db.query(`DELETE FROM ${table} WHERE section = ?`, [section]);
    }
    await db.query('DELETE FROM sections WHERE id = ?', [section]);
  }
  await db.end();
});

const sansErreur = async (page) => {
  await expect(page.locator('body')).not.toContainText(
    /PHP Error|Fatal error|uncaught Exception/);
};

/**
 * Scénario: Un exercice est clos, corrigé sans être rouvert, contrôlé, puis rouvert
 *   Étant donné une section dont l'exercice est terminé
 *   Quand l'administrateur le clôture
 *   Alors la clôture figure dans l'historique
 *   Quand il saisit une écriture dans cet exercice
 *   Alors elle est refusée avec la date de gel
 *   Quand il veut supprimer une écriture close
 *   Alors l'annulation par une écriture inverse lui est proposée
 *   Et, après confirmation, la saisie de l'écriture correcte, préremplie
 *   Quand une écriture close est altérée directement dans la base
 *   Alors le contrôle affiche l'écart, qu'il accepte avec un motif
 *   Quand il rouvre l'exercice avec un motif
 *   Alors la section n'a plus de date de gel et l'historique garde le motif
 */
test('closed year: close, correct, check, reopen', async ({ page }) => {
  test.setTimeout(120000);
  page.on('dialog', d => d.accept());
  const login = new LoginPage(page);
  await login.open();
  await login.login('testadmin', 'password', String(section));
  const fin = `31/12/${ANNEE}`;

  await test.step('clôture', async () => {
    await page.goto('/comptes/cloture');
    await sansErreur(page);
    await expect(page.locator('h2')).toContainText(NOM);
    await page.locator('select[name="capital"]')
      .selectOption(String(comptes['102']), { force: true });
    await page.click('#btn-cloturer');
    await page.goto('/comptes/historique_clotures');
    await expect(page.locator('#historique-clotures tbody tr'))
      .toHaveCount(1);
    await expect(page.locator('#historique-clotures')).toContainText(fin);
  });

  await test.step('saisie refusée', async () => {
    await page.goto('/compta/create');
    await page.fill('input[name="date_op"]', fin);
    await page.keyboard.press('Escape');
    for (const [champ, code] of [['compte1', '606'], ['compte2', '512']]) {
      await page.locator(`select[name="${champ}"]`)
        .selectOption(String(comptes[code]), { force: true });
    }
    await page.fill('input[name="montant"]', '10');
    await page.fill('#body [name="description"]', NOM);
    await page.locator('input[value="Créer"], button:text-is("Créer")')
      .first().click();
    await expect(page.locator('#body')).toContainText(fin);
    const [lignes] = await db.query(
      'SELECT id FROM ecritures WHERE club = ? AND montant = 10', [section]);
    expect(lignes).toHaveLength(0);
  });

  await test.step('écriture inverse', async () => {
    await page.goto(`/compta/journal_compte/${comptes['411']}`);
    await page.locator('select[name="year"]').selectOption(String(ANNEE));
    await expect(page.locator(`a[href$="compta/annuler/${recette}"]`))
      .toBeVisible();
    await page.locator(`a[href$="compta/delete/${recette}"]`).click();
    await expect(page).toHaveURL(new RegExp(`compta/annuler/${recette}$`));
    await expect(page.locator('.alert-danger')).toContainText(fin);
    await expect(page.locator('#body')).toContainText(
      "modifie le résultat de l'exercice en cours");
    await page.click('#btn-confirmer');
    await expect(page.locator('.alert-success')).toBeVisible();
    await page.click('#btn-corriger');
    await sansErreur(page);
    await expect(page.locator('input[name="montant"]'))
      .toHaveValue(/^500/);
    await expect(page.locator('select[name="compte1"]'))
      .toHaveValue(String(comptes['411']));
  });

  await test.step('contrôle', async () => {
    await page.goto('/dbchecks/clotures');
    await expect(page.locator('.badge.bg-success')).toBeVisible();
    await db.query('UPDATE ecritures SET montant = 510 WHERE id = ?',
      [recette]);
    await page.reload();
    await expect(page.locator('.badge.bg-danger')).toContainText('2');
    await expect(page.locator('.ecarts')).toContainText('10,00');
    await page.fill('textarea[name="motif"]', 'vérifié');
    await page.click('button:text("Accepter ces écarts")');
    await expect(page.locator('.alert-success')).toBeVisible();
    await expect(page.locator('.badge.bg-danger')).toHaveCount(0);
  });

  await test.step('réouverture', async () => {
    await page.goto('/comptes/decloture');
    await expect(page.locator('#ecritures-cloture tbody tr'))
      .toHaveCount(2);
    await page.fill('#motif', 'facture oubliée');
    await page.click('#btn-confirm-decloture');
    await expect(page.locator('.alert-success')).toContainText('rouvert');
    await page.goto('/comptes/historique_clotures');
    await expect(page.locator('#historique-clotures')).toContainText(
      'facture oubliée');
    await page.goto('/dates_gel/page');
    await sansErreur(page);
    await expect(page.locator('#dates-gel')).toHaveCount(0);
  });
});
