/**
 * Emplacements des fichiers du club, pour les tests qui lisent ou préparent
 * des fichiers sur le disque.
 *
 * Même règle que l'application (Gvv_storage) : sans application/config/paths.php,
 * les fichiers sont à leur emplacement historique dans le code ; avec lui, dans
 * <data_root>/clubs/<club>/<type>/. En hébergement commun (paths.php sans club),
 * le club est GVV_TENANT, sinon celui de l'adresse testée (BASE_URL) dans
 * l'index des adresses de la plateforme.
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

/** Tableau renvoyé par un fichier PHP de configuration */
function includePhp(file) {
  return JSON.parse(execFileSync('php', ['-r', 'echo json_encode(include $argv[1]);', file]).toString());
}

/** Club de l'adresse testée, en hébergement commun */
function hostedClub(dataRoot) {
  if (process.env.GVV_TENANT) {
    return process.env.GVV_TENANT;
  }
  const url = new URL(process.env.BASE_URL || 'http://gvv.net');
  const host = url.host.toLowerCase().replace(/:(80|443)$/, '');
  const index = includePhp(path.join(dataRoot, 'plateforme/adresses.php'));
  if (!index[host]) {
    throw new Error(`gvvPaths: aucun club pour ${host} dans l'index des adresses ; définir GVV_TENANT`);
  }
  return index[host];
}

/** Contenu de paths.php, club compris, ou null en mode historique (lu une fois) */
function readPointer() {
  if (pointer === undefined) {
    const file = path.join(GVV_ROOT, 'application/config/paths.php');
    pointer = fs.existsSync(file) ? includePhp(file) : null;
    if (pointer && !pointer.club) {
      pointer.club = hostedClub(pointer.data_root);
    }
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
