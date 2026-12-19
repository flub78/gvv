/**
 * @feature Pages statiques
 *
 * Administration des pages statiques : créer une page, y joindre une image,
 * la citer, publier, la lire, puis la supprimer.
 *
 * La page créée est supprimée après le test, avec ses images, même en cas
 * d'échec.
 *
 * Usage:
 *   npx playwright test tests/pages-statiques-admin.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const fs = require('fs');
const LoginPage = require('./helpers/LoginPage');
const { DB_CONFIG } = require('./helpers/gvv-config');
const { clubPath } = require('./helpers/gvvPaths');

// PNG 1×1
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const TITRE = `Accès au terrain PW ${Date.now().toString(36)}`;

test.describe('Pages statiques : administration', () => {

    test.afterAll(async () => {
        const db = await mysql.createConnection({ ...DB_CONFIG, charset: 'utf8mb4' });
        try {
            const [rows] = await db.query('SELECT id FROM pages WHERE titre = ?', [TITRE]);
            for (const r of rows) {
                await db.query('DELETE FROM pages WHERE id = ?', [r.id]);
                fs.rmSync(clubPath('uploads', 'pages', String(r.id)), { recursive: true, force: true });
            }
        } finally {
            await db.end();
        }
    });

    /**
     * Scénario: L'administrateur publie une page illustrée qu'un visiteur lit
     *   Étant donné l'administrateur du club connecté
     *   Quand il crée une page en ne donnant que son titre
     *   Alors la page est enregistrée en brouillon avec une adresse tirée du titre
     *   Quand il y joint une image et la cite dans le texte
     *   Mais qu'une seconde image du même nom lui est refusée, sous ses yeux
     *   Et qu'il la publie pour tout le monde
     *   Alors un visiteur non connecté lit la page avec son image
     *   Et quand l'administrateur supprime la page, elle n'est plus lisible
     */
    test('admin creates, illustrates, publishes and deletes a page', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testadmin', 'password');

        // Création : seul le titre est saisi
        await page.goto('/index.php/pages_admin/page');
        await page.getByRole('link', { name: 'Nouvelle page' }).click();
        await page.fill('#titre', TITRE);
        await page.click('#enregistrer');
        await expect(page.locator('.alert-success')).toContainText('Page enregistrée');
        const slug = await page.inputValue('#slug');
        expect(slug).toMatch(/^acces-au-terrain-pw-/);
        await expect(page.locator('input[name=etat][value=brouillon]')).toBeChecked();

        // Image jointe, citée dans le texte
        await page.setInputFiles('#image', { name: 'Plan du terrain.png', mimeType: 'image/png', buffer: PNG });
        await page.click('#televerser');
        await expect(page.locator('#images .alert-success')).toContainText('plan-du-terrain.png');
        await expect(page.locator('#images code')).toHaveText('![plan-du-terrain](plan-du-terrain.png)');

        // Une image du même nom n'écrase pas la première : le refus est visible
        await page.setInputFiles('#image', { name: 'plan-du-terrain.png', mimeType: 'image/png', buffer: PNG });
        await page.click('#televerser');
        await expect(page.locator('#images .alert-danger')).toBeInViewport();
        await expect(page.locator('#images .alert-danger')).toContainText('déjà jointe');

        await page.fill('#markdown', '## Accès\n\nSuivre la route du lac.\n\n![plan-du-terrain](plan-du-terrain.png)\n');
        await page.click('#btn-apercu');
        await expect(page.locator('#apercu h2')).toHaveText('Accès');
        await expect(page.locator('#apercu img')).toHaveAttribute('src', new RegExp(`pages/image/${slug}/plan-du-terrain.png`));

        // Publication pour tout le monde
        await page.click('#btn-ecrire');
        await page.check('input[name=etat][value=publiee]');
        await page.check('input[name=acces][value=public]');
        await expect(page.locator('#roles-bloc')).toBeHidden();
        await page.click('#enregistrer');
        await expect(page.locator('.alert-success')).toContainText('Page enregistrée');

        // Lecture par un visiteur
        await page.goto('/index.php/auth/logout');
        await page.goto(`/index.php/pages/${slug}`);
        await expect(page.locator('h2', { hasText: TITRE })).toBeVisible();
        await expect(page.locator('article')).toContainText('Suivre la route du lac.');
        const image = page.locator('article img');
        await expect(image).toBeVisible();
        expect(await image.evaluate(img => img.naturalWidth)).toBeGreaterThan(0);

        // Suppression depuis la liste
        await login.open();
        await login.login('testadmin', 'password');
        await page.goto('/index.php/pages_admin/page');
        page.once('dialog', d => d.accept());
        await page.locator('tr', { hasText: TITRE }).locator('a.btn-danger').click();
        await expect(page.locator('.alert-success')).toContainText(TITRE);
        await expect(page.locator('tr', { hasText: TITRE })).toHaveCount(0);

        await page.goto('/index.php/auth/logout');
        const r = await page.request.get(`/index.php/pages/${slug}`, { maxRedirects: 0 });
        expect(r.status()).toBe(404);
    });

    /**
     * Scénario: Une saisie incomplète est signalée sans perdre le texte
     *   Étant donné l'administrateur du club en train de créer une page
     *   Quand il enregistre sans titre une page réservée sans choisir de rôle
     *   Alors les deux oublis lui sont signalés
     *   Et le texte qu'il avait saisi est conservé
     */
    test('incomplete form is reported and keeps the text', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testadmin', 'password');

        await page.goto('/index.php/pages_admin/create');
        await page.uncheck('#role-club-admin');
        await page.fill('#markdown', 'Texte à ne pas perdre');
        await page.click('#enregistrer');

        const alerte = page.locator('.alert-danger');
        await expect(alerte).toContainText('Le titre est obligatoire');
        await expect(alerte).toContainText('au moins un rôle');
        await expect(page.locator('#markdown')).toHaveValue('Texte à ne pas perdre');
        await page.goto('/index.php/auth/logout');
    });

    /**
     * Scénario: Seul l'administrateur du club gère les pages
     *   Étant donné un membre qui n'administre pas le club
     *   Quand il ouvre l'administration des pages statiques
     *   Alors l'accès lui est refusé
     */
    test('non admin cannot manage pages', async ({ page }) => {
        const login = new LoginPage(page);
        await login.open();
        await login.login('testca', 'password');

        await page.goto('/index.php/pages_admin/page');

        await expect(page.locator('body')).not.toContainText('Nouvelle page');
        await expect(page.locator('table a.btn-danger')).toHaveCount(0);
        await page.goto('/index.php/auth/logout');
    });
});
