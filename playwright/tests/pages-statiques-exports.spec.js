/**
 * @feature Pages statiques
 *
 * Copie et exports d'une page statique : copie du texte, fichier .md, PDF
 * et archive, pour un lecteur autorisé ; rien pour un visiteur sur une page
 * réservée.
 *
 * La page et son image sont créées avant les tests et supprimées après.
 *
 * Usage:
 *   npx playwright test tests/pages-statiques-exports.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { clubPath } = require('./helpers/gvvPaths');

// PNG 1×1
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const suffixe = Date.now().toString(36);
const PAGE = {
    slug: `pw-export-${suffixe}`, titre: `Consignes treuil ${suffixe}`,
    markdown: '## Treuil\n\n![Plan](plan.png)\n\n- [ ] Câble vérifié\n- [x] Radio\n',
};
const ACTIONS = ['markdown', 'pdf', 'archive'];

test.describe.configure({ mode: 'serial' });

test.describe('Pages statiques : copie et exports', () => {

    test.beforeAll(async () => {
        const db = await mysql.createConnection({ ...DB_CONFIG, charset: 'utf8mb4' });
        try {
            const [r] = await db.query(
                'INSERT INTO pages (slug, titre, markdown, etat, acces, created_at, updated_at)'
                + " VALUES (?, ?, ?, 'publiee', 'roles', NOW(), NOW())",
                [PAGE.slug, PAGE.titre, PAGE.markdown]);
            PAGE.id = r.insertId;
            await db.query("INSERT INTO pages_roles (page_id, role) VALUES (?, 'ca')", [PAGE.id]);
            const dir = clubPath('uploads', 'pages', String(PAGE.id));
            fs.mkdirSync(dir, { recursive: true });
            fs.writeFileSync(`${dir}/plan.png`, PNG);
        } finally {
            await db.end();
        }
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            if (PAGE.id) {
                await db.query('DELETE FROM pages WHERE id = ?', [PAGE.id]);
                fs.rmSync(clubPath('uploads', 'pages', String(PAGE.id)), { recursive: true, force: true });
            }
        } finally {
            await db.end();
        }
    });

    /**
     * Scénario: Un lecteur autorisé copie le texte de la page
     *   Étant donné une page réservée au conseil d'administration
     *   Quand un membre du conseil l'ouvre et demande à copier son texte
     *   Alors un message confirme la copie
     *   Et le presse-papier contient le texte de la page
     */
    test('allowed reader copies the markdown', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testca', 'password');
        await page.goto(`/index.php/pages/${PAGE.slug}`);

        await page.locator('#copier-markdown').click();
        await expect(page.locator('#copie-resultat')).toHaveClass(/alert-success/);
        await expect(page.locator('#copie-resultat')).toContainText('copié');
        // Le contenu copié est collé dans un champ ajouté à la page
        await page.evaluate(() => {
            const t = document.createElement('textarea');
            t.id = 'zone-collage';
            document.body.appendChild(t);
        });
        await page.locator('#zone-collage').focus();
        await page.keyboard.press('Control+V');
        await expect(page.locator('#zone-collage')).toHaveValue(PAGE.markdown);
    });

    /**
     * Scénario: Un lecteur autorisé télécharge le texte, le PDF et l'archive
     *   Étant donné une page illustrée réservée au conseil d'administration
     *   Quand un membre du conseil l'ouvre
     *   Alors la page lui propose de télécharger son texte, son PDF et son archive
     *   Et le texte téléchargé est celui de la page
     *   Et le PDF est un document PDF
     *   Et l'archive contient le texte, l'image et la description de la page
     */
    test('allowed reader downloads markdown, PDF and archive', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testca', 'password');
        await page.goto(`/index.php/pages/${PAGE.slug}`);

        for (const id of ['#telecharger-markdown', '#telecharger-pdf', '#telecharger-archive']) {
            await expect(page.locator(id)).toBeVisible();
        }

        const md = await page.request.get(`/index.php/pages/markdown/${PAGE.slug}`);
        expect(md.status()).toBe(200);
        expect(md.headers()['content-type']).toContain('text/markdown');
        expect(md.headers()['content-disposition']).toContain(`${PAGE.slug}.md`);
        expect(await md.text()).toBe(PAGE.markdown);

        const pdf = await page.request.get(`/index.php/pages/pdf/${PAGE.slug}`);
        expect(pdf.status()).toBe(200);
        expect(pdf.headers()['content-type']).toContain('application/pdf');
        expect((await pdf.body()).subarray(0, 4).toString()).toBe('%PDF');

        const zip = await page.request.get(`/index.php/pages/archive/${PAGE.slug}`);
        expect(zip.status()).toBe(200);
        expect(zip.headers()['content-disposition']).toContain(`${PAGE.slug}.zip`);
        const octets = await zip.body();
        expect(octets.subarray(0, 2).toString()).toBe('PK');
        // Les noms des entrées figurent en clair dans le zip
        for (const nom of [`${PAGE.slug}.md`, 'plan.png', 'page.json']) {
            expect(octets.includes(Buffer.from(nom))).toBe(true);
        }
    });

    /**
     * Scénario: Un visiteur n'obtient aucun export d'une page réservée
     *   Étant donné une page réservée au conseil d'administration
     *   Quand un visiteur non connecté demande son texte, son PDF ou son archive
     *   Alors il est invité à se connecter
     *   Et ne reçoit rien du contenu de la page
     */
    test('visitor gets no export of a reserved page', async ({ page }) => {
        for (const action of ACTIONS) {
            const r = await page.request.get(`/index.php/pages/${action}/${PAGE.slug}`);
            expect(r.url(), action).toMatch(/auth\/login/);
            const corps = await r.body();
            expect(corps.includes(Buffer.from('Câble vérifié')), action).toBe(false);
            expect(corps.subarray(0, 4).toString(), action).not.toBe('%PDF');
            expect(corps.subarray(0, 2).toString(), action).not.toBe('PK');
        }
    });

    /**
     * Scénario: Un membre sans le rôle requis n'obtient aucun export
     *   Étant donné une page réservée au conseil d'administration
     *   Quand un membre qui n'en fait pas partie demande son texte, son PDF ou son archive
     *   Alors l'accès lui est refusé
     */
    test('member without the role gets no export', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testuser', 'password');

        for (const action of ACTIONS) {
            const r = await page.request.get(`/index.php/pages/${action}/${PAGE.slug}`);
            expect(r.status(), action).toBe(403);
            expect((await r.body()).includes(Buffer.from('Câble vérifié')), action).toBe(false);
        }
    });
});
