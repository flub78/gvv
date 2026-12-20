/**
 * @feature Pages statiques
 *
 * Import d'une archive de page par l'administrateur du club, depuis la
 * liste des pages.
 *
 * La page source est créée avant les tests ; elle et toute page importée
 * sont supprimées après, avec leurs images.
 *
 * Usage:
 *   npx playwright test tests/pages-statiques-import.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const os = require('os');
const path = require('path');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { clubPath } = require('./helpers/gvvPaths');

// PNG 1×1
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const suffixe = Date.now().toString(36);
const SOURCE = {
    slug: `pw-import-${suffixe}`, titre: `Aide-mémoire treuil ${suffixe}`,
    markdown: '## Treuil\n\n![Plan](plan.png)\n',
};
const dossier = fs.mkdtempSync(path.join(os.tmpdir(), 'gvv-pw-import-'));

test.describe.configure({ mode: 'serial' });

test.describe('Pages statiques : import', () => {

    test.beforeAll(async () => {
        const db = await mysql.createConnection({ ...DB_CONFIG, charset: 'utf8mb4' });
        try {
            const [r] = await db.query(
                'INSERT INTO pages (slug, titre, markdown, etat, acces, created_at, updated_at)'
                + " VALUES (?, ?, ?, 'publiee', 'public', NOW(), NOW())",
                [SOURCE.slug, SOURCE.titre, SOURCE.markdown]);
            SOURCE.id = r.insertId;
            const dir = clubPath('uploads', 'pages', String(SOURCE.id));
            fs.mkdirSync(dir, { recursive: true });
            fs.writeFileSync(`${dir}/plan.png`, PNG);
        } finally {
            await db.end();
        }
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            // La source et ses copies importées (même adresse, suffixée)
            const [pages] = await db.query('SELECT id FROM pages WHERE slug LIKE ?',
                [`${SOURCE.slug}%`]);
            for (const p of pages) {
                await db.query('DELETE FROM pages WHERE id = ?', [p.id]);
                fs.rmSync(clubPath('uploads', 'pages', String(p.id)), { recursive: true, force: true });
            }
        } finally {
            await db.end();
            fs.rmSync(dossier, { recursive: true, force: true });
        }
    });

    async function connecterAdmin(page) {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testadmin', 'password');
    }

    /**
     * Scénario: L'administrateur recrée une page à partir de son archive
     *   Étant donné une page publique illustrée
     *   Et son archive, téléchargée depuis la page
     *   Quand l'administrateur importe cette archive depuis la liste des pages
     *   Alors la page importée s'ouvre en modification avec un message de réussite
     *   Et elle porte le même titre, en brouillon, à une adresse voisine signalée
     *   Et son image est jointe
     */
    test('admin imports an exported archive', async ({ page }) => {
        await connecterAdmin(page);
        const zip = await page.request.get(`/index.php/pages/archive/${SOURCE.slug}`);
        expect(zip.status()).toBe(200);
        const fichier = path.join(dossier, `${SOURCE.slug}.zip`);
        fs.writeFileSync(fichier, await zip.body());

        await page.goto('/index.php/pages_admin/page');
        await page.locator('#ouvrir-import').click();
        await page.locator('#archive').setInputFiles(fichier);
        await page.locator('#importer').click();

        await expect(page).toHaveURL(/pages_admin\/edit\/\d+/);
        const succes = page.locator('.alert-success').first();
        await expect(succes).toContainText('importée en brouillon');
        await expect(succes).toContainText(`${SOURCE.slug}-2`);
        await expect(page.locator('#titre')).toHaveValue(SOURCE.titre);
        await expect(page.locator('#slug')).toHaveValue(`${SOURCE.slug}-2`);
        await expect(page.locator('#images tr[data-image="plan.png"]')).toHaveCount(1);
    });

    /**
     * Scénario: Une archive invalide est refusée avec sa raison
     *   Étant donné un fichier zip qui n'est pas une archive de page
     *   Quand l'administrateur l'importe depuis la liste des pages
     *   Alors il reste sur la liste
     *   Et un message lui dit que l'archive est refusée, pourquoi, et qu'aucune page n'a été créée
     */
    test('invalid archive is rejected with its reason', async ({ page }) => {
        await connecterAdmin(page);
        const zip = await page.request.get(`/index.php/pages/archive/${SOURCE.slug}`);
        const octets = await zip.body();
        const fichier = path.join(dossier, 'pas-une-page.zip');
        // Le zip est corrompu en retirant sa fin : il devient illisible
        fs.writeFileSync(fichier, octets.subarray(0, 30));

        await page.goto('/index.php/pages_admin/page');
        await page.locator('#ouvrir-import').click();
        await page.locator('#archive').setInputFiles(fichier);
        await page.locator('#importer').click();

        await expect(page).toHaveURL(/pages_admin\/page/);
        const erreur = page.locator('.alert-danger').first();
        await expect(erreur).toContainText('aucune page créée');
        await expect(erreur).toContainText('archive zip lisible');
    });
});
