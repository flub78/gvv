/**
 * Test for frozen entry button behavior
 *
 * Tests that:
 * 1. When an entry is frozen, the edit button changes to a view button (eye icon)
 * 2. The view button remains active and clickable
 * 3. The delete button is disabled when frozen
 * 4. Clicking the view button opens the form in view mode
 * 5. The form's submit button is disabled in view mode
 *
 * Le test crée ses deux comptes et son écriture, dans une section du club
 * testé, et les supprime à la fin, même en cas d'échec : il ne gèle ni ne
 * dégèle jamais une écriture du club.
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const MARQUE = `PW gel ${Date.now()}`;
const ANNEE = new Date().getFullYear();

let db;
let section;
let compteId;
let autreCompteId;
let ecritureId;

/** Crée un compte de test dans la section ; renvoie son identifiant */
async function creerCompte(codec, nom) {
    const [r] = await db.query(
        `INSERT INTO comptes (nom, pilote, \`desc\`, codec, actif, debit, credit, club, saisie_par)
         VALUES (?, '', ?, ?, 1, 0, 0, ?, 'testadmin')`,
        [nom, MARQUE, codec, section]);
    return r.insertId;
}

/** Gèle ou dégèle l'écriture de test en base, pour fixer l'état de départ */
async function fixerGel(gel) {
    await db.query('UPDATE ecritures SET gel = ? WHERE id = ?', [gel, ecritureId]);
}

/** Ouvre le journal du compte de test, sur l'année de son écriture */
async function ouvrirJournal(page) {
    await page.goto(`/index.php/compta/journal_compte/${compteId}`);
    await page.waitForLoadState('networkidle');
    await page.selectOption('#year_selector', String(ANNEE));
    await page.waitForLoadState('networkidle');
    const box = page.locator(`.gel-checkbox[data-ecriture-id="${ecritureId}"]`);
    await box.waitFor({ timeout: 15000 });
    await box.scrollIntoViewIfNeeded();
    return box;
}

/** Coche ou décoche la case de gel et attend la réponse du serveur */
async function basculer(page, box, gel) {
    const reponse = page.waitForResponse(
        response => response.url().includes('/compta/') && response.status() === 200,
        { timeout: 5000 }
    );
    if (gel) {
        await box.check();
    } else {
        await box.uncheck();
    }
    await reponse.catch(() => {});
    await page.waitForLoadState('domcontentloaded');
}

