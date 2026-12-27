// @ts-check
/**
 * Un seul lancement de Playwright à la fois par base : la préparation et le
 * nettoyage changent des réglages communs, qu'un second lancement prendrait
 * pour ceux du club. Le verrou d'un lancement interrompu est repris.
 */
const fs = require('fs');
const path = require('path');
const { DB_CONFIG } = require('./gvv-config');

const LOCK_FILE = path.join(__dirname, '../..',
    `.playwright_run.${DB_CONFIG.database}.lock`);

/** Numéro du processus qui tient le verrou, ou null */
function lockOwner() {
    try {
        return Number(fs.readFileSync(LOCK_FILE, 'utf8')) || null;
    } catch (e) {
        if (e.code === 'ENOENT') return null;
        throw e;
    }
}

function isRunning(pid) {
    try {
        process.kill(pid, 0);
        return true;
    } catch (e) {
        return e.code === 'EPERM';
    }
}

function acquireRunLock() {
    const owner = lockOwner();
    if (owner && owner !== process.pid && isRunning(owner)) {
        throw new Error(
            `[global-setup] Playwright est déjà lancé sur la base ${DB_CONFIG.database} `
            + `(processus ${owner}). Attendre sa fin, ou lancer tous les tests `
            + 'dans une seule commande.');
    }
    fs.rmSync(LOCK_FILE, { force: true });
    // Échoue si un autre lancement vient de prendre le verrou
    fs.writeFileSync(LOCK_FILE, String(process.pid), { flag: 'wx' });
}

/** Vrai si ce lancement tient le verrou, donc a fait la préparation */
function holdsRunLock() {
    return lockOwner() === process.pid;
}

function releaseRunLock() {
    if (holdsRunLock()) fs.unlinkSync(LOCK_FILE);
}

module.exports = { acquireRunLock, holdsRunLock, releaseRunLock };
