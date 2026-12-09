/**
 * Relevés bancaires déposés par les tests de rapprochement.
 *
 * GVV garde le dernier relevé importé dans le répertoire de travail des
 * restaurations tant que dure le rapprochement : chaque page le relit. Les
 * tests ne peuvent donc pas le supprimer eux-mêmes (plusieurs fichiers de
 * tests en parallèle utilisent le même) ; le nettoyage global supprime, après
 * tous les tests, les relevés de playwright/test-data déposés pendant la
 * session. Un fichier plus ancien n'est pas touché.
 */
const path = require('path');
const fs = require('fs');

const { restoreWorkdir } = require('./gvvPaths');

const TEST_DATA = path.resolve(__dirname, '../../test-data');

/**
 * @param {number} since début de la session de tests (ms)
 * @returns {number} nombre de relevés supprimés
 */
function removeTestStatements(since) {
  const restore = restoreWorkdir();
  let removed = 0;
  for (const name of fs.readdirSync(TEST_DATA)) {
    const file = path.join(restore, name);
    try {
      if (fs.statSync(file).mtimeMs >= since) {
        fs.unlinkSync(file);
        removed++;
      }
    } catch (e) {
      if (e.code !== 'ENOENT') throw e;
    }
  }
  return removed;
}

module.exports = { removeTestStatements };
