/**
 * Emplacements des fichiers du club, pour les tests qui lisent ou préparent
 * des fichiers sur le disque.
 *
 * Même règle que l'application (Gvv_storage) : sans application/config/paths.php,
 * les fichiers sont à leur emplacement historique dans le code ; avec lui, dans
 * <data_root>/clubs/<club>/<type>/.
 */
const path = require('path');
const fs = require('fs');
const { execFileSync } = require('child_process');

const GVV_ROOT = path.resolve(__dirname, '../../..');

/** Emplacements historiques, relatifs à la racine du code */
const HISTORIQUE = {
  uploads: 'uploads',
  backups: 'backups',
  storage: 'application/storage',
  public: 'assets/images',
  logs: 'application/logs',
};

let pointer;

/** Contenu de paths.php, ou null en mode historique (lu une fois) */
function readPointer() {
  if (pointer === undefined) {
    const file = path.join(GVV_ROOT, 'application/config/paths.php');
    pointer = fs.existsSync(file)
      ? JSON.parse(execFileSync('php', ['-r', 'echo json_encode(include $argv[1]);', file]).toString())
      : null;
  }
  return pointer;
}

/**
 * Chemin absolu d'un fichier ou d'un répertoire d'un type.
 * @param {string} type uploads, backups, storage, public, logs ou tmp
 * @param {...string} parts chemin relatif à la racine du type
 */
function clubPath(type, ...parts) {
  const p = readPointer();
  let root;
  if (p) {
    root = path.join(p.data_root, 'clubs', p.club, type);
  } else if (type === 'tmp') {
    throw new Error('clubPath: le type tmp n\'a pas d\'emplacement historique dans le code');
  } else {
    root = path.join(GVV_ROOT, HISTORIQUE[type]);
  }
  return path.join(root, ...parts);
}

/** Répertoire de travail des restaurations et des imports */
function restoreWorkdir() {
  return readPointer() ? clubPath('tmp', 'restore') : clubPath('uploads', 'restore');
}

/** Vrai si les fichiers du club sont hors de la racine web */
function isDataRootMode() {
  return readPointer() !== null;
}

module.exports = { GVV_ROOT, clubPath, restoreWorkdir, isDataRootMode };
