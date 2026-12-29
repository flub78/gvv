/**
 * Tests de la politique de navigation GVV
 *
 * Principe : après toute opération réussie (création, modification, suppression),
 * l'utilisateur retourne à la page d'origine, quelle qu'elle soit.
 *
 * Les tests échouent avant le correctif car :
 *   - welcome/index() ne pousse pas l'URL dans la pile return_url_stack
 *   - compta::formValidation() redirige hardcodé vers compta/journal_compte
 *     au lieu d'utiliser pop_return_url()
 *
 * Pour exécuter :
 *   cd playwright && npx playwright test tests/navigation-policy.spec.js --reporter=line
 *
 * @feature Authentification et autorisations
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG_EXACT } = require('./helpers/gvv-config');
const { releverComptes, retirerEcritures } = require('./helpers/comptaCleanup');

// Les vols sont saisis pour ce compte de test, en 2035, et les écritures
// portent MARQUE : ce que le fichier crée est retiré à la fin, comptes remis
// comme avant, même en cas d'échec. Il ne modifie aucun vol du club.
const PILOTE = 'testplanchiste';
const ANNEE_VOLS = 2035;
const MARQUE = `PW navigation ${Date.now()}`;

// Le nettoyage de fin vaut pour tout le fichier : ses tests tournent dans un
// seul processus, l'un après l'autre.
test.describe.configure({ mode: 'default' });

let db;
let comptesAvant;

test.beforeAll(async () => {
    db = await mysql.createConnection(DB_CONFIG_EXACT);
    comptesAvant = await releverComptes(db);
});

test.afterAll(async () => {
    const [vols] = await db.query(
        'SELECT vaid FROM volsa WHERE vapilid = ? AND YEAR(vadate) = ?',
        [PILOTE, ANNEE_VOLS]);
    const ids = vols.map((v) => v.vaid);
    if (ids.length > 0) {
        await retirerEcritures(db, comptesAvant,
            'achat IN (SELECT id FROM achats WHERE vol_avion IN (?))', [ids]);
        await db.query('DELETE FROM tickets WHERE achat IN (SELECT id FROM achats WHERE vol_avion IN (?))', [ids]);
        await db.query('DELETE FROM achats WHERE vol_avion IN (?)', [ids]);
        await db.query('DELETE FROM volsa WHERE vaid IN (?)', [ids]);
    }
    await retirerEcritures(db, comptesAvant, 'description = ?', [MARQUE]);
    await db.end();
});

const LOGIN_URL       = '/index.php/auth/login';
const WELCOME_URL     = '/index.php/welcome';
const GRAND_JOURNAL   = '/index.php/compta/page';
const VOLS_AVION_PAGE = '/index.php/vols_avion/page';

async function login(page, username, password = 'password') {
    await page.goto(LOGIN_URL);
    await page.waitForLoadState('networkidle');
    await page.fill('input[name="username"]', username);
    await page.fill('input[name="password"]', password);
    await page.click('button[type="submit"], input[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function checkNoPhpErrors(page) {
    const body = await page.textContent('body');
    expect(body).not.toContain('Fatal error');
    expect(body).not.toContain('A PHP Error was encountered');
    expect(body).not.toContain('An uncaught Exception was encountered');
}

/**
 * Sélectionne la Nième option non-vide d'un <select> (visible ou caché).
 * Fonctionne avec les selects enrichis (Choices.js / Select2).
 * skip=0 → première option non-vide, skip=1 → deuxième, etc.
 */
/**
 * Fill a date input and dismiss the datepicker calendar if it opens.
 */
async function fillDate(page, name, value) {
    await page.fill(`input[name="${name}"]`, value);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(200);
}

/**
 * Remplit le formulaire de création de vol avion ouvert : premier avion, le
 * pilote de test, une date de 2035 et une heure uniques par seconde.
 */
async function remplirVolAvion(page) {
    const seed = Math.floor(Date.now() / 1000);
    const testDay   = String((seed % 28) + 1).padStart(2, '0');   // 01-28
    const testMonth = String((seed % 12) + 1).padStart(2, '0');   // 01-12
    const testHour  = String(seed % 23).padStart(2, '0');         // 00-22

    await fillDate(page, 'vadate', `${testDay}/${testMonth}/${ANNEE_VOLS}`);
    await selectNthOption(page, 'vamacid', 0);
    await selectValue(page, 'vapilid', PILOTE);
    await page.fill('input[name="vahdeb"]', `${testHour}:00`);
    await page.fill('input[name="vahfin"]', `${String((seed % 23) + 1).padStart(2, '0')}:00`);

    // Fixer horamètre début < fin pour que la durée soit calculée
    await page.evaluate(() => {
        const cdeb  = document.querySelector('input[name="vacdeb"]');
        const cfin  = document.querySelector('input[name="vacfin"]');
        const duree = document.querySelector('input[name="vaduree"]');
        if (cdeb)  { cdeb.value  = '999000'; cdeb.dispatchEvent(new Event('change', { bubbles: true })); }
        if (cfin)  { cfin.value  = '999001'; cfin.dispatchEvent(new Event('change', { bubbles: true })); }
        if (duree) { duree.value = '1';   duree.dispatchEvent(new Event('change', { bubbles: true })); }
    });
}

