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

/**
 * Chemin absolu d'une référence de fichier enregistrée en base, comme
 * l'application la lit (Gvv_storage::canonique) : forme canonique relative au
 * type, ou formes historiques (./uploads/…, uploads/…, chemin absolu).
 * À utiliser pour supprimer les fichiers créés par un test : un chemin
 * recalculé depuis le code manque les fichiers rangés sous la racine de données.
 * @param {string} type uploads, backups, storage, public ou logs
 * @param {string} ref valeur lue en base
 */
function refPath(type, ref) {
  ref = String(ref);
  const historique = HISTORIQUE[type] + '/';
  let relatif;
  if (ref.startsWith('/')) {
    const racines = [clubPath(type), path.join(GVV_ROOT, HISTORIQUE[type])];
    const racine = racines.find((r) => ref.startsWith(r + '/'));
    if (racine) {
      relatif = ref.slice(racine.length + 1);
    } else {
      const pos = ref.lastIndexOf('/' + historique);
      if (pos < 0) throw new Error(`refPath: chemin absolu hors du type ${type} : ${ref}`);
      relatif = ref.slice(pos + historique.length + 1);
    }
  } else if (ref.startsWith('./' + historique)) {
    relatif = ref.slice(historique.length + 2);
  } else if (ref.startsWith(historique)) {
    relatif = ref.slice(historique.length);
  } else {
    relatif = ref;
  }
  if (relatif.split('/').includes('..')) throw new Error(`refPath: référence invalide : ${ref}`);
  return clubPath(type, relatif);
}

/** Répertoire de travail des restaurations et des imports */
function restoreWorkdir() {
  return readPointer() ? clubPath('tmp', 'restore') : clubPath('uploads', 'restore');
}

/** Vrai si les fichiers du club sont hors de la racine web */
function isDataRootMode() {
  return readPointer() !== null;
}

module.exports = { GVV_ROOT, clubPath, refPath, restoreWorkdir, isDataRootMode };
