// @ts-check
/**
 * Global teardown: restore the original sender email after all tests, and
 * remove the temporary acceptances granted to the test users by
 * global-setup.js, and restore their recent flight check.
 */
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./tests/helpers/gvv-config');
const { releaseTestUsersAcceptances } = require('./tests/helpers/testUsersAcceptances');
const { restoreRecentFlightCheck } = require('./tests/helpers/testUsersRecentFlight');
const { removeTestStatements } = require('./tests/helpers/bankStatementsCleanup');
const { restoreSenderEmail } = require('./tests/helpers/senderEmail');
const { holdsRunLock, releaseRunLock } = require('./tests/helpers/runLock');

module.exports = async function globalTeardown() {
    // Lancement refusé : les réglages en place sont ceux d'un autre
    if (!holdsRunLock()) return;

    const startedAt = Number(process.env.GVV_PLAYWRIGHT_STARTED_AT);
    if (startedAt) {
        const removed = removeTestStatements(startedAt);
        if (removed > 0) {
            console.log(`[global-teardown] ${removed} test bank statement(s) removed from the restore work directory`);
        }
    }

    const cleanup = await mysql.createConnection(DB_CONFIG);
    const released = await releaseTestUsersAcceptances(cleanup);
    await restoreRecentFlightCheck(cleanup);
    const message = await restoreSenderEmail(cleanup);
    await cleanup.end();
    console.log(`[global-teardown] ${message}`);
    if (released > 0) {
        console.log(`[global-teardown] ${released} temporary acceptance(s) of the test users removed`);
    }

    releaseRunLock();
};
