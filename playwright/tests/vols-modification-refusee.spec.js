/**
 * @feature Saisie des vols
 *
 * Un vol dont la modification est refusée garde sa facturation et ses
 * événements ; une modification acceptée ne les perd pas non plus.
 *
 * Les vols, achats et événements sont créés par le test et supprimés à la fin.
 *
 * Usage :
 *   npx playwright test tests/vols-modification-refusee.spec.js --reporter=line
 */
const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const MARQUE = 'test modification refusee';
const MACHINE = 'F-ZZMR';
const PRODUIT = 'zz modification refusee';
const jour = (decalage) => new Date(Date.now() - decalage * 86400000)
  .toISOString().slice(0, 10);
const DATE = jour(0);
const VEILLE = jour(1).split('-').reverse().join('/');

const CAS = {
  avion: {
    table: 'volsa', cle: 'vaid', achat: 'vol_avion', evenement: 'evaid',
    date: 'vadate', obs: 'vaobs', machines: 'machinesa', immat: 'macimmat',
    fiche: { macconstruc: 'Z', macmodele: 'Z', maprix: PRODUIT },
    vol: {
      vacdeb: 1, vacfin: 2, vaduree: 1, vadc: 0,
      vacategorie: 0, vaatt: 1, vahdeb: 5, vahfin: 6,
      payeur: '', pourcentage: 0, facture: 0,
    },
    machine: 'vamacid', pilote: 'vapilid',
  },
  planeur: {
    table: 'volsp', cle: 'vpid', achat: 'vol_planeur', evenement: 'evpid',
    date: 'vpdate', obs: 'vpobs', machines: 'machinesp', immat: 'mpimmat',
    fiche: { mpconstruc: 'Z', mpmodele: 'Z', mpprive: 0, mprix: PRODUIT,
      mmax_facturation: 180 },
    vol: {
      vpcdeb: 5, vpcfin: 6, vpduree: 60, vpdc: 0,
      vpcategorie: 0, vpautonome: 4, vpaltrem: 0, vpticcolle: 0,
      vplieudeco: 'LFOI', vplieuatt: 'LFOI',
      payeur: '', pourcentage: 0, facture: 0,
    },
    machine: 'vpmacid', pilote: 'vppilid',
  },
};

let db;

// Les deux cas créent le même produit
test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
  db = await mysql.createConnection({ ...DB_CONFIG, dateStrings: true });
});

test.afterAll(async () => { await db.end(); });

async function supprimerMachine(c) {
  await db.query(`DELETE FROM ${c.machines} WHERE ${c.immat} = ?`, [MACHINE]);
  await db.query(`DELETE t FROM tarifs t JOIN produits p ON p.id = t.produit_id
    WHERE p.reference = ?`, [PRODUIT]);
  await db.query('DELETE FROM produits WHERE reference = ?', [PRODUIT]);
}

/** Vol d'une machine dont le tarif commence le jour même */
async function creer(c, typesEvenements) {
  const [[pilote]] = await db.query(
    `SELECT mlogin FROM membres JOIN comptes ON pilote = mlogin
      WHERE codec = '411' AND comptes.club = ? AND membres.actif = 1
      LIMIT 1`, [c.section]);
  const [[compte]] = await db.query(
    "SELECT id FROM comptes WHERE codec LIKE '70%' AND club = ? LIMIT 1",
    [c.section]);
  test.skip(!pilote || !compte, 'ni pilote ni compte de vente');
  await supprimerMachine(c);
  const [produit] = await db.query('INSERT INTO produits SET ?', {
    reference: PRODUIT, description: 'test', compte: compte.id,
    club: c.section });
  await db.query('INSERT INTO tarifs SET ?', {
    produit_id: produit.insertId, date: DATE, prix: 10 });
  await db.query(`INSERT INTO ${c.machines} SET ?`, { ...c.fiche,
    [c.immat]: MACHINE, club: c.section, actif: 1 });

  const [vol] = await db.query(`INSERT INTO ${c.table} SET ?`,
    { ...c.vol, [c.date]: DATE, [c.machine]: MACHINE, [c.obs]: MARQUE,
      [c.pilote]: pilote.mlogin, club: c.section });
  const id = vol.insertId;
  await db.query('INSERT INTO achats SET ?', {
    date: DATE, produit: PRODUIT, quantite: 1, prix: 0,
    pilote: pilote.mlogin, description: MARQUE, facture: 0,
    saisie_par: 'test', club: c.section, [c.achat]: id,
  });
  for (const etype of typesEvenements) {
    await db.query('INSERT INTO events SET ?', {
      emlogin: pilote.mlogin, etype, edate: DATE,
      ecomment: MARQUE, [c.evenement]: id,
    });
  }
  return id;
}

