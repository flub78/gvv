// @ts-check
/**
 * Global teardown: restore the original sender email after all tests, and
 * remove the temporary acceptances granted to the test users by
 * global-setup.js, and restore their recent flight check.
 */
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const { DB_CONFIG } = require('./tests/helpers/gvv-config');
const { releaseTestUsersAcceptances } = require('./tests/helpers/testUsersAcceptances');
const { restoreRecentFlightCheck } = require('./tests/helpers/testUsersRecentFlight');
const { removeTestStatements } = require('./tests/helpers/bankStatementsCleanup');

const CONFIG_KEY = 'vd.email.sender_email';
// Un fichier par base : deux passages sur deux clubs ne se mélangent pas
const SAVE_FILE = path.join(__dirname,
    `.original_sender_email.${DB_CONFIG.database}.tmp`);

module.exports = async function globalTeardown() {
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
    await cleanup.end();
    if (released > 0) {
        console.log(`[global-teardown] ${released} temporary acceptance(s) of the test users removed`);
    }

    if (!fs.existsSync(SAVE_FILE)) {
        console.warn('[global-teardown] save file not found, skipping restore');
        return;
    }

    const original = fs.readFileSync(SAVE_FILE, 'utf8');
    fs.unlinkSync(SAVE_FILE);

    const connection = await mysql.createConnection(DB_CONFIG);

    await connection.execute(
        'UPDATE configuration SET valeur = ? WHERE cle = ?',
        [original, CONFIG_KEY]
    );

    await connection.end();
    console.log(`[global-teardown] sender_email restored to: ${original}`);
};
