// @ts-check
/**
 * Documents obligatoires déjà présents dans la base partagée de gvv.net.
 *
 * La base de gvv.net est une copie de production : elle contient des
 * documents à accepter « obligatoires bloquants », destinés à tous les
 * membres. Un membre qui ne les a pas acceptés est renvoyé vers la page
 * d'acceptation à chaque requête, et les tests qui visent une autre page
 * échouent selon l'état de la base.
 *
 * Avant les tests, les utilisateurs de test acceptent ces documents
 * préexistants ; après les tests, ces acceptations sont supprimées. Elles
 * portent un marqueur, ce qui permet de les retrouver même après une
 * exécution interrompue. Les documents que les tests créent eux-mêmes ne
 * sont pas concernés : ils restent à accepter.
 */

const MARQUEUR = '[playwright] acceptation temporaire des utilisateurs de test';

const TEST_USERS = [
    'testuser', 'testadmin', 'testplanchiste', 'testca', 'testbureau', 'testtresorier',
    'asterix', 'obelix', 'abraracourcix', 'goudurix', 'panoramix', 'assurancetourix',
    'agecanonix', 'idefix',
];

/** Supprime les acceptations temporaires ; renvoie leur nombre. */
async function releaseTestUsersAcceptances(connection) {
    const [result] = await connection.query(
        'DELETE FROM acceptance_records WHERE formula_text = ?',
        [MARQUEUR]
    );
    return result.affectedRows;
}

/**
 * Fait accepter par les utilisateurs de test les documents obligatoires
 * bloquants actifs qu'ils n'ont ni acceptés ni refusés ; renvoie le nombre
 * d'acceptations créées.
 */
async function acceptForTestUsers(connection) {
    await releaseTestUsersAcceptances(connection);
    const [result] = await connection.query(
        `INSERT INTO acceptance_records (item_id, user_login, status, formula_text, acted_at, created_at)
         SELECT i.id, m.mlogin, 'accepted', ?, NOW(), NOW()
           FROM acceptance_items i
           JOIN membres m ON m.mlogin IN (?)
          WHERE i.active = 1
            AND i.mandatory_level = 'mandatory_hard'
            AND NOT EXISTS (
                SELECT 1 FROM acceptance_records r
                 WHERE r.item_id = i.id AND r.user_login = m.mlogin
                   AND r.status IN ('accepted', 'refused'))`,
        [MARQUEUR, TEST_USERS]
    );
    return result.affectedRows;
}

module.exports = { TEST_USERS, acceptForTestUsers, releaseTestUsersAcceptances };