/** Ce qui est attaché au vol */
async function etat(c, id) {
  const [[vol]] = await db.query(
    `SELECT ${c.date} AS date, ${c.obs} AS obs FROM ${c.table} WHERE ${c.cle} = ?`, [id]);
  const [achats] = await db.query(
    `SELECT id FROM achats WHERE ${c.achat} = ?`, [id]);
  const [evenements] = await db.query(
    `SELECT etype FROM events WHERE ${c.evenement} = ? ORDER BY etype`, [id]);
  return { vol, achats: achats.map((a) => a.id),
    evenements: evenements.map((e) => Number(e.etype)) };
}

for (const [titre, nom, section, activites] of [
  ['avion', 'avion', 3, [3]],
  // Remorqueur : qualifications planeur et avion sur un même vol
  ['tow plane', 'avion', 1, [1, 3]],
  ['ULM', 'avion', 2, [2]],
  ['planeur', 'planeur', 1, [1, 4]],
]) {
  const c = { ...CAS[nom], section };
  /**
   * Scénario: Une modification refusée ne fait rien perdre au vol
   *   Étant donné un vol avion, remorqueur, ULM ou planeur facturé, avec ses qualifications
   *   Quand un administrateur le déplace à une date où l'heure de vol n'a pas de tarif
   *   Alors la modification est refusée avec une explication
   *   Et le vol garde sa date, sa facturation et ses qualifications
   *   Et elles restent cochées dans la fiche affichée
   *   Quand il change seulement le commentaire
   *   Alors la modification est enregistrée
   *   Et le vol a toujours sa facturation et une seule fois chaque qualification
   */
  test(`a refused change keeps the ${titre} flight intact`, async ({ page }) => {
    const [types] = await db.query(
      `SELECT MIN(id) AS id FROM events_types
        WHERE en_vol = 1 AND activite IN (?) GROUP BY activite ORDER BY 1`,
      [activites]);
    test.skip(types.length < activites.length, 'qualifications absentes');
    const qualifications = types.map((t) => t.id);
    const id = await creer(c, qualifications);
    const formulaire = `/index.php/vols_${nom}/edit/${id}`;
    const enregistrer = async (champ, valeur) => {
      await page.goto(formulaire);
      await page.locator(`[name="${champ}"]`).first().evaluate(
        (e, v) => { e.value = v; }, valeur);
      await page.locator('#body form [type=submit]:not([disabled])').first().click();
      await page.waitForLoadState('networkidle');
    };
    try {
      const login = new LoginPage(page);
      await login.open();
      await login.login('testadmin', 'password', String(c.section));
      const avant = await etat(c, id);
      expect(avant.evenements).toEqual(qualifications);

      await enregistrer(c.date, VEILLE);
      await expect(page.locator('#body .text-danger', { hasText: PRODUIT })
        .first()).toBeVisible();
      expect(await etat(c, id)).toEqual(avant);
      const cochees = await page.locator('input[name^="certificat"]:checked')
        .evaluateAll((e) => e.map((x) => Number(x.value)).sort((a, b) => a - b));
      expect(cochees).toEqual(qualifications);

      await enregistrer(c.obs, MARQUE + ' 2');
      const apres = await etat(c, id);
      expect(apres.vol).toEqual({ date: DATE, obs: MARQUE + ' 2' });
      expect(apres.achats.length).toBeGreaterThan(0);
      expect(apres.evenements).toEqual(qualifications);
    } finally {
      // Par l'application : elle retire aussi les écritures de la facturation
      await page.goto(formulaire);
      await page.evaluate(async (url) => {
        await fetch(url, { method: 'POST' });
      }, `/index.php/vols_${nom}/delete/${id}`);
      await db.query(`DELETE FROM events WHERE ${c.evenement} = ?`, [id]);
      await supprimerMachine(c);
    }
    const [restes] = await db.query(
      `SELECT ${c.cle} FROM ${c.table} WHERE ${c.cle} = ?`, [id]);
    expect(restes).toHaveLength(0);
    expect((await db.query(
      `SELECT id FROM achats WHERE ${c.achat} = ?`, [id]))[0]).toHaveLength(0);
  });
}
