/**
 * Produit de vol de découverte créé par un test, pour ne pas dépendre des
 * produits du club : un compte de produits, le produit (bon de vol de
 * découverte, proposé au public) et son tarif, dans une section du club.
 *
 *   const produit = await creerProduitVd(section);
 *   ...
 *   await produit.retirer();   // dans afterAll, même en cas d'échec
 *
 * Avec { vd: false }, le produit est un produit ordinaire (ni bon, ni
 * proposé au public), par exemple le tarif d'une machine créée par le test.
 *
 * Seuls le produit, son tarif et son compte sont supprimés : les bons créés
 * avec ce produit sont à supprimer par le test (helpers/vdCleanup).
 */
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./gvv-config');

/**
 * @param {number|string} section section du produit
 * @param {object} [options]
 * @param {number} [options.prix] prix du bon (100 par défaut)
 * @param {number} [options.personnes] nombre de passagers maximum (1)
 * @param {boolean} [options.vd] bon de vol de découverte (true par défaut)
 * @returns {Promise<{reference: string, produitId: number, compteId: number,
 *   section: number, retirer: function(): Promise<void>}>}
 */
async function creerProduitVd(section, options = {}) {
    const prix = options.prix ?? 100;
    const personnes = options.personnes ?? 1;
    const vd = options.vd ?? true;
    const marque = `PW VD ${Date.now()}${Math.floor(Math.random() * 1000)}`;
    const reference = 'pwvd' + Date.now().toString(36)
        + Math.floor(Math.random() * 1000);
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        const [compte] = await db.query(
            `INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit,
                                  club, saisie_par)
             VALUES (?, '', ?, '706', 1, 0, 0, ?, 'testadmin')`,
            [marque.slice(0, 48), marque, section]);
        const [produit] = await db.query(
            `INSERT INTO produits (reference, description, compte, club,
                                   nb_personnes_max, type_ticket, is_cotisation,
                                   public, created_by, created_at, updated_by,
                                   updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, 'playwright', NOW(), 'playwright',
                     NOW())`,
            [reference, `${vd ? 'Vol de découverte' : 'Produit'} ${marque}`,
                compte.insertId, section, personnes, vd ? 1 : 0, vd ? 1 : 0]);
        await db.query(
            `INSERT INTO tarifs (produit_id, date, prix, nb_tickets, created_by,
                                 created_at, updated_by, updated_at)
             VALUES (?, '2000-01-01', ?, 0, 'playwright', NOW(), 'playwright',
                     NOW())`,
            [produit.insertId, prix]);
        return {
            reference,
            produitId: produit.insertId,
            compteId: compte.insertId,
            section: Number(section),
            retirer: () => retirerProduitVd(produit.insertId, compte.insertId),
        };
    } finally {
        await db.end();
    }
}

async function retirerProduitVd(produitId, compteId) {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        await db.query('DELETE FROM tarifs WHERE produit_id = ?', [produitId]);
        await db.query('DELETE FROM produits WHERE id = ?', [produitId]);
        await db.query('DELETE FROM comptes WHERE id = ?', [compteId]);
    } finally {
        await db.end();
    }
}

/** Première section du club, hors la section « toutes sections » (id 0) */
async function premiereSection() {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        const [[s]] = await db.query(
            'SELECT id FROM sections WHERE id <> 0 ORDER BY id LIMIT 1');
        return s.id;
    } finally {
        await db.end();
    }
}

module.exports = { creerProduitVd, premiereSection };