test.describe('Compta Frozen Entry Buttons', () => {
    // Une seule écriture de test partagée : exécution en série
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(async () => {
        db = await mysql.createConnection(DB_CONFIG);
        const [[s]] = await db.query(
            'SELECT id FROM sections WHERE id <> 0 ORDER BY id LIMIT 1');
        section = s.id;
        compteId = await creerCompte('606', `${MARQUE} charges`);
        autreCompteId = await creerCompte('512', `${MARQUE} banque`);
        const [r] = await db.query(
            `INSERT INTO ecritures (annee_exercise, date_creation, date_op, compte1, compte2,
                                    montant, description, type, saisie_par, gel, club, categorie)
             VALUES (?, CURDATE(), CONCAT(?, '-01-15'), ?, ?, 12.34, ?, 0, 'testadmin', 0, ?, 0)`,
            [ANNEE, ANNEE, compteId, autreCompteId, MARQUE, section]);
        ecritureId = r.insertId;
    });

    test.afterAll(async () => {
        if (db) {
            await db.query('DELETE FROM ecritures WHERE description = ?', [MARQUE]);
            await db.query('DELETE FROM comptes WHERE `desc` = ?', [MARQUE]);
            await db.end();
        }
    });

    test.beforeEach(async ({ page }) => {
        // Set larger viewport to show more rows in the table
        await page.setViewportSize({ width: 1920, height: 1080 });

        // Login as test admin (see bin/create_test_users.sh), in the section
        // of the test accounts
        const login = new LoginPage(page);
        await login.open();
        await login.login('testadmin', 'password', String(section));
        await login.verifyLoggedIn();
    });

    test.afterEach(async ({ page }) => {
        if (!page.isClosed()) {
            await page.goto('/index.php/auth/logout').catch(() => {});
            await page.context().clearCookies();
        }
    });

    /**
     * @feature Comptabilité
     * Scénario: Une écriture gelée ne se modifie plus, elle se consulte
     *   Étant donné une écriture non gelée dans le journal d'un compte
     *   Quand le trésorier coche sa case de gel
     *   Alors le bouton de modification devient un bouton de consultation, toujours utilisable
     *   Et le bouton de suppression est désactivé
     */
    test('frozen entry shows eye icon button (view mode)', async ({ page }) => {
        await fixerGel(0);
        const box = await ouvrirJournal(page);

        // Find the edit button for this entry
        const editBtn = page.locator(`.edit-entry-btn[data-ecriture-id="${ecritureId}"]`);

        // Verify initial state - should have edit icon (fa-edit) and primary color
        await expect(editBtn).toHaveClass(/btn-primary/);
        await expect(editBtn.locator('i')).toHaveClass(/fa-edit/);
        await expect(editBtn).toHaveAttribute('title', 'Modifier');

        // Check the gel checkbox to freeze the entry
        await basculer(page, box, true);

        // Verify the button changed to view mode (same blue color, eye icon)
        await expect(editBtn).toHaveClass(/btn-primary/);
        await expect(editBtn).toHaveClass(/view-mode/);
        await expect(editBtn.locator('i')).toHaveClass(/fa-eye/);
        await expect(editBtn).toHaveAttribute('title', 'Visualiser');
        await expect(editBtn).toHaveAttribute('data-frozen', '1');

        // Verify the button is NOT disabled (should be clickable)
        await expect(editBtn).not.toHaveAttribute('disabled');
        await expect(editBtn).not.toHaveClass(/disabled/);

        // Verify the delete button is disabled
        const deleteBtn = page.locator(`.delete-entry-btn[data-ecriture-id="${ecritureId}"]`);
        await expect(deleteBtn).toHaveClass(/disabled/);
        await expect(deleteBtn).toHaveAttribute('disabled');
    });

    /**
     * @feature Comptabilité
     * Scénario: Dégeler une écriture permet de nouveau de la modifier
     *   Étant donné une écriture gelée dans le journal d'un compte
     *   Quand le trésorier décoche sa case de gel
     *   Alors le bouton de modification revient
     *   Et le bouton de suppression est de nouveau utilisable
     */
    test('unfreezing entry restores edit button', async ({ page }) => {
        await fixerGel(1);
        const box = await ouvrirJournal(page);

        // Find the edit button for this entry
        const editBtn = page.locator(`.edit-entry-btn[data-ecriture-id="${ecritureId}"]`);

        // Verify it's in view mode (same blue color, eye icon)
        await expect(editBtn).toHaveClass(/btn-primary/);
        await expect(editBtn.locator('i')).toHaveClass(/fa-eye/);

        // Uncheck the gel checkbox to unfreeze
        await basculer(page, box, false);

        // Verify button changed back to edit mode
        await expect(editBtn).toHaveClass(/btn-primary/);
        await expect(editBtn).not.toHaveClass(/view-mode/);
        await expect(editBtn.locator('i')).toHaveClass(/fa-edit/);
        await expect(editBtn).toHaveAttribute('title', 'Modifier');
        await expect(editBtn).toHaveAttribute('data-frozen', '0');

        // Verify delete button is enabled
        const deleteBtn = page.locator(`.delete-entry-btn[data-ecriture-id="${ecritureId}"]`);
        await expect(deleteBtn).not.toHaveClass(/disabled/);
        await expect(deleteBtn).not.toHaveAttribute('disabled');
    });

    /**
     * @feature Comptabilité
     * Scénario: Consulter une écriture gelée n'autorise pas son enregistrement
     *   Étant donné une écriture gelée dans le journal d'un compte
     *   Quand le trésorier la consulte
     *   Alors le formulaire de l'écriture s'ouvre
     *   Mais son bouton d'enregistrement est désactivé
     */
    test('view button opens form in view mode with disabled submit', async ({ page }) => {
        await fixerGel(1);
        await ouvrirJournal(page);

        // Find the view button for the frozen entry and verify it's in view mode
        const viewBtn = page.locator(`.edit-entry-btn[data-ecriture-id="${ecritureId}"]`);
        await expect(viewBtn.locator('i')).toHaveClass(/fa-eye/, { timeout: 5000 });
        await expect(viewBtn).toHaveAttribute('data-frozen', '1');

        // Click the view button
        await viewBtn.click();
        await page.waitForLoadState('networkidle');

        // Verify we're on the edit page
        await expect(page).toHaveURL(/compta\/edit/);
        await page.waitForLoadState('load');

        // Verify the submit button is disabled (VISUALISATION mode)
        const submitBtn = page.locator('form button[type="submit"], form input[type="submit"]').first();
        await expect(submitBtn).toBeDisabled({ timeout: 5000 });
    });
});
