// @ts-check
/**
 * Les tests font envoyer des e-mails à GVV. La redirection test_email ne
 * suffit pas : chaque message part et consomme le crédit du prestataire.
 */
const { execFileSync } = require('child_process');
const { configReadFiles } = require('./gvvPaths');

// PHP évalue les fichiers comme GVV : la dernière valeur lue l'emporte
const LIRE = 'define("BASEPATH", ""); $config = array();'
  + ' foreach (array_slice($argv, 1) as $f) include $f;'
  + ' echo empty($config["email_bloque"]) ? "non" : "oui";';

/** Lève une erreur si le club testé peut envoyer de vrais e-mails */
function exigerEmailsBloques(fichiers = configReadFiles('program')) {
  const etat = execFileSync('php', ['-r', LIRE, '--', ...fichiers])
    .toString().trim();
  if (etat !== 'oui') {
    throw new Error('[global-setup] Les tests enverraient de vrais e-mails.'
      + ' Activer « Ne pas envoyer les e-mails (essais) » dans'
      + " Configuration, onglet Messagerie, ou ajouter"
      + " $config['email_bloque'] = TRUE; dans application/config/program.php.");
  }
}

module.exports = { exigerEmailsBloques };
