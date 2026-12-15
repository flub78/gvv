/**
 * Avion créé par un test, pour ne pas dépendre de la flotte du club.
 *
 *   const avion = await creerAvionTest(section, { tarif: true });
 *   ... avion.immat ...
 *   await avion.retirer();   // dans afterAll, même en cas d'échec
 *
 * Avec { tarif: true }, l'avion reçoit un tarif à 0 € créé lui aussi, ce qui
 * permet d'enregistrer des vols : la facturation de ces vols touche les
 * comptes du pilote, qui sont alors remis exactement tels que relevés à la
 * création de l'avion. Les vols de l'avion sont supprimés par retirer().
 *
 * L'immatriculation est propre au processus : deux fichiers de tests qui
 * tournent en parallèle n'ont pas le même avion. Un même fichier qui
 * l'utilise dans plusieurs tests doit être en mode serial.
 */
const mysql = require('mysql2/promise');
const { DB_CONFIG_EXACT } = require('./gvv-config');
const { creerProduitVd } = require('./vdProduit');
const { releverComptes, remettreComptes } = require('./comptaCleanup');

/**
 * @param {number|string} section section de l'avion
 * @param {object} [options]
 * @param {boolean} [options.tarif] avion facturable, à 0 € (false par défaut)
 * @param {number} [options.horametreMode] format de l'horamètre (0 par défaut,
 *   1 pour heures et minutes)
 * @param {string} [options.modele] modèle affiché
 * @returns {Promise<{immat: string, section: number,
 *   retirer: function(): Promise<void>}>}
 */
async function creerAvionTest(section, options = {}) {
    const immat = `F-PW${String(Date.now()).slice(-4)}`
        + String(process.pid).slice(-2);
    const db = await mysql.createConnection(DB_CONFIG_EXACT);
    let tarif = null;
    let releve = null;
    try {
        if (options.tarif) {
            releve = await releverComptes(db);
            tarif = await creerProduitVd(section, { prix: 0, vd: false });
        }
        await db.query(
            `INSERT INTO machinesa (macconstruc, macmodele, macimmat, macplaces,
                                    club, actif, maprix, horametre_mode)
             VALUES ('Playwright', ?, ?, 2, ?, 1, ?, ?)`,
            [options.modele || 'Test', immat, section,
                tarif ? tarif.reference : '', options.horametreMode || 0]);
    } catch (e) {
        if (tarif) await tarif.retirer();
        throw e;
    } finally {
        await db.end();
    }
    return {
        immat,
        section: Number(section),
        retirer: () => retirerAvionTest(immat, tarif, releve),
    };
}

async function retirerAvionTest(immat, tarif, releve) {
    const db = await mysql.createConnection(DB_CONFIG_EXACT);
    try {
        await db.query('DELETE FROM volsa WHERE vamacid = ?', [immat]);
        await db.query('DELETE FROM machinesa WHERE macimmat = ?', [immat]);
        if (tarif) await tarif.retirer();
        if (releve) await remettreComptes(db, releve);
    } finally {
        await db.end();
    }
}

module.exports = { creerAvionTest };
