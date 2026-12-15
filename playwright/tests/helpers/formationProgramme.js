/**
 * Programme de formation créé par un test, pour ne pas dépendre des
 * programmes du club : un programme actif, une leçon et deux sujets.
 *
 *   const programme = await creerProgrammeFormation();
 *   ... programme.id, programme.titre ...
 *   await programme.retirer();   // dans afterAll, même en cas d'échec
 *
 * retirer() supprime aussi ce qui a été rattaché au programme pendant le
 * test : séances (et leurs évaluations et participants) et inscriptions.
 */
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./gvv-config');

/**
 * @param {object} [options]
 * @param {number|null} [options.section] section du programme (null : toutes)
 * @param {string} [options.typeAeronef] 'planeur' (par défaut) ou 'avion'
 * @returns {Promise<{id: number, titre: string, code: string,
 *   leconId: number, sujetIds: number[], retirer: function(): Promise<void>}>}
 */
async function creerProgrammeFormation(options = {}) {
    const marque = `${Date.now()}${String(process.pid).slice(-2)}`;
    const code = `PW${marque.slice(-8)}`;
    const titre = `PW Programme ${marque}`;
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        const [programme] = await db.query(
            `INSERT INTO formation_programmes (code, titre, description,
                 contenu_markdown, section_id, type_aeronef, statut,
                 date_creation, created_by, created_at)
             VALUES (?, ?, 'Programme créé par un test Playwright', ?, ?, ?,
                     'actif', NOW(), 'playwright', NOW())`,
            [code, titre,
                `# ${titre}\n\n## Leçon 1 : Bases\n\n### 1.1 Sujet A\n\n### 1.2 Sujet B\n`,
                options.section ?? null, options.typeAeronef || 'planeur']);
        const id = programme.insertId;
        const [lecon] = await db.query(
            `INSERT INTO formation_lecons (programme_id, numero, titre, ordre,
                 created_by, created_at)
             VALUES (?, 1, 'Bases', 1, 'playwright', NOW())`, [id]);
        const sujetIds = [];
        for (const [i, nom] of [['1.1', 'Sujet A'], ['1.2', 'Sujet B']].entries()) {
            const [sujet] = await db.query(
                `INSERT INTO formation_sujets (lecon_id, numero, titre, ordre,
                     created_by, created_at)
                 VALUES (?, ?, ?, ?, 'playwright', NOW())`,
                [lecon.insertId, nom[0], nom[1], i + 1]);
            sujetIds.push(sujet.insertId);
        }
        return {
            id, titre, code, leconId: lecon.insertId, sujetIds,
            retirer: () => retirerProgrammeFormation(id),
        };
    } finally {
        await db.end();
    }
}

async function retirerProgrammeFormation(id) {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        // Séances et inscriptions bloquent la suppression du programme ;
        // leurs évaluations, participants et autorisations suivent en cascade
        await db.query('DELETE FROM formation_seances WHERE programme_id = ?', [id]);
        await db.query(
            `DELETE s FROM formation_seances s
             JOIN formation_inscriptions i ON i.id = s.inscription_id
             WHERE i.programme_id = ?`, [id]);
        await db.query('DELETE FROM formation_inscriptions WHERE programme_id = ?', [id]);
        await db.query('DELETE FROM formation_programmes WHERE id = ?', [id]);
    } finally {
        await db.end();
    }
}

module.exports = { creerProgrammeFormation };
