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
      pointer.hosted = true;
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

/**
 * Hébergement commun : index des adresses (adresse → club) de la plateforme,
 * ou null hors hébergement commun.
 */
function platformIndex() {
  const p = readPointer();
  return p && p.hosted ? includePhp(path.join(p.data_root, 'plateforme/adresses.php')) : null;
}

/**
 * Hébergement commun : chemin absolu dans le répertoire d'un club nommé, pour
 * les tests qui comparent deux clubs (déclaration, config, fichiers par type).
 * @param {string} club identifiant du club
 * @param {...string} parts chemin relatif au répertoire du club
 */
function hostedClubPath(club, ...parts) {
  const p = readPointer();
  if (!p || !p.hosted) {
    throw new Error('hostedClubPath: pas d\'hébergement commun');
  }
  return path.join(p.data_root, 'clubs', club, ...parts);
}

/**
 * Hébergement commun : réglages de la plateforme (plateforme/plateforme.php),
 * ou null hors hébergement commun ou sans console configurée.
 */
function platformSettings() {
  const p = readPointer();
  if (!p || !p.hosted) return null;
  const file = path.join(p.data_root, 'plateforme/plateforme.php');
  return fs.existsSync(file) ? includePhp(file) : null;
}

/** Identifiant du club testé en hébergement commun, ou null en instance */
function testedClub() {
  const p = readPointer();
  return p && p.hosted ? p.club : null;
}

/**
 * Déclaration du club testé en hébergement commun (adresse, accès à sa
 * base), ou null en instance.
 */
function testedClubDeclaration() {
  const p = readPointer();
  if (!p || !p.hosted) {
    return null;
  }
  return includePhp(path.join(p.data_root, 'clubs', p.club, 'club_plateforme.php'));
}

/**
 * Adresse du site testé, sans / final : BASE_URL ; sinon, en hébergement
 * commun avec GVV_TENANT, l'adresse principale de ce club ; sinon gvv.net.
 */
function siteUrl() {
  if (process.env.BASE_URL) {
    return process.env.BASE_URL.replace(/\/$/, '');
  }
  if (process.env.GVV_TENANT) {
    const d = testedClubDeclaration();
    if (d) {
      return d.adresse_principale.replace(/\/$/, '');
    }
  }
  return 'http://gvv.net';
}

/** Vrai si le club testé est servi par un hébergement commun (paths.php sans club) */
function isHostedClub() {
  const p = readPointer();
  return !!(p && p.hosted);
}

/**
 * Fichier de configuration que GVV écrit (page Configuration…) : celui de
 * application/config, ou celui du club en hébergement commun.
 * @param {string} name nom sans .php (club, email, program…)
 */
function configWriteFile(name) {
  const p = readPointer();
  return p && p.hosted
    ? path.join(p.data_root, 'clubs', p.club, 'config', name + '.php')
    : path.join(GVV_ROOT, 'application/config', name + '.php');
}

/**
 * Fichiers de configuration que GVV lit, dans l'ordre : le fichier commun,
 * puis celui du club en hébergement commun, dont les valeurs l'emportent.
 * Seuls les fichiers existants sont rendus.
 * @param {string} name nom sans .php
 */
function configReadFiles(name) {
  const files = [path.join(GVV_ROOT, 'application/config', name + '.php'), configWriteFile(name)];
  return [...new Set(files)].filter((f) => fs.existsSync(f));
}

/**
 * Remplace un fichier de configuration d'un seul coup, avec les mêmes droits :
 * les pages servies pendant ce temps ne lisent jamais un fichier incomplet.
 * Le remplaçant garde le groupe du répertoire, que partage le serveur web.
 */
function replaceConfigFile(file, content) {
  const mode = fs.existsSync(file) ? fs.statSync(file).mode & 0o777 : 0o664;
  const provisoire = file + '.test-' + process.pid;
  fs.writeFileSync(provisoire, content);
  fs.chmodSync(provisoire, mode);
  fs.renameSync(provisoire, file);
}

/**
 * Mémorise un fichier de configuration écrit par GVV ; la fonction renvoyée
 * le remet à l'identique, ou le supprime s'il n'existait pas.
 * @param {string} name nom sans .php
 */
function snapshotConfigFile(name) {
  const file = configWriteFile(name);
  const before = fs.existsSync(file) ? fs.readFileSync(file) : null;
  return () => {
    if (before === null) {
      fs.rmSync(file, { force: true });
    } else {
      replaceConfigFile(file, before);
    }
  };
}

module.exports = {
  GVV_ROOT, clubPath, refPath, restoreWorkdir, isDataRootMode,
  configWriteFile, configReadFiles, snapshotConfigFile, replaceConfigFile, isHostedClub, platformIndex, platformSettings, hostedClubPath, includePhp,
  testedClub, testedClubDeclaration, siteUrl,
};
