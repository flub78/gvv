/**
 * Club de test de l'hébergement commun, pour les tests qui ajoutent un club
 * pour de bon : base vide et adresse de test décrites par
 * application/config/club_test.php (modèle club_test.example.php, non suivi).
 *
 * CLUB_DE_TEST vaut { raison } quand le poste n'a ni hébergement commun avec
 * une console, ni base de test : les tests qui l'utilisent sont alors ignorés.
 */
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { expect } = require('@playwright/test');
const { GVV_ROOT, isHostedClub, includePhp } = require('./gvvPaths');
const { reglages } = require('./platformConsole');

const PHP = path.join(GVV_ROOT, 'bin/php8');

/** Configuration du club de test, ou une raison de ne pas tester */
function lireClubDeTest() {
  if (!isHostedClub() || !reglages) {
    return { raison: "pas d'hébergement commun avec une console configurée" };
  }
  const fichier = path.join(GVV_ROOT, 'application/config/club_test.php');
  if (!fs.existsSync(fichier)) {
    return { raison: 'pas de base de test : créer application/config/club_test.php' };
  }
  const c = includePhp(fichier);
  const paths = includePhp(path.join(GVV_ROOT, 'application/config/paths.php'));
  return { ...c, dataRoot: paths.data_root };
}

const CLUB_DE_TEST = lireClubDeTest();

/** Lance une commande PHP sans GVV_TENANT, avec une entrée standard */
function php(args, entree = '') {
  const env = { ...process.env };
  delete env.GVV_TENANT;
  const r = spawnSync(PHP, args, { cwd: GVV_ROOT, encoding: 'utf8', input: entree, env });
  return { code: r.status, sortie: r.stdout + r.stderr };
}

/**
 * Ajoute le club par la ligne de commande de la plateforme, sur la base de
 * test et à l'adresse de test, avec son premier administrateur.
 */
function ajouterClubDeTest(club, { sigle, nom, identifiant, motDePasse }) {
  const T = CLUB_DE_TEST;
  const saisie = [T.adresse, '', sigle, nom, T.base.hostname, T.base.database,
    T.base.username, T.base.password, identifiant, identifiant + '@example.org',
    motDePasse].join('\n') + '\n';
  return php(['index.php', 'plateforme', 'club', club, 'ajouter'], saisie);
}

/**
 * Attend que le site serve le club ajouté : le serveur web garde un instant en
 * mémoire l'index des adresses précédent quand l'ajout vient d'une commande.
 */
async function attendreClubDeTest() {
  const connexion = CLUB_DE_TEST.adresse.replace(/\/$/, '') + '/index.php/auth/login';
  await expect.poll(async () => (await fetch(connexion, { redirect: 'manual' })).status,
    { message: `club servi à ${connexion}`, timeout: 10000, intervals: [500] }).toBe(200);
}

/**
 * Retire le club de test, quel que soit l'état où le test l'a laissé :
 * répertoire, index des adresses, base de test vidée.
 */
function retirerClubDeTest(club) {
  const repertoire = path.join(CLUB_DE_TEST.dataRoot, 'clubs', club);
  fs.rmSync(repertoire, { recursive: true, force: true });
  php([path.join(GVV_ROOT, 'bin/gvv_index_adresses.php')]);
  const vider = php(['-r', `
    define('BASEPATH', true);
    require 'application/libraries/Schema_initial.php';
    $b = (include 'application/config/club_test.php')['base'];
    $c = new mysqli($b['hostname'], $b['username'], $b['password'], $b['database']);
    Schema_initial::vider($c);`]);
  expect(vider.code, vider.sortie).toBe(0);
}

module.exports = { CLUB_DE_TEST, php, ajouterClubDeTest, attendreClubDeTest, retirerClubDeTest };
