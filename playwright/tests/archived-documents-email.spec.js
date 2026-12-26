/**
 * @feature Documents archivés
 *
 * Préparation de l'email d'envoi d'un document archivé. Le document est créé
 * par le test et supprimé à la fin ; aucun email n'est envoyé.
 *
 * Usage :
 *   cd playwright && npx playwright test tests/archived-documents-email.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');

const MARQUE = `Certificat ${Date.now()}`;

async function requete(sql, valeurs) {
    const db = await mysql.createConnection(DB_CONFIG);
    try {
        return (await db.execute(sql, valeurs))[0];
    } finally {
        await db.end();
    }
}

test.describe('Envoi d\'un document archivé', () => {
    let id;
    let type;

    test.beforeAll(async () => {
        type = (await requete('INSERT INTO document_types (code, name, scope, active)'
            + " VALUES (?, ?, 'club', 1)", [`pw${Date.now()}`, MARQUE])).insertId;
        id = (await requete('INSERT INTO archived_documents (document_type_id, file_path, original_filename,'
            + ' uploaded_by, uploaded_at, is_current_version, validation_status, description)'
            + " VALUES (?, 'test/envoi.pdf', 'envoi.pdf', 'playwright', NOW(), 1, 'approved', ?)",
        [type, MARQUE])).insertId;
    });

    test.afterAll(async () => {
        await requete('DELETE FROM archived_documents WHERE description = ?', [MARQUE]);
        await requete('DELETE FROM document_types WHERE name = ?', [MARQUE]);
    });

    /**
     * Scénario: Le message proposé pour envoyer un document ne contient aucun lien
     *   Étant donné un document archivé
     *   Quand un administrateur prépare son envoi par email
     *   Alors l'objet et le message proposés nomment le document
     *   Mais le message ne contient aucun lien, le destinataire n'ayant pas forcément accès au site
     */
    test('prepared message names the document and has no link', async ({ page }) => {
        const loginPage = new LoginPage(page);
        await loginPage.open();
        await loginPage.login('testadmin', 'password');
        await page.goto('/index.php/archived_documents/page');
        await page.waitForLoadState('networkidle');

        // Le tableau est paginé : la recherche amène le document à l'écran
        const recherche = page.locator('.dataTables_filter input');
        if (await recherche.count() > 0) {
            await recherche.first().pressSequentially(MARQUE);
        }
        await page.locator(`.doc-email-btn[data-doc-id="${id}"]`).click();
        await expect(page.locator('#docEmailBody')).toBeVisible();
        await expect(page.locator('#docEmailSubject')).toHaveValue(MARQUE);
        const message = await page.locator('#docEmailBody').inputValue();
        expect(message).toContain(MARQUE);
        expect(message).not.toMatch(/https?:|www\.|archived_documents/i);
    });
});
