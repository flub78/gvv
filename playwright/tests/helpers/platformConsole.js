/**
 * Console de la plateforme multi-clubs, pour les tests qui s'y connectent :
 * adresse, commandes du serveur, mot de passe d'opérateur provisoire.
 *
 * operateurProvisoire() définit un mot de passe tiré au hasard par la
 * commande du serveur, après avoir mémorisé les réglages de la plateforme et
 * les compteurs d'échecs de connexion ; la fonction renvoyée les rétablit.
 */
const { execFileSync, spawnSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { expect } = require('@playwright/test');
const { GVV_ROOT, isHostedClub, platformSettings } = require('./gvvPaths');

const PHP = path.join(GVV_ROOT, 'bin/php8');
const reglages = isHostedClub() ? platformSettings() : null;
/** Adresse de la console, sans barre finale ; '' sans console configurée */
const CONSOLE = reglages ? reglages.adresse_console.replace(/\/$/, '') : '';

/** Lance une commande de la plateforme (sans GVV_TENANT) ; code de retour et sorties */
function commandePlateforme(args, entree = '') {
  const env = { ...process.env };
  delete env.GVV_TENANT;
  const r = spawnSync(PHP, ['index.php', 'plateforme', ...args], { cwd: GVV_ROOT, encoding: 'utf8', input: entree, env });
  return { code: r.status, sortie: r.stdout + r.stderr };
}

/** Fichiers de la plateforme que le mot de passe provisoire modifie */
function fichiersPlateforme() {
  const pointeur = JSON.parse(execFileSync(PHP, ['-r',
    'echo json_encode(include $argv[1]);', path.join(GVV_ROOT, 'application/config/paths.php')]).toString());
  const dir = path.join(pointeur.data_root, 'plateforme');
  return { reglages: path.join(dir, 'plateforme.php'), securite: path.join(dir, 'securite') };
}

/**
 * Définit un mot de passe d'opérateur provisoire.
 *
 * @returns {Promise<{motDePasse: string, retablir: () => void}>}
 */
async function operateurProvisoire(request) {
  const f = fichiersPlateforme();
  const reglagesAvant = fs.readFileSync(f.reglages);
  const lister = () => (fs.existsSync(f.securite) ? fs.readdirSync(f.securite) : []);
  const compteursAvant = new Map(lister().map((n) => [n, fs.readFileSync(path.join(f.securite, n))]));
  const retablir = () => {
    fs.writeFileSync(f.reglages, reglagesAvant);
    for (const n of lister()) {
      if (!compteursAvant.has(n)) fs.unlinkSync(path.join(f.securite, n));
    }
    for (const [n, contenu] of compteursAvant) fs.writeFileSync(path.join(f.securite, n), contenu);
  };
  const motDePasse = 'Console-' + crypto.randomBytes(12).toString('hex');
  const r = commandePlateforme(['mot_de_passe'], motDePasse + '\n');
  expect(r.code, r.sortie).toBe(0);
  // Le cache PHP du serveur web peut garder un instant l'ancien mot de passe :
  // attendre qu'il accepte le nouveau. Une connexion réussie efface les
  // échecs comptés entre-temps.
  await expect.poll(() => connexionAcceptee(request, motDePasse),
    { timeout: 10000, intervals: [1000] }).toBe(true);
  return { motDePasse, retablir };
}

/** Vrai si la console accepte ce mot de passe (session ouverte dans le contexte de requêtes) */
async function connexionAcceptee(request, motDePasse) {
  const formulaire = await (await request.get(CONSOLE + '/index.php/plateforme/connexion')).text();
  const champ = (nom) => (formulaire.match(new RegExp(`name="${nom}" value="([^"]*)"`)) || [])[1] || '';
  const r = await request.post(CONSOLE + '/index.php/plateforme/connexion', {
    form: { gvv_csrf_token: champ('gvv_csrf_token'), jeton: champ('jeton'), mot_de_passe: motDePasse },
  });
  return (await r.text()).includes('id="accueil_console"');
}

/**
 * Rétablit un fichier de la plateforme par remplacement, comme le registre :
 * une déclaration réécrite par le serveur web lui appartient, en 0640, et ne
 * peut pas être ouverte en écriture par le lanceur des tests ; le répertoire,
 * lui, est accessible en écriture au groupe.
 */
function remplacerFichier(fichier, contenu) {
  const provisoire = fichier + '.test-' + process.pid;
  fs.writeFileSync(provisoire, contenu, { mode: 0o640 });
  fs.renameSync(provisoire, fichier);
}

async function seConnecter(page, motDePasse) {
  await page.goto(CONSOLE + '/index.php/plateforme/connexion');
  await page.fill('#mot_de_passe', motDePasse);
  await page.click('#form_connexion button[type=submit]');
}

module.exports = { CONSOLE, reglages, commandePlateforme, operateurProvisoire, remplacerFichier, seConnecter };