/** Donne à l'écriture saisie le libellé MARQUE (champ visible ou non) */
async function marquerEcriture(page) {
    await page.locator('textarea[name="description"]').evaluate((el, v) => {
        el.value = v;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }, MARQUE);
}

/** Choisit une valeur d'un <select> (visible ou caché) */
async function selectValue(page, name, value) {
    const ok = await page.evaluate(([fieldName, v]) => {
        const sel = document.querySelector(`select[name="${fieldName}"]`);
        if (!sel || ![...sel.options].some((o) => o.value === v)) return false;
        sel.value = v;
        sel.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }, [name, value]);
    expect(ok, `${value} doit être proposé dans ${name}`).toBe(true);
}

async function selectNthOption(page, name, skip = 0) {
    return page.evaluate(([fieldName, skipCount]) => {
        const sel = document.querySelector(`select[name="${fieldName}"]`);
        if (!sel) return null;
        let found = 0;
        for (const opt of sel.options) {
            if (opt.value && opt.value.trim() !== '') {
                if (found === skipCount) {
                    sel.value = opt.value;
                    sel.dispatchEvent(new Event('change', { bubbles: true }));
                    return opt.value;
                }
                found++;
            }
        }
        return null;
    }, [name, skip]);
}

// ─────────────────────────────────────────────────────────────────────────────
// Scénario 1 [FAILS avant correctif] :
// Depuis le dashboard → créer un vol avion → retour au dashboard
// ─────────────────────────────────────────────────────────────────────────────
/**
 * Scénario: Un vol saisi depuis l'accueil ramène à l'accueil
 *   Étant donné un planchiste sur la page d'accueil
 *   Quand il saisit un vol avion et l'enregistre
 *   Alors il revient à la page d'accueil
 */
test('Vol avion créé depuis le dashboard : retour au dashboard', async ({ page }) => {
    await login(page, 'testplanchiste');

    // Visiter le dashboard — doit pousser l'URL dans la pile (après correctif)
    await page.goto(WELCOME_URL);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);
    expect(page.url()).toContain('welcome');

    // Naviguer vers le formulaire de création (simulation du clic depuis le dashboard)
    await page.goto('/index.php/vols_avion/create');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    // Remplir les champs requis
    await remplirVolAvion(page);

    // Soumettre avec "Créer" (id="validate")
    await page.click('#validate');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const afterUrl = page.url();
    console.log(`URL après création vol : ${afterUrl}`);

    // ASSERTION : retour au dashboard
    expect(afterUrl,
        'Après création d\'un vol depuis le dashboard, on doit retourner au dashboard'
    ).toContain('welcome');
});

// ─────────────────────────────────────────────────────────────────────────────
// Scénario 2 [FAILS avant correctif] :
// Depuis le dashboard → créer une écriture comptable → retour au dashboard
// ─────────────────────────────────────────────────────────────────────────────
/**
 * Scénario: Une écriture saisie depuis l'accueil ramène à l'accueil
 *   Étant donné un trésorier sur la page d'accueil
 *   Quand il saisit une écriture et l'enregistre
 *   Alors il revient à la page d'accueil
 */
test('Écriture comptable créée depuis le dashboard : retour au dashboard', async ({ page }) => {
    await login(page, 'testtresorier');

    // Visiter le dashboard
    await page.goto(WELCOME_URL);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);
    expect(page.url()).toContain('welcome');

    // Naviguer vers la saisie d'écriture générale
    await page.goto('/index.php/compta/create');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    // Remplir le formulaire (champ date = date_op, libellé = description)
    await fillDate(page, 'date_op', '19/04/2026');
    await selectNthOption(page, 'compte1', 0);
    await selectNthOption(page, 'compte2', 1);
    await page.fill('input[name="montant"]', '1.00');
    await marquerEcriture(page);

    // Soumettre avec "Créer"
    await page.click('#validate');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const afterUrl = page.url();
    console.log(`URL après création écriture depuis dashboard : ${afterUrl}`);

    // ASSERTION : retour au dashboard
    expect(afterUrl,
        'Après création d\'une écriture depuis le dashboard, on doit retourner au dashboard'
    ).toContain('welcome');
});

// ─────────────────────────────────────────────────────────────────────────────
// Scénario 3 [FAILS avant correctif] :
// Depuis le grand journal → créer une écriture → retour au grand journal
// ─────────────────────────────────────────────────────────────────────────────
/**
 * Scénario: Une écriture saisie depuis le grand journal ramène au grand journal
 *   Étant donné un trésorier sur le grand journal
 *   Quand il saisit une écriture et l'enregistre
 *   Alors il revient au grand journal
 */
