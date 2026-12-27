// @ts-check
/**
 * Adresse d'expédition remplacée par une adresse de test pendant les tests.
 *
 * L'adresse d'origine est gardée dans un fichier (un par base) jusqu'à son
 * rétablissement. Après un passage interrompu, le passage suivant reprend ce
 * fichier : il ne prend jamais l'adresse de test pour celle du club.
 */
const fs = require('fs');
const path = require('path');
const { DB_CONFIG } = require('./gvv-config');

const TEST_EMAIL = 'gvv-test@yopmail.com';
const CONFIG_KEY = 'vd.email.sender_email';
const SAVE_FILE = path.join(__dirname, '../..',
    `.original_sender_email.${DB_CONFIG.database}.tmp`);

async function setValue(connection, value) {
    await connection.execute(
        'UPDATE configuration SET valeur = ? WHERE cle = ?', [value, CONFIG_KEY]);
}

/** Met l'adresse de test en place ; renvoie un message pour la console. */
async function useTestSenderEmail(connection) {
    const [rows] = await connection.execute(
        'SELECT valeur FROM configuration WHERE cle = ?', [CONFIG_KEY]);
    const current = rows.length > 0 ? rows[0].valeur : '';

    if (current === TEST_EMAIL) {
        return fs.existsSync(SAVE_FILE)
            ? 'sender_email: original kept from an interrupted run'
            : `WARNING sender_email is already ${TEST_EMAIL} and its original `
                + 'value is unknown: set it again in the configuration of GVV';
    }
    fs.writeFileSync(SAVE_FILE, current, 'utf8');
    await setValue(connection, TEST_EMAIL);
    return `sender_email set to ${TEST_EMAIL} (was: ${current})`;
}

/** Rétablit l'adresse d'origine ; renvoie un message pour la console. */
async function restoreSenderEmail(connection) {
    if (!fs.existsSync(SAVE_FILE)) {
        return 'sender_email: no saved value, skipping restore';
    }
    const original = fs.readFileSync(SAVE_FILE, 'utf8');
    await setValue(connection, original);
    // Après l'écriture : en cas d'échec, la valeur n'est pas perdue
    fs.unlinkSync(SAVE_FILE);
    return `sender_email restored to: ${original}`;
}

module.exports = { useTestSenderEmail, restoreSenderEmail };
