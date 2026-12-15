/**
 * Relevé de lignes au début d'un test, remises telles quelles à la fin.
 *
 * Pour les tests qui passent par l'application : elle modifie parfois plus
 * que la ligne visée (renumérotation d'un ordre d'affichage, date de
 * modification, valeur par défaut). Relever les lignes concernées avant, puis
 * les remettre après, rend la base telle que le test l'a trouvée.
 *
 * La connexion doit être ouverte avec DB_CONFIG_EXACT (helpers/gvv-config) :
 * les dates restent des chaînes et reviennent identiques.
 */

/**
 * @param {import('mysql2/promise').Connection} connection
 * @param {string} table
 * @param {string} where condition SQL qui désigne les lignes à relever
 * @param {Array} params paramètres de la condition
 * @returns {Promise<object[]>} les lignes relevées
 */
async function releverLignes(connection, table, where = '1', params = []) {
    const [rows] = await connection.query(`SELECT * FROM \`${table}\` WHERE ${where}`, params);
    return rows;
}

/**
 * Remet les lignes désignées telles que relevées : supprime ce qui répond à
 * la condition, puis réinsère le relevé. Seulement pour une table dont aucune
 * autre ne dépend (la suppression ne doit rien entraîner en cascade).
 */
async function remettreLignes(connection, table, where, params, lignes) {
    await connection.query(`DELETE FROM \`${table}\` WHERE ${where}`, params);
    for (const ligne of lignes) {
        await connection.query(`INSERT INTO \`${table}\` SET ?`, [ligne]);
    }
}

/**
 * Remet chaque ligne relevée à ses valeurs d'origine, par sa clé, sans la
 * supprimer : pour une table dont d'autres dépendent.
 */
async function remettreParCle(connection, table, cle, lignes) {
    for (const ligne of lignes) {
        await connection.query(`UPDATE \`${table}\` SET ? WHERE \`${cle}\` = ?`,
            [ligne, ligne[cle]]);
    }
}

module.exports = { releverLignes, remettreLignes, remettreParCle };