test('Écriture créée depuis le grand journal : retour au grand journal', async ({ page }) => {
    await login(page, 'testtresorier');

    // Visiter le grand journal (push_return_url déjà actif)
    await page.goto(GRAND_JOURNAL);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);
    expect(page.url()).toContain('compta/page');

    // Aller créer une écriture
    await page.goto('/index.php/compta/create');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    await fillDate(page, 'date_op', '19/04/2026');
    await selectNthOption(page, 'compte1', 0);
    await selectNthOption(page, 'compte2', 1);
    await page.fill('input[name="montant"]', '1.00');
    await marquerEcriture(page);

    await page.click('#validate');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const afterUrl = page.url();
    console.log(`URL après création écriture depuis grand journal : ${afterUrl}`);

    // ASSERTION : retour au grand journal
    expect(afterUrl,
        'Après création d\'une écriture depuis le grand journal, on doit retourner au grand journal'
    ).toContain('compta/page');
});

// ─────────────────────────────────────────────────────────────────────────────
// Scénario 4 [doit PASSER avant et après correctif] :
// Depuis la liste de vols → modifier → retour à la même page de liste
// ─────────────────────────────────────────────────────────────────────────────
/**
 * Scénario: Un vol modifié depuis la liste ramène à la liste
 *   Étant donné un planchiste sur la liste des vols avion
 *   Quand il modifie un vol et l'enregistre
 *   Alors il revient à la liste des vols avion
 */
test('Modification depuis la liste de vols : retour à la même page', async ({ page }) => {
    await login(page, 'testplanchiste');

    // Le vol à modifier est celui du test, jamais un vol du club
    await page.goto('/index.php/vols_avion/create');
    await page.waitForLoadState('networkidle');
    await remplirVolAvion(page);
    await page.click('#validate');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);
    const [[vol]] = await db.query(
        'SELECT MAX(vaid) AS vaid FROM volsa WHERE vapilid = ? AND YEAR(vadate) = ?',
        [PILOTE, ANNEE_VOLS]);
    expect(vol.vaid, 'le vol du test doit être enregistré').toBeTruthy();

    await page.goto(VOLS_AVION_PAGE);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);
    expect(page.url()).toContain('vols_avion/page');

    // Ouvrir le vol depuis la liste
    await page.goto(`/index.php/vols_avion/edit/${vol.vaid}`);
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);
    expect(page.url()).toContain('vols_avion/edit');

    // Valider sans modification
    await page.click('#validate');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const afterUrl = page.url();
    console.log(`URL après modification depuis liste : ${afterUrl}`);

    expect(afterUrl,
        'Après modification depuis la liste, on doit retourner à la liste'
    ).toContain('vols_avion/page');
});

// ─────────────────────────────────────────────────────────────────────────────
// Scénario 5 [FAILS avant correctif] :
// Erreur de validation puis succès → retour à la page d'origine
// ─────────────────────────────────────────────────────────────────────────────
/**
 * Scénario: Une erreur de saisie ne fait pas perdre la page d'origine
 *   Étant donné un trésorier venu du grand journal pour saisir une écriture
 *   Quand il oublie le montant, corrige puis enregistre
 *   Alors l'erreur lui est d'abord signalée
 *   Et il revient ensuite au grand journal
 */
test('Erreur de validation puis succès : retour à la page d\'origine', async ({ page }) => {
    await login(page, 'testtresorier');

    // Partir du grand journal
    await page.goto(GRAND_JOURNAL);
    await page.waitForLoadState('networkidle');

    await page.goto('/index.php/compta/create');
    await page.waitForLoadState('networkidle');

    // Sélectionner les comptes mais laisser le montant vide → erreur attendue
    await selectNthOption(page, 'compte1', 0);
    await selectNthOption(page, 'compte2', 1);
    // montant vide intentionnellement

    await page.click('#validate');
    await page.waitForLoadState('networkidle');

    // Doit rester sur le formulaire compta (pas de redirect)
    expect(page.url()).toContain('compta');
    const bodyAfterError = await page.textContent('body');
    expect(bodyAfterError).toMatch(/requis|required|obligatoire|champ|field/i);

    // Corriger et soumettre
    await fillDate(page, 'date_op', '19/04/2026');
    await page.fill('input[name="montant"]', '1.00');
    await marquerEcriture(page);

    await page.click('#validate');
    await page.waitForLoadState('networkidle');
    await checkNoPhpErrors(page);

    const afterUrl = page.url();
    console.log(`URL après succès suite à erreur : ${afterUrl}`);

    // ASSERTION : retour au grand journal (page d'origine)
    expect(afterUrl,
        'Après succès suite à une erreur de validation, retour à la page d\'origine'
    ).toContain('compta/page');
});
