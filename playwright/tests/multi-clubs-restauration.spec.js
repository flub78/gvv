// @ts-check
/**
 * Restaurations dans un club hébergé, créé pour le test (lot 4 multi-clubs,
 * étape 9) :
 * - restauration des fichiers quand uploads/ n'appartient pas au serveur web
 *   (revue du lot 1, R10) ;
 * - restauration des fichiers annulée quand la copie de sécurité échoue (R11) ;
 * - une base de club restaurée ne donne aucun accès à la console (EF18).
 *
 * S'exécute sur une installation en hébergement commun qui dispose d'une base
 * de test vide et d'une adresse de test servie par le site des clubs
 * (application/config/club_test.php, modèle club_test.example.php). Ailleurs,
 * les tests sont ignorés.
 *
 * Le club est ajouté par la ligne de commande, donc par le lanceur des tests :
 * ses répertoires uploads/ et backups/, créés par le test, n'appartiennent pas
 * au serveur web. Il est retiré à la fin, même en cas d'échec, et la base de
 * test est vidée. Le mot de passe de la console est provisoire, puis rétabli.
 *
 * @feature Hébergement multi-clubs
 */
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { csrfPost } = require('./helpers/csrf');
const { CONSOLE, operateurProvisoire, seConnecter } =
  require('./helpers/platformConsole');
const { hostedClubPath } = require('./helpers/gvvPaths');
const { CLUB_DE_TEST: T, ajouterClubDeTest, attendreClubDeTest, retirerClubDeTest } =
  require('./helpers/clubDeTest');

const CLUB = 'test-restau';
const ADMIN = {
  identifiant: 'admin.restau',
  motDePasse: 'pw-' + crypto.randomBytes(8).toString('hex'),
};
const marqueur = 'pwrest' + Date.now().toString(36);

// Répertoires du club de test, pas du club testé
const uploads = T.raison ? '' : hostedClubPath(CLUB, 'uploads');
const backups = T.raison ? '' : hostedClubPath(CLUB, 'backups');
const URL_CLUB = T.raison ? '' : T.adresse.replace(/\/$/, '');

/** Répertoire du club créé par le lanceur des tests, comme par l'opérateur */
function creerRepertoire(repertoire) {
  fs.mkdirSync(repertoire);
  fs.chmodSync(repertoire, 0o2770);
}

/**
 * Archive de fichiers comme la sauvegarde de GVV la produit : construite
 * depuis la racine (`tar … .`), elle contient l'entrée ./ qui désigne
 * uploads/ lui-même. Les fichiers sont à la racine : le serveur web les y
 * crée, et le lanceur des tests peut les supprimer.
 */
function archiveDeFichiers(fichiers) {
  const source = fs.mkdtempSync(path.join(os.tmpdir(), 'gvv-restau-'));
  for (const [nom, contenu] of Object.entries(fichiers)) {
    fs.writeFileSync(path.join(source, nom), contenu);
  }
  const archive = source + '.tar.gz';
  execFileSync('tar', ['-C', source, '-czf', archive, '.']);
  fs.rmSync(source, { recursive: true, force: true });
  const entrees = execFileSync('tar', ['-tzf', archive]).toString().split('\n');
  expect(entrees, "l'archive contient l'entrée ./").toContain('./');
  return archive;
}

async function connecterAdministrateur(page) {
  await page.goto(URL_CLUB + '/index.php/auth/login');
  await page.fill('input[name="username"]', ADMIN.identifiant);
  await page.fill('input[name="password"]', ADMIN.motDePasse);
  await page.click('button[type="submit"], input[type="submit"]');
  await page.waitForLoadState('networkidle');
  expect(page.url()).not.toContain('auth/login');
}

/** Restauration des fichiers par le formulaire, en remplacement complet */
async function restaurerFichiers(page, archive) {
  await page.goto(URL_CLUB + '/index.php/admin/restore');
  await page.setInputFiles('#userfile_media', archive);
  await page.check('#merge_media_no');
  await page.click('form[action*="do_restore_media"] button[type=submit]');
  await page.waitForLoadState('domcontentloaded');
}

