// @ts-check
/**
 * Vol récent des utilisateurs de test.
 *
 * Un pilote sans vol récent dans la section de l'appareil doit indiquer un
 * instructeur pour réserver. Les utilisateurs de test n'ont pas de vols : ils
 * sont dispensés de ce contrôle pendant les tests, comme un administrateur
 * peut le faire sur leur fiche. Les tests du contrôle lui-même créent leur
 * propre membre.
 */

const fs = require('fs');
const path = require('path');
const { DB_CONFIG } = require('./gvv-config');
const { TEST_USERS } = require('./testUsersAcceptances');

// Membres dispensés par les tests, à rétablir même après une interruption
const SAVE_FILE = path.join(__dirname, '../..',
    `.recent_flight_exemptions.${DB_CONFIG.database}.tmp`);

/** Rétablit le contrôle des membres dispensés par les tests ; renvoie leur nombre. */
async function restoreRecentFlightCheck(connection) {
    if (!fs.existsSync(SAVE_FILE)) return 0;
    const logins = JSON.parse(fs.readFileSync(SAVE_FILE, 'utf8'));
    if (logins.length > 0) {
        await connection.query(
            'UPDATE membres SET exemption_vol_recent = 0 WHERE mlogin IN (?)', [logins]);
    }
    fs.unlinkSync(SAVE_FILE);
    return logins.length;
}

/** Dispense les utilisateurs de test qui ne le sont pas ; renvoie leur nombre. */
async function exemptTestUsersFromRecentFlight(connection) {
    await restoreRecentFlightCheck(connection);
    const [rows] = await connection.query(
        'SELECT mlogin FROM membres WHERE exemption_vol_recent = 0 AND mlogin IN (?)',
        [TEST_USERS]);
    const logins = rows.map((r) => r.mlogin);
    fs.writeFileSync(SAVE_FILE, JSON.stringify(logins), 'utf8');
    if (logins.length > 0) {
        await connection.query(
            'UPDATE membres SET exemption_vol_recent = 1 WHERE mlogin IN (?)', [logins]);
    }
    return logins.length;
}

module.exports = { exemptTestUsersFromRecentFlight, restoreRecentFlightCheck };
