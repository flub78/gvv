// @ts-check
/**
 * Contrôle fait avant chaque passage des tests (global-setup.js) : sans le
 * blocage, ils consommeraient le crédit du prestataire d'envoi.
 *
 * @feature Configuration
 */
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { exigerEmailsBloques } = require('./helpers/emailsBloques');

/**
 * Scénario: Les essais ne démarrent pas s'ils peuvent envoyer des e-mails
 *   Étant donné un serveur d'essais
 *   Quand le blocage des e-mails est absent ou désactivé pour le club testé
 *   Alors les essais refusent de démarrer et indiquent le réglage à activer
 *   Quand le blocage est actif
 *   Alors les essais démarrent
 */
test('tests refuse to start when e-mails can leave', () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'zbloque-'));
  const fichier = (nom, contenu) => {
    const f = path.join(dir, nom);
    fs.writeFileSync(f, `<?php\n${contenu}\n`);
    return f;
  };
  try {
    const actif = fichier('actif.php', "$config['email_bloque'] = true;");
    const inactif = fichier('inactif.php', "$config['email_bloque'] = false;");
    const absent = fichier('absent.php', "$config['test_email'] = 'a@example.org';");

    expect(() => exigerEmailsBloques([actif])).not.toThrow();
    expect(() => exigerEmailsBloques([actif, absent])).not.toThrow();
    expect(() => exigerEmailsBloques([inactif, actif])).not.toThrow();
    expect(() => exigerEmailsBloques([absent])).toThrow(/Ne pas envoyer/);
    // Le réglage du club l'emporte sur le réglage commun
    expect(() => exigerEmailsBloques([actif, inactif])).toThrow(/Ne pas envoyer/);
  } finally {
    fs.rmSync(dir, { recursive: true });
  }
});
