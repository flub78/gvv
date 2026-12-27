/**
 * Réglages de program.php pour les tests (synchronisation Google Agenda,
 * secrets des tâches planifiées).
 *
 * Les clés sont écrites dans le program.php que GVV lit pour le club testé :
 * celui de application/config en instance, celui du club en hébergement
 * commun, seul lu pour les réglages propres au club (identifiants Google,
 * secrets de déclenchement). La restauration remet exactement les valeurs
 * d'origine des clés touchées ; les autres lignes du fichier ne sont jamais
 * modifiées. Un fichier créé ici est marqué, et supprimé par la dernière
 * restauration, quand il ne contient plus aucun réglage.
 *
 * Plusieurs specs s'en servent en parallèle : chaque lecture-écriture du
 * fichier se fait sous un verrou, pour qu'aucune n'efface les clés d'une autre.
 */
const fs = require('fs');
const { configWriteFile, replaceConfigFile } = require('./gvvPaths');

const PROGRAM_FILE = configWriteFile('program');
const LOCK_FILE = PROGRAM_FILE + '.pw-lock';
const LOCK_STALE_MS = 10000;
// Contenu d'un fichier créé par les tests : supprimé quand il y revient
const EMPTY = '<?php\n// Créé par les tests Playwright\n';

function sleep(ms) {
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, ms);
}

/** Exécute fn sous un verrou de fichier partagé par tous les workers */
function withLock(fn) {
    const limite = Date.now() + 2 * LOCK_STALE_MS;
    for (;;) {
        try {
            fs.closeSync(fs.openSync(LOCK_FILE, 'wx'));
            break;
        } catch (e) {
            if (e.code !== 'EEXIST') throw e;
            try {
                // Verrou laissé par un worker interrompu
                if (Date.now() - fs.statSync(LOCK_FILE).mtimeMs > LOCK_STALE_MS) {
                    fs.rmSync(LOCK_FILE, { force: true });
                    continue;
                }
            } catch (e2) {
                if (e2.code !== 'ENOENT') throw e2;
                continue;
            }
            if (Date.now() > limite) throw new Error(`verrou ${LOCK_FILE} non obtenu`);
            sleep(50);
        }
    }
    try {
        return fn();
    } finally {
        fs.rmSync(LOCK_FILE, { force: true });
    }
}

function keyPattern(key) {
    return new RegExp(`^\\$config\\['${key}'\\]\\s*=.*;[^\\n]*\\n?`, 'm');
}

function literal(value) {
    if (value === true) return 'TRUE';
    if (value === false) return 'FALSE';
    return `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
}

/**
 * Écrit les clés demandées et rend une fonction de restauration.
 * @param {Object} values clé => valeur (booléen ou chaîne)
 */
function applyProgramConfig(values) {
    const previous = {};
    withLock(() => {
        let content = !fs.existsSync(PROGRAM_FILE) ? EMPTY : fs.readFileSync(PROGRAM_FILE, 'utf8');
        for (const [key, value] of Object.entries(values)) {
            const match = content.match(keyPattern(key));
            previous[key] = match ? match[0] : null;
            const line = `$config['${key}'] = ${literal(value)};\n`;
            content = match ? content.replace(keyPattern(key), line) : content.replace(/\?>\s*$/, '') + (content.endsWith('\n') ? '' : '\n') + line;
        }
        replaceConfigFile(PROGRAM_FILE, content);
    });

    return function restore() {
        withLock(() => {
            if (!fs.existsSync(PROGRAM_FILE)) return;
            let current = fs.readFileSync(PROGRAM_FILE, 'utf8');
            for (const [key, line] of Object.entries(previous)) {
                current = line === null ? current.replace(keyPattern(key), '') : current.replace(keyPattern(key), line);
            }
            if (current === EMPTY) {
                fs.rmSync(PROGRAM_FILE, { force: true });
            } else {
                replaceConfigFile(PROGRAM_FILE, current);
            }
        });
    };
}

/**
 * Réglages complets : fonction active, application déclarée, bouchon actif.
 */
function enableAgendaGoogleWithBouchon(overrides = {}) {
    return applyProgramConfig(Object.assign({
        agenda_google_sync: true,
        agenda_google_client_id: 'bouchon-client.apps.googleusercontent.com',
        agenda_google_client_secret: 'bouchon-secret',
        agenda_google_bouchon: true,
    }, overrides));
}

/**
 * Attend que le serveur relise program.php (cache d'opcodes) : le bouchon
 * répond autre chose que 404 quand il est actif.
 */
async function waitForBouchon(request, active = true) {
    for (let i = 0; i < 40; i++) {
        const resp = await request.get('/index.php/agenda_google_bouchon/autoriser');
        if ((resp.status() !== 404) === active) return;
        await new Promise(r => setTimeout(r, 250));
    }
    throw new Error(`Le bouchon Google Agenda ne passe pas à l'état ${active ? 'actif' : 'inactif'}`);
}

module.exports = { applyProgramConfig, enableAgendaGoogleWithBouchon, waitForBouchon };
