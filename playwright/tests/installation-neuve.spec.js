/**
 * @feature Sauvegarde et migrations
 *
 * Installation neuve à partir du schéma initial (install/gvv_init.sql) :
 * une copie propre du code (fichiers suivis par git, tels qu'un club les
 * récupère) est servie par le serveur intégré de PHP sur un port local, et
 * installée par l'assistant dans la base de travail du schéma initial
 * (bin/preparer_base_schema.sh), qui sert de base vide. gvv.net et sa
 * configuration ne sont pas touchés. Le serveur est arrêté et la copie
 * supprimée après le test, même en cas d'échec.
 *
 * Ignoré si la base de travail n'est pas préparée.
 *
 * Usage:
 *   npx playwright test tests/installation-neuve.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const { execFileSync, spawn } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const net = require('net');
const os = require('os');
const path = require('path');

const ROOT = path.resolve(__dirname, '../..');
const PHP = path.join(ROOT, 'bin/php8');
const PARAMETRES = path.join(ROOT, 'application/config/schema_db.php');
// Compte créé le temps du test dans la base de travail : secret tiré à chaque exécution
const ADMIN = {
  username: 'admin_installation',
  email: 'admin@example.org',
  password: 'Gvv-' + crypto.randomBytes(12).toString('hex'),
};

function portLibre() {
  return new Promise((resolve, reject) => {
    const s = net.createServer();
    s.on('error', reject);
    s.listen(0, '127.0.0.1', () => {
      const port = s.address().port;
      s.close(() => resolve(port));
    });
  });
}

async function attendreServeur(url) {
  for (let i = 0; i < 50; i++) {
    try {
      await fetch(url);
      return;
    } catch (e) {
      await new Promise((r) => setTimeout(r, 200));
    }
  }
  throw new Error(`serveur PHP non démarré (${url})`);
}

/** Copie des fichiers suivis par git, dans leur état sur le poste */
function copierCode(destination) {
  const fichiers = execFileSync('git', ['ls-files', '-z'], { cwd: ROOT, maxBuffer: 64 * 1024 * 1024 })
    .toString().split('\0').filter(Boolean);
  for (const f of fichiers) {
    const source = path.join(ROOT, f);
    if (!fs.existsSync(source) || !fs.statSync(source).isFile()) {
      continue;
    }
    const cible = path.join(destination, f);
    fs.mkdirSync(path.dirname(cible), { recursive: true });
    fs.copyFileSync(source, cible);
  }
}

/** Niveau de migration, nombre de tables et comptes de la base de travail */
function etatBase() {
  const code = 'mysqli_report(MYSQLI_REPORT_OFF); $p = include $argv[1];'
    + '$db = mysqli_connect($p["hostname"], $p["username"], $p["password"], $p["database"]);'
    + '$v = mysqli_fetch_row(mysqli_query($db, "SELECT MAX(version) FROM migrations"))[0];'
    + '$t = mysqli_fetch_row(mysqli_query($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()"))[0];'
    + '$c = array_column(mysqli_fetch_all(mysqli_query($db, "SELECT username FROM users ORDER BY username")), 0);'
    + 'echo json_encode(array("niveau" => (int) $v, "tables" => (int) $t, "comptes" => $c));';
  return JSON.parse(execFileSync(PHP, ['-r', code, PARAMETRES]).toString());
}

function niveauDuCode() {
  const code = 'define("BASEPATH", ""); $config = array(); include $argv[1]; echo (int) $config["migration_version"];';
  return parseInt(execFileSync(PHP, ['-r', code, path.join(ROOT, 'application/config/migration.php')]).toString(), 10);
}

// Pas de trace : elle enregistrerait le mot de passe de la base de travail saisi dans l'assistant
test.use({ trace: 'off' });

