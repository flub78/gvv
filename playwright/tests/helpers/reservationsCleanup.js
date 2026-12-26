/**
 * Nettoyage des réservations créées par les tests Playwright.
 *
 * Chaque écriture d'une réservation par l'application, y compris sa
 * suppression, laisse aussi des lignes dans la file de l'agenda Google et dans
 * le journal des rappels : elles sont retirées avec la réservation. Le retrait
 * se fait donc en base ; il ne dépend ni d'un compte ni d'une section.
 */

const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./gvv-config');

const TRACES = ['agenda_google_file', 'reservation_reminder_log'];

/**
 * @param {Array<number|string|null>} ids réservations du test, même déjà
 *   supprimées par l'application ; les valeurs vides sont ignorées
 */
async function deleteReservations(ids) {
    const aRetirer = ids.filter(Boolean);
    if (aRetirer.length === 0) return;
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        await db.query('DELETE FROM reservations WHERE id IN (?)', [aRetirer]);
        for (const table of TRACES) {
            await db.query('DELETE FROM ?? WHERE reservation_id IN (?)', [table, aRetirer]);
        }
    } finally {
        await db.end();
    }
}

/**
 * Supprime les réservations reconnues à une valeur propre au test.
 *
 * @param {'notes'|'aircraft_id'} champ
 * @param {string[]} valeurs
 */
async function deleteReservationsBy(champ, valeurs) {
    const db = await mysql.createConnection(DB_CONFIG);
    let ids;
    try {
        const [rows] = await db.query('SELECT id FROM reservations WHERE ?? IN (?)', [champ, valeurs]);
        ids = rows.map((r) => r.id);
    } finally {
        await db.end();
    }
    await deleteReservations(ids);
}

module.exports = { deleteReservations, deleteReservationsBy };
