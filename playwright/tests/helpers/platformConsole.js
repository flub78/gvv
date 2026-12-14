/**
 * Console de la plateforme multi-clubs, pour les tests qui s'y connectent :
 * adresse, commandes du serveur, mot de passe d'opérateur provisoire.
 *
 * operateurProvisoire() définit un mot de passe tiré au hasard par la
 * commande du serveur, après avoir mémorisé les réglages de la plateforme et
 * les compteurs d'échecs de connexion ; la fonction renvoyée les rétablit.
 *
 * Tant qu'un mot de passe provisoire est en place, une trace le signale dans
 * le répertoire de la plateforme. Si un test n'a pas pu rétablir les réglages,
 * la trace reste, et les tests suivants refusent de démarrer : sinon ils
 * prendraient le mot de passe provisoire pour celui de l'opérateur, et le
 * rétabliraient à sa place.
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
  return {
    reglages: path.join(dir, 'plateforme.php'),
    securite: path.join(dir, 'securite'),
    trace: path.join(dir, 'mot_de_passe_provisoire.test'),
  };
}

/**
 * Définit un mot de passe d'opérateur provisoire.
 *
 * @returns {Promise<{motDePasse: string, retablir: () => void}>}
 */
async function operateurProvisoire(request) {
  const f = fichiersPlateforme();
  if (fs.existsSync(f.trace)) {
    throw new Error(`Le mot de passe de la console est un mot de passe provisoire laissé par un test `
      + `(${fs.readFileSync(f.trace, 'utf8').trim()}) qui n'a pas pu rétablir les réglages. `
      + `Redéfinissez-le avec « bin/gvvctl mot-de-passe », puis supprimez ${f.trace}.`);
  }
  const reglagesAvant = fs.readFileSync(f.reglages);
  const lister = () => (fs.existsSync(f.securite) ? fs.readdirSync(f.securite) : []);
  const compteursAvant = new Map(lister().map((n) => [n, fs.readFileSync(path.join(f.securite, n))]));
  let retabli = false;
  /** Rétablit tout ce qui peut l'être, les réglages d'abord, puis signale les erreurs */
  const retablir = () => {
    if (retabli) return;
    retabli = true;
    const erreurs = [];
    const essayer = (etape) => { try { etape(); } catch (e) { erreurs.push(e.message); } };
    essayer(() => {
      remplacerFichier(f.reglages, reglagesAvant);
      fs.unlinkSync(f.trace);
    });
    for (const n of lister()) {
      if (!compteursAvant.has(n)) essayer(() => fs.unlinkSync(path.join(f.securite, n)));
    }
    for (const [n, contenu] of compteursAvant) {
      essayer(() => remplacerFichier(path.join(f.securite, n), contenu, 0o660));
    }
    if (erreurs.length) throw new Error('Rétablissement de la console incomplet :\n' + erreurs.join('\n'));
  };
  fs.writeFileSync(f.trace, `pid ${process.pid}, ${new Date().toISOString()}\n`, { mode: 0o640 });
  const motDePasse = 'Console-' + crypto.randomBytes(12).toString('hex');
  try {
    const r = commandePlateforme(['mot_de_passe'], motDePasse + '\n');
    expect(r.code, r.sortie).toBe(0);
    // Le cache PHP du serveur web peut garder un instant l'ancien mot de passe :
    // attendre qu'il accepte le nouveau. Une connexion réussie efface les
    // échecs comptés entre-temps.
    await expect.poll(() => connexionAcceptee(request, motDePasse),
      { timeout: 10000, intervals: [1000] }).toBe(true);
  } catch (e) {
    retablir();
    throw e;
  }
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
function remplacerFichier(fichier, contenu, mode = 0o640) {
  const provisoire = fichier + '.test-' + process.pid;
  fs.writeFileSync(provisoire, contenu, { mode });
  fs.chmodSync(provisoire, mode);
  fs.renameSync(provisoire, fichier);
}

async function seConnecter(page, motDePasse) {
  await page.goto(CONSOLE + '/index.php/plateforme/connexion');
  await page.fill('#mot_de_passe', motDePasse);
  await page.click('#form_connexion button[type=submit]');
}

module.exports = { CONSOLE, reglages, commandePlateforme, operateurProvisoire, remplacerFichier, seConnecter };
