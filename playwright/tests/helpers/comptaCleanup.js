/**
 * Retrait des écritures créées par un test Playwright.
 *
 * La connexion doit être ouverte avec DB_CONFIG_EXACT (helpers/gvv-config).
 *
 * Une écriture enregistrée par l'application ajoute son montant au débit et
 * au crédit de ses deux comptes, et renseigne leur date et auteur de
 * modification s'ils étaient vides. Le retrait défait exactement cela : il
 * retire le montant de chaque écriture supprimée (par différence, en une
 * requête), puis remet la date et l'auteur de modification relevés avant le
 * test. Il ne recopie jamais les soldes d'un relevé : les specs tournent en
 * parallèle, et une autre peut modifier les mêmes comptes pendant ce temps
 * (comptes 411 des utilisateurs de test, comptes de produits).
 *
 * Usage :
 *   const releve = await releverComptes(connection);   // avant le test
 *   ...
 *   await retirerEcritures(connection, releve, 'description = ?', [marque]);
 */

/** Colonnes de suivi d'un compte, que l'application renseigne */
const SUIVI = ['updated_at', 'updated_by'];

/**
 * @param {import('mysql2/promise').Connection} connection
 * @returns {Promise<Map<number, object>>} les comptes du club, par identifiant
 */
async function releverComptes(connection) {
    const [rows] = await connection.query('SELECT * FROM comptes');
    return new Map(rows.map((r) => [r.id, r]));
}

/**
 * Remet la date et l'auteur de modification relevés des comptes donnés,
 * sans toucher à leurs soldes.
 *
 * @param {import('mysql2/promise').Connection} connection
 * @param {Map<number, object>} releve relevé pris par releverComptes()
 * @param {Iterable<number>} ids comptes à remettre
 */
async function remettreSuivi(connection, releve, ids) {
    for (const id of ids) {
        const avant = releve.get(id);
        if (!avant) continue;
        await connection.query(
            'UPDATE comptes SET updated_at = ?, updated_by = ? WHERE id = ?',
            [avant.updated_at, avant.updated_by, id]);
    }
}

/**
 * Supprime les écritures choisies, retire leur montant des soldes de leurs
 * comptes et remet le suivi de ces comptes tel que relevé.
 *
 * @param {import('mysql2/promise').Connection} connection
 * @param {Map<number, object>} releve relevé pris par releverComptes()
 * @param {string} where condition SQL qui désigne les écritures du test
 * @param {Array} params paramètres de la condition
 * @returns {Promise<number>} nombre d'écritures supprimées
 */
async function retirerEcritures(connection, releve, where, params = []) {
    const [ecritures] = await connection.query(
        `SELECT id, compte1, compte2, montant FROM ecritures WHERE ${where}`,
        params);
    // Soldes et suppression ensemble ou pas du tout : interrompu entre les
    // deux, le nettoyage suivant retirerait le montant une seconde fois
    for (const e of ecritures) {
        await connection.beginTransaction();
        try {
            await connection.query(
                'UPDATE comptes SET debit = debit - ? WHERE id = ?',
                [e.montant, e.compte1]);
            await connection.query(
                'UPDATE comptes SET credit = credit - ? WHERE id = ?',
                [e.montant, e.compte2]);
            await connection.query('DELETE FROM ecritures WHERE id = ?',
                [e.id]);
            await connection.commit();
        } catch (err) {
            await connection.rollback();
            throw err;
        }
    }
    await remettreSuivi(connection, releve,
        new Set(ecritures.flatMap((e) => [e.compte1, e.compte2])));
    return ecritures.length;
}

/**
 * Remet la date et l'auteur de modification relevés des comptes dont le
 * suivi a changé depuis le relevé, par exemple après la suppression par
 * l'application des vols facturés pendant le test : l'application a déjà
 * défait les montants, mais laisse le suivi renseigné. Les soldes ne sont
 * jamais recopiés du relevé.
 *
 * @param {import('mysql2/promise').Connection} connection
 * @param {Map<number, object>} releve relevé pris par releverComptes()
 * @returns {Promise<number>} nombre de comptes remis
 */
async function remettreComptes(connection, releve) {
    const [apres] = await connection.query(
        'SELECT id, updated_at, updated_by FROM comptes');
    const changes = apres.filter((ligne) => {
        const avant = releve.get(ligne.id);
        return avant && SUIVI.some((c) => String(avant[c]) !== String(ligne[c]));
    }).map((ligne) => ligne.id);
    await remettreSuivi(connection, releve, changes);
    return changes.length;
}

module.exports = {
    releverComptes, retirerEcritures, remettreComptes, remettreSuivi,
};