test.describe('Installation neuve', () => {
  test.describe.configure({ mode: 'serial' });

  let copie = null;
  let serveur = null;
  let base = null;
  let db = null;

  test.beforeAll(async () => {
    test.skip(!fs.existsSync(PARAMETRES), 'base de travail non préparée (bin/preparer_base_schema.sh)');
    db = JSON.parse(execFileSync(PHP, ['-r', 'echo json_encode(include $argv[1]);', PARAMETRES]).toString());
    copie = fs.mkdtempSync(path.join(os.tmpdir(), 'gvv_installation_neuve_'));
    copierCode(copie);
    const port = await portLibre();
    base = `http://127.0.0.1:${port}`;
    serveur = spawn(PHP, ['-S', `127.0.0.1:${port}`], { cwd: copie, stdio: 'ignore' });
    await attendreServeur(base + '/install/index.php');
  });

  test.afterAll(async () => {
    if (serveur) {
      serveur.kill();
    }
    if (copie) {
      fs.rmSync(copie, { recursive: true, force: true });
    }
  });

  /**
   * Scénario: Un club installe GVV et son administrateur arrive sur son tableau de bord
   *   Étant donné le code de GVV tel qu'un club le récupère
   *   Et une base de données vide
   *   Quand l'administrateur du club suit l'assistant d'installation jusqu'au bout
   *   Alors la base est créée au niveau attendu par le code, sans migration à passer
   *   Et le compte choisi par l'administrateur est le seul compte du club, aucun compte de test ne subsiste
   *   Et l'administrateur se connecte avec le compte qu'il a choisi
   *   Et son tableau de bord lui présente l'administration du club
   */
  test('a fresh installation opens on the administrator dashboard', async ({ page }) => {
    test.setTimeout(240000);
    const etape = async (n) => {
      await expect(page, `étape ${n - 1} refusée`).toHaveURL(new RegExp(`step=${n}\\b`));
    };
    const suivant = () => page.locator('button[name="action"][value="next"]').click();

    await page.goto(base + '/install/index.php');
    await suivant();
    await etape(2);

    await page.fill('[name="db_host"]', db.hostname);
    await page.fill('[name="db_user"]', db.username);
    await page.fill('[name="db_pass"]', db.password);
    await page.fill('[name="db_name"]', db.database);
    await suivant();
    await etape(3);

    await page.fill('[name="base_url"]', base + '/');
    await suivant();
    await etape(4);

    await page.fill('[name="sigle_club"]', 'ESSAI');
    await page.fill('[name="email_club"]', 'club@example.org');
    await suivant();
    await etape(5);

    await page.fill('[name="dx_website"]', 'Club d\'essai');
    await page.fill('[name="dx_email"]', 'club@example.org');
    await suivant();
    await etape(6);

    await suivant();
    await etape(7);
    await page.locator('button[name="skip"]').click();
    await etape(8);
    await page.locator('button[name="skip"]').click();
    await etape(9);

    // Base de travail déjà remplie par une génération : réinitialisation
    const forcer = page.locator('#force_reinit');
    if (await forcer.count()) {
      await forcer.check();
    }
    await page.fill('[name="adm_username"]', ADMIN.username);
    await page.fill('[name="adm_email"]', ADMIN.email);
    await page.fill('[name="adm_password"]', ADMIN.password);
    await page.fill('[name="adm_password2"]', ADMIN.password);
    await suivant();
    await etape(10);

    const etat = etatBase();
    expect(etat.niveau).toBe(niveauDuCode());
    expect(etat.tables).toBeGreaterThan(22);
    expect(etat.comptes).toEqual([ADMIN.username]);

    await page.goto(base + '/index.php/auth/login');
    await page.fill('[name="username"]', ADMIN.username);
    await page.fill('[name="password"]', ADMIN.password);
    await page.locator('[name="login"]').click();
    await page.goto(base + '/index.php/welcome');
    await expect(page).toHaveURL(/\/welcome/);
    await expect(page.locator('a[href*="welcome/section/admin_club"]').first()).toBeVisible();
  });
});
