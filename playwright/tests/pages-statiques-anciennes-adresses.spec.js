/**
 * @feature Pages statiques
 *
 * Anciennes adresses du module Procédures, retiré : elles mènent à la page
 * qui a repris la procédure, avec la règle d'accès de la page.
 *
 * Les pages sont créées avant les tests et supprimées après. Elles portent
 * des numéros de procédure fictifs, que la table des procédures (supprimée)
 * n'a jamais eus.
 *
 * Usage:
 *   npx playwright test tests/pages-statiques-anciennes-adresses.spec.js --reporter=line
 */

const { test, expect } = require('@playwright/test');
const mysql = require('mysql2/promise');
const { DB_CONFIG } = require('./helpers/gvv-config');

const suffixe = Date.now().toString(36);
const base = 900000 + Math.floor(Math.random() * 90000);
const PAGES = {
    publique: { slug: `pw-ancienne-${suffixe}`, titre: `Inscription club ${suffixe}`,
        acces: 'public', procedure_id: base },
    reservee: { slug: `pw-ancienne-ca-${suffixe}`, titre: `Consignes CA ${suffixe}`,
        acces: 'roles', procedure_id: base + 1, roles: ['ca'] },
};
// Numéro de procédure qu'aucune page n'a repris
const INCONNUE = base + 2;

test.describe.configure({ mode: 'serial' });

test.describe('Pages statiques : anciennes adresses des procédures', () => {

    test.beforeAll(async () => {
        const db = await mysql.createConnection({ ...DB_CONFIG, charset: 'utf8mb4' });
        try {
            for (const p of Object.values(PAGES)) {
                const [r] = await db.query(
                    'INSERT INTO pages (slug, titre, markdown, etat, acces, procedure_id, created_at, updated_at)'
                    + " VALUES (?, ?, 'Texte repris.', 'publiee', ?, ?, NOW(), NOW())",
                    [p.slug, p.titre, p.acces, p.procedure_id]);
                p.id = r.insertId;
                for (const role of p.roles || []) {
                    await db.query('INSERT INTO pages_roles (page_id, role) VALUES (?, ?)', [p.id, role]);
                }
            }
        } finally {
            await db.end();
        }
    });

    test.afterAll(async () => {
        const db = await mysql.createConnection(DB_CONFIG);
        try {
            for (const p of Object.values(PAGES)) {
                if (p.id) await db.query('DELETE FROM pages WHERE id = ?', [p.id]);
            }
        } finally {
            await db.end();
        }
    });

    /**
     * Scénario: L'ancienne adresse d'une procédure mène à la page qui l'a reprise
     *   Étant donné une procédure reprise en page publique
     *   Quand un visiteur ouvre l'ancienne adresse de la procédure
     *   Alors il arrive sur la page reprise
     *   Et l'ancienne adresse de son PDF donne le PDF de la page
     */
    test('old procedure address leads to the page', async ({ page }) => {
        await page.goto(`/index.php/procedures/view/${PAGES.publique.procedure_id}`);
        await expect(page).toHaveURL(new RegExp(`pages/${PAGES.publique.slug}$`));
        await expect(page.locator('h2', { hasText: PAGES.publique.titre })).toBeVisible();

        const pdf = await page.request.get(`/index.php/procedures/pdf/${PAGES.publique.procedure_id}`);
        expect(pdf.status()).toBe(200);
        expect(pdf.url()).toMatch(new RegExp(`pages/pdf/${PAGES.publique.slug}$`));
        expect((await pdf.body()).subarray(0, 4).toString()).toBe('%PDF');
    });

    /**
     * Scénario: L'ancienne adresse d'une procédure réservée garde la règle d'accès de la page
     *   Étant donné une procédure reprise en page réservée au conseil d'administration
     *   Quand un visiteur non connecté ouvre l'ancienne adresse de la procédure
     *   Alors il est invité à se connecter
     *   Et l'adresse de la page reprise ne lui est pas révélée
     */
    test('old address of a reserved page asks to log in', async ({ page }) => {
        await page.goto(`/index.php/procedures/view/${PAGES.reservee.procedure_id}`);
        await expect(page).toHaveURL(/auth\/login/);
        expect(page.url()).not.toContain(PAGES.reservee.slug);
    });

    /**
     * Scénario: Une ancienne adresse sans page reprise est introuvable
     *   Étant donné une procédure qu'aucune page n'a reprise
     *   Quand un visiteur ouvre son ancienne adresse
     *   Alors la page est introuvable
     *   Et l'ancienne liste des procédures n'existe plus non plus
     */
    test('unknown procedure and old list are not found', async ({ page }) => {
        const r = await page.request.get(`/index.php/procedures/view/${INCONNUE}`);
        expect(r.status()).toBe(404);
        const liste = await page.request.get('/index.php/procedures/page');
        expect(liste.status()).toBe(404);
    });
});