test.describe('Restaurations dans un club hébergé', () => {
  test.skip(!!T.raison, T.raison || '');
  test.describe.configure({ mode: 'serial' });

  test.beforeAll(async () => {
    const r = ajouterClubDeTest(CLUB, {
      sigle: 'CRT', nom: 'Club des restaurations', ...ADMIN,
    });
    expect(r.code, r.sortie).toBe(0);
    await attendreClubDeTest();
    creerRepertoire(uploads);
    creerRepertoire(backups);
  });

  test.afterAll(() => retirerClubDeTest(CLUB));

  /**
   * Scénario: Les fichiers d'un club sont restaurés même si leur répertoire
   *           a été créé par l'opérateur
   *   Étant donné un club dont le répertoire des fichiers a été créé par
   *               l'opérateur, et non par le serveur web
   *   Et une sauvegarde des fichiers faite par GVV
   *   Quand l'administrateur du club la restaure en remplaçant les fichiers
   *   Alors la restauration est annoncée comme réussie
   *   Et les fichiers sauvegardés sont en place
   *   Et les fichiers présents avant la restauration ont disparu
   *   Et aucune copie de sécurité ne reste dans les sauvegardes du club
   */
  test('files are restored into an upload directory the web server does not own',
    async ({ page }) => {
      expect(fs.statSync(uploads).uid,
        'répertoire des fichiers créé par le lanceur des tests')
        .toBe(process.getuid?.());
      const ancien = path.join(uploads, marqueur + '_ancien.txt');
      const temoin = marqueur + '_restaure.txt';
      fs.writeFileSync(ancien, 'avant la restauration');
      const archive = archiveDeFichiers({ [temoin]: 'restauré' });
      try {
        await connecterAdministrateur(page);
        await restaurerFichiers(page, archive);

        await expect(page.locator('.alert-success')).toBeVisible();
        expect(fs.existsSync(path.join(uploads, temoin))).toBe(true);
        expect(fs.existsSync(ancien)).toBe(false);
        expect(fs.readdirSync(backups).filter((n) => n.startsWith('uploads_backup_')))
          .toEqual([]);
      } finally {
        fs.rmSync(archive, { force: true });
        fs.rmSync(ancien, { force: true });
        fs.rmSync(path.join(uploads, temoin), { force: true });
      }
    });

  /**
   * Scénario: Une restauration des fichiers est annulée si la copie de
   *           sécurité est impossible
   *   Étant donné un club dont le répertoire des sauvegardes est plein ou
   *               protégé en écriture
   *   Quand l'administrateur du club restaure une sauvegarde des fichiers en
   *         remplaçant les fichiers
   *   Alors la restauration est annulée avec un message qui en donne la cause
   *   Et les fichiers en place n'ont pas changé
   *   Et aucun fichier de la sauvegarde n'a été restauré
   */
  test('a file restore is cancelled when the safety copy cannot be made',
    async ({ page }) => {
      const enPlace = path.join(uploads, marqueur + '_en_place.txt');
      const temoin = marqueur + '_non_restaure.txt';
      fs.writeFileSync(enPlace, 'en place');
      const archive = archiveDeFichiers({ [temoin]: 'ne doit pas arriver' });
      fs.chmodSync(backups, 0o550);
      try {
        await connecterAdministrateur(page);
        await restaurerFichiers(page, archive);

        await expect(page.locator('.alert-danger',
          { hasText: 'Restauration des médias annulée' })).toBeVisible();
        expect(fs.readFileSync(enPlace, 'utf8')).toBe('en place');
        expect(fs.existsSync(path.join(uploads, temoin))).toBe(false);
      } finally {
        fs.chmodSync(backups, 0o2770);
        fs.rmSync(archive, { force: true });
        fs.rmSync(enPlace, { force: true });
        fs.rmSync(path.join(uploads, temoin), { force: true });
      }
    });

  /**
   * Scénario: Une base de club restaurée ne donne aucun accès à la console
   *   Étant donné l'administrateur d'un club hébergé
   *   Quand il sauvegarde la base de son club, puis la restaure
   *   Et qu'il ouvre la console de la plateforme dans le même navigateur
   *   Alors la console lui demande le mot de passe de l'opérateur
   *   Et ses identifiants de club y sont refusés
   *   Mais l'opérateur s'y connecte toujours avec son propre mot de passe
   */
  test('a restored club database gives no access to the console',
    async ({ page, request }) => {
      test.setTimeout(180000);
      const { motDePasse: operateur, retablir } = await operateurProvisoire(request);
      try {
        await connecterAdministrateur(page);
        const avant = new Set(fs.readdirSync(backups));
        const sauvegarde = await csrfPost(page,
          URL_CLUB + '/index.php/admin/backup_server', { maxRedirects: 0 });
        expect(sauvegarde.status()).toBeLessThan(400);
        const nouvelles = fs.readdirSync(backups)
          .filter((n) => !avant.has(n) && /\.zip$/.test(n));
        expect(nouvelles, 'sauvegarde de la base du club').toHaveLength(1);

        const restauration = await csrfPost(page,
          URL_CLUB + '/index.php/admin/restore_from_backup/' + nouvelles[0],
          { timeout: 150000 });
        expect(restauration.status()).toBe(200);
        expect(await restauration.text()).toContain('alert-success');

        await page.goto(CONSOLE + '/');
        await expect(page.locator('#form_connexion')).toBeVisible();
        await seConnecter(page, ADMIN.motDePasse);
        await expect(page.locator('#message_console')).toHaveClass(/alert-danger/);
        await expect(page.locator('#accueil_console')).toHaveCount(0);

        await seConnecter(page, operateur);
        await expect(page.locator('#accueil_console')).toBeVisible();
        await page.click('#form_deconnexion button[type=submit]');
      } finally {
        retablir();
      }
    });
});
