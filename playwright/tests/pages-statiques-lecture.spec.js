/**
 * @feature Pages statiques
 *
 * Lecture d'une page statique et règle d'accès : page publique, page
 * réservée à un rôle, brouillon, image d'une page réservée.
 *
 * Les pages et leurs images sont créées avant les tests et supprimées après.
 *
 * Usage:
 *   npx playwright test tests/pages-statiques-lecture.spec.js --reporter=line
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
const PAGES = {
    publique: { slug: `pw-publique-${suffixe}`, titre: 'Infos passagers PW', etat: 'publiee', acces: 'public',
        markdown: '## Avant le vol\n\n![Plan](plan.png)\n\n- [ ] Pièce d\'identité\n- [x] Tenue adaptée\n' },
    reservee: { slug: `pw-reservee-${suffixe}`, titre: 'Consignes CA PW', etat: 'publiee', acces: 'roles',
        markdown: 'Réservé au conseil.\n\n![Plan](plan.png)\n', roles: ['ca'] },
    brouillon: { slug: `pw-brouillon-${suffixe}`, titre: 'Brouillon PW', etat: 'brouillon', acces: 'public',
        markdown: 'Pas encore publié.\n' },
};

test.describe.configure({ mode: 'serial' });

test.describe('Pages statiques : lecture et accès', () => {

    test.beforeAll(async () => {
        const db = await mysql.createConnection({ ...DB_CONFIG, charset: 'utf8mb4' });
        try {
            for (const p of Object.values(PAGES)) {
                const [r] = await db.query(
                    'INSERT INTO pages (slug, titre, markdown, etat, acces, created_at, updated_at)'
                    + ' VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                    [p.slug, p.titre, p.markdown, p.etat, p.acces]);
                p.id = r.insertId;
                for (const role of p.roles || []) {
                    await db.query('INSERT INTO pages_roles (page_id, role) VALUES (?, ?)', [p.id, role]);
                }
                const dir = clubPath('uploads', 'pages', String(p.id));
                fs.mkdirSync(dir, { recursive: true });
                fs.writeFileSync(`${dir}/plan.png`, PNG);
            }
        } finally {
            await db.end();
        }
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            for (const p of Object.values(PAGES)) {
                if (!p.id) continue;
                await db.query('DELETE FROM pages WHERE id = ?', [p.id]);
                fs.rmSync(clubPath('uploads', 'pages', String(p.id)), { recursive: true, force: true });
            }
        } finally {
            await db.end();
        }
    });

    /**
     * Scénario: Un visiteur lit une page publique
     *   Étant donné une page publique illustrée, avec une liste de pièces à fournir
     *   Quand un visiteur non connecté l'ouvre
     *   Alors il voit son titre, son image et des cases à cocher
     *   Et la barre de menu ne lui propose pas les menus des membres
     *   Mais un lien lui permet de se connecter
     */
    test('visitor reads a public page', async ({ page }) => {
        await page.goto(`/index.php/pages/${PAGES.publique.slug}`);

        await expect(page.locator('h2', { hasText: PAGES.publique.titre })).toBeVisible();
        const image = page.locator('article.markdown-content img');
        await expect(image).toBeVisible();
        expect(await image.evaluate(img => img.naturalWidth)).toBeGreaterThan(0);
        await expect(page.locator('article input[type=checkbox]')).toHaveCount(2);
        await expect(page.locator('#mynavbar')).toHaveCount(0);
        await expect(page.locator('#body a[href*="auth/login"]')).toBeVisible();
    });

    /**
     * Scénario: Un visiteur qui ouvre une page réservée se connecte puis la lit
     *   Étant donné une page réservée au conseil d'administration
     *   Quand un visiteur non connecté l'ouvre
     *   Alors il est invité à se connecter
     *   Et une fois connecté avec un compte du conseil, il arrive sur la page
     */
    test('visitor is sent to login, then lands on the reserved page', async ({ page }) => {
        await page.goto(`/index.php/pages/${PAGES.reservee.slug}`);
        await expect(page).toHaveURL(/auth\/login/);

        await new LoginPage(page).login('testca', 'password');

        await expect(page).toHaveURL(new RegExp(`pages/${PAGES.reservee.slug}`));
        await expect(page.locator('h2', { hasText: PAGES.reservee.titre })).toBeVisible();
        await page.goto('/index.php/auth/logout');
    });

    /**
     * Scénario: Un membre sans le rôle requis comprend pourquoi la page lui est refusée
     *   Étant donné une page réservée au conseil d'administration
     *   Quand un membre qui n'en fait pas partie l'ouvre
     *   Alors un message lui indique que l'accès est refusé et à qui la page est réservée
     *   Et le contenu de la page ne lui est pas montré
     */
    test('member without the role gets an explicit refusal', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testuser', 'password');

        const reponse = await page.goto(`/index.php/pages/${PAGES.reservee.slug}`);

        expect(reponse.status()).toBe(403);
        await expect(page.locator('.alert-danger')).toContainText('Accès refusé');
        await expect(page.locator('.alert-danger')).toContainText(PAGES.reservee.titre);
        await expect(page.locator('body')).not.toContainText('Réservé au conseil.');
        await page.goto('/index.php/auth/logout');
    });

    /**
     * Scénario: L'image d'une page réservée n'est pas accessible à un visiteur
     *   Étant donné une page réservée illustrée
     *   Quand un visiteur non connecté demande directement l'adresse de son image
     *   Alors l'image ne lui est pas envoyée
     */
    test('image of a reserved page is not served to a visitor', async ({ request }) => {
        const r = await request.get(
            `/index.php/pages/image/${PAGES.reservee.slug}/plan.png`, { maxRedirects: 0 });

        expect(r.status()).not.toBe(200);
        expect(r.headers()['content-type'] || '').not.toContain('image/');
    });

    /**
     * Scénario: Un brouillon n'existe pas pour un visiteur
     *   Étant donné une page encore en brouillon
     *   Quand un visiteur ouvre son adresse
     *   Alors la page est introuvable
     */
    test('draft page is not found for a visitor', async ({ request }) => {
        const r = await request.get(`/index.php/pages/${PAGES.brouillon.slug}`, { maxRedirects: 0 });

        expect(r.status()).toBe(404);
    });
});
